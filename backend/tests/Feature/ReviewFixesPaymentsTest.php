<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Payments\Pages\ManagePayments;
use App\Jobs\SendVerificationCode;
use App\Models\AdminUser;
use App\Models\Duel;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Payments\Catalog;
use App\Payments\FakeGateway;
use App\Services\Payments;
use App\Services\Settings;
use App\Services\Webhooks;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Revue du lot 4 (6 décembre) : paiements, parcours, vérification du téléphone et limites de route.
// Aides préfixées « rfp » : ce fichier se lance seul, sans les aides des autres fichiers.

beforeEach(function () {
    $this->seed();
    FakeGateway::reset();
    app(Settings::class)->set('features', ['trails' => true, 'purchases' => true, 'tournaments' => false, 'whatsapp_bot' => false]);
});

function rfpPlayer(array $attributes = []): Player
{
    $player = Player::factory()->create();
    $player->forceFill($attributes)->save();

    return $player->refresh();
}

function rfpTrail(): Trail
{
    return Trail::factory()->published()->create();
}

function rfpBuy(Player $player, Trail $trail, string $key = 'cle-1', array $body = []): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson("/api/v1/trails/{$trail->id}/purchases", $body, ['Idempotency-Key' => $key]);
}

function rfpSettle(string $paymentId, string $status = Payment::SUCCEEDED): Payment
{
    $payment = Payment::findOrFail($paymentId);
    FakeGateway::settle($payment->provider_reference, $status);

    return app(Payments::class)->sync($payment);
}

/** Paiement FedaPay resté en attente depuis une heure. */
function rfpStalePayment(): Payment
{
    $payment = Payment::factory()->create(['provider' => 'fedapay']);
    $payment->forceFill(['status' => Payment::PENDING, 'provider_reference' => (string) fake()->numberBetween(1000, 9999), 'created_at' => now()->subHour()])->save();

    return $payment;
}

// --- 1. En production, rien ne se vend tant que la passerelle est en bac à sable ---

it('ferme tout article en production quand la passerelle n\'encaisse pas pour de vrai', function () {
    $trail = rfpTrail();
    app()->detectEnvironment(fn () => 'production');

    config(['payments.driver' => 'fake']);
    expect(Catalog::find("trail:{$trail->id}"))->toBeNull();

    config(['payments.driver' => 'fedapay', 'payments.fedapay.environment' => 'sandbox']);
    expect(Catalog::find("trail:{$trail->id}"))->toBeNull();
    rfpBuy(rfpPlayer(), $trail)->assertNotFound();
    expect(Payment::count())->toBe(0);

    config(['payments.fedapay.environment' => 'Live']); // mal écrit : fermé aussi
    expect(Catalog::find("trail:{$trail->id}"))->toBeNull();

    // Seul « live » ouvre la vente.
    config(['payments.fedapay.environment' => 'live']);
    expect(Catalog::find("trail:{$trail->id}"))->toMatchArray(['amount' => $trail->price_xof, 'currency' => 'XOF']);
});

// --- 2. Pilote « fake » oublié en production : les duels se terminent quand même ---

it('lit un duel fini en production même avec le pilote de paiement « fake »', function () {
    $player = rfpPlayer();
    $duel = Duel::factory()->create(['player_a_id' => $player->id]);
    $duel->forceFill(['state' => 'finished', 'winner_id' => $player->id, 'finished_at' => now()])->save();
    config(['payments.driver' => 'fake']);
    app()->detectEnvironment(fn () => 'production');

    $this->actingAs($player, 'sanctum')->getJson("/api/v1/duels/{$duel->id}")
        ->assertOk()->assertJsonPath('data.duel.state', 'finished');
});

// --- 3. Clé d'un autre mode : une panne propre, et payments:expire continue ---

it('répond 502, pas 500, quand la clé de FedaPay n\'est pas celle du mode', function () {
    config(['payments.driver' => 'fedapay', 'payments.fedapay.secret_key' => 'sk_sandbox_x', 'payments.fedapay.environment' => 'live']);

    $this->actingAs(rfpPlayer(), 'sanctum')->postJson('/api/v1/payments', ['product' => 'test_item'], ['Idempotency-Key' => 'cle-1'])
        ->assertStatus(502)->assertJsonPath('error.code', 'payment_provider_unavailable');
});

it('relit tous les paiements en attente même quand l\'agrégateur est mal réglé', function (array $fedapay) {
    config(['payments.driver' => 'fedapay'] + $fedapay);
    $payments = [rfpStalePayment(), rfpStalePayment()];
    Log::spy();

    $this->artisan('payments:expire')->assertSuccessful();

    foreach ($payments as $payment) {
        expect($payment->refresh()->status)->toBe(Payment::PENDING);
    }
})->with([
    'clé d\'un autre mode' => [['payments.fedapay.secret_key' => 'sk_sandbox_x', 'payments.fedapay.environment' => 'live']],
    'clé absente' => [['payments.fedapay.secret_key' => '', 'payments.fedapay.environment' => 'sandbox']],
]);

// --- 4. Un achat en attente est rendu au lieu d'en ouvrir un second ---

it('rend l\'achat en attente au lieu d\'ouvrir un second paiement', function () {
    $trail = rfpTrail();
    $player = rfpPlayer();
    $first = rfpBuy($player, $trail)->assertCreated();

    rfpBuy($player, $trail, 'cle-2')->assertOk()
        ->assertJsonPath('data.id', $first->json('data.id'))
        ->assertJsonPath('data.payment.id', $first->json('data.payment.id'))
        ->assertJsonPath('data.payment.checkout_url', $first->json('data.payment.checkout_url'));

    expect(Payment::count())->toBe(1)->and(TrailPurchase::count())->toBe(1);
});

it('ouvre un nouvel achat quand le précédent a été abandonné chez l\'agrégateur', function () {
    $trail = rfpTrail();
    $player = rfpPlayer();
    $first = rfpBuy($player, $trail)->json('data.payment.id');
    FakeGateway::settle(Payment::findOrFail($first)->provider_reference, Payment::FAILED);

    rfpBuy($player, $trail, 'cle-2')->assertCreated();

    expect(Payment::findOrFail($first)->status)->toBe(Payment::FAILED)->and(Payment::count())->toBe(2);
});

// --- 5. Parcours dépublié entre le contrôleur et le paiement ---

it('répond 404 quand le parcours n\'est plus en vente, mais rejoue une clé déjà servie', function () {
    $trail = rfpTrail();
    $player = rfpPlayer();
    $payment = app(Payments::class)->start($player, "trail:{$trail->id}", 'cle-1')[0];
    $trail->forceFill(['status' => 'draft'])->save();

    [$replayed, $created] = app(Payments::class)->start($player, "trail:{$trail->id}", 'cle-1');

    expect($replayed->id)->toBe($payment->id)->and($created)->toBeFalse()
        ->and(fn () => app(Payments::class)->start($player, "trail:{$trail->id}", 'cle-2'))->toThrow(NotFoundHttpException::class);
});

// --- 6. Rejeu d'un cadeau après la suspension du proche ---

it('rejoue un cadeau même si le proche a été suspendu depuis', function () {
    $trail = rfpTrail();
    $buyer = rfpPlayer();
    $friend = rfpPlayer(['nickname' => 'Ami_Rejeu']);
    $first = rfpBuy($buyer, $trail, body: ['beneficiary' => 'Ami_Rejeu'])->assertCreated();
    $friend->forceFill(['status' => 'suspended'])->save();

    rfpBuy($buyer, $trail, body: ['beneficiary' => 'Ami_Rejeu'])->assertOk()->assertJsonPath('data.id', $first->json('data.id'));
    // Une clé neuve, elle, ne trouve plus le proche suspendu.
    rfpBuy($buyer, $trail, 'cle-2', ['beneficiary' => 'Ami_Rejeu'])->assertStatus(422);
});

// --- 7. payment.succeeded seulement pour un paiement livré ---

it('n\'annonce pas aux partenaires un paiement réussi mais non livré', function () {
    $webhooks = $this->spy(Webhooks::class);
    $trail = rfpTrail();
    $player = rfpPlayer();
    $first = rfpBuy($player, $trail)->json('data.payment.id');
    app(Payments::class)->expire(Payment::findOrFail($first));
    $second = rfpBuy($player, $trail, 'cle-2')->assertCreated()->json('data.payment.id');

    rfpSettle($first);
    $late = rfpSettle($second);

    expect($late->status)->toBe(Payment::SUCCEEDED)->and($late->delivered_at)->toBeNull();
    $webhooks->shouldHaveReceived('dispatch')->with('payment.succeeded', Mockery::any())->once();
});

// --- 7 bis. Double paiement d'un parcours (24 décembre) ---

/** Deux achats du même parcours, le premier abandonné avant d'être réglé : le second paiement ne livre rien. */
function rfpPaidTwice(): Payment
{
    $trail = rfpTrail();
    $player = rfpPlayer();
    $first = rfpBuy($player, $trail)->json('data.payment.id');
    app(Payments::class)->expire(Payment::findOrFail($first));
    $second = rfpBuy($player, $trail, 'cle-2')->assertCreated()->json('data.payment.id');
    rfpSettle($first);

    return rfpSettle($second);
}

it('alerte l\'équipe d\'un paiement encaissé sans livraison, une seule fois', function () {
    Log::spy();
    $late = rfpPaidTwice();
    app(Payments::class)->sync($late); // relu : pas de seconde alerte

    Log::shouldHaveReceived('error')->once()
        ->with("Paiement {$late->id} encaissé sans rien livrer : à rembourser", ['product' => $late->product, 'amount' => $late->amount, 'currency' => 'XOF']);
});

it('retrouve les paiements à rembourser par le filtre, jusqu\'au remboursement', function () {
    $late = rfpPaidTwice();
    $delivered = Payment::whereNotNull('delivered_at')->sole();
    $this->actingAs(AdminUser::factory()->role(AdminRole::Admin)->withTwoFactor()->create(), 'admin');

    Livewire::withQueryParams(['filters' => ['undelivered' => ['isActive' => true]]])->test(ManagePayments::class)
        ->assertCanSeeTableRecords([$late])->assertCanNotSeeTableRecords([$delivered]);

    rfpSettle($late->id, Payment::REFUNDED);
    expect(Payment::undelivered()->count())->toBe(0)
        ->and($delivered->refresh()->delivered_at)->not->toBeNull(); // le parcours payé reste au joueur
});

it('livre le premier achat réglé en retard au lieu d\'en faire payer un second', function (bool $expired) {
    $trail = rfpTrail();
    $player = rfpPlayer();
    $first = Payment::findOrFail(rfpBuy($player, $trail)->json('data.payment.id'));
    if ($expired) {
        app(Payments::class)->expire($first);
    }
    // Réglé chez l'agrégateur, mais le webhook s'est perdu.
    FakeGateway::settle($first->provider_reference, Payment::SUCCEEDED);
    $this->travel(Payments::RECHECK_SECONDS + 1)->seconds();

    rfpBuy($player, $trail, 'cle-2')->assertStatus(409);

    // Le refus ne défait pas la livraison.
    expect(Payment::sole())->status->toBe(Payment::SUCCEEDED)->delivered_at->not->toBeNull()
        ->and(TrailPurchase::sole()->status)->toBe(TrailPurchase::ACTIVE);
})->with(['encore en attente' => false, 'déjà abandonné' => true]);

it('laisse racheter un parcours dont le premier paiement a été abandonné', function () {
    $trail = rfpTrail();
    $player = rfpPlayer();
    app(Payments::class)->expire(Payment::findOrFail(rfpBuy($player, $trail)->json('data.payment.id')));
    $this->travel(Payments::RECHECK_SECONDS + 1)->seconds();

    rfpBuy($player, $trail, 'cle-2')->assertCreated();
    expect(Payment::count())->toBe(2);
});

// --- 8. Retrouver un compte ne supprime jamais un compte vérifié ---

it('refuse de remplacer un compte déjà vérifié par celui qui possède le numéro', function () {
    Queue::fake();
    $owner = rfpPlayer(['phone' => '+2290197000000', 'phone_verified_at' => now()->subMonth()]);
    $owner->createToken('game');
    $player = rfpPlayer(['phone' => '+2290197000001', 'phone_verified_at' => now()->subWeek(), 'elo' => 1600]);

    $this->actingAs($player, 'sanctum')->postJson('/api/v1/players/verify-phone', ['phone' => '0197000000'])->assertStatus(202);
    $code = Queue::pushed(SendVerificationCode::class)->last()->code;

    $this->actingAs($player, 'sanctum')->postJson('/api/v1/players/verify-phone/confirm', ['code' => $code])
        ->assertStatus(409)->assertJsonPath('error.code', 'conflict');

    expect(Player::find($player->id))->not->toBeNull()
        ->and($player->refresh()->phone)->toBe('+2290197000001')
        ->and($owner->tokens()->count())->toBe(1);
});

// --- 9 et 10. Chaque route a son propre compteur ---

it('ne bloque pas les paiements après dix essais de code', function () {
    $player = rfpPlayer();
    foreach (range(1, 10) as $try) {
        $this->actingAs($player, 'sanctum')->postJson('/api/v1/players/verify-phone/confirm', ['code' => '123456'])->assertStatus(422);
    }

    $this->actingAs($player, 'sanctum')->postJson('/api/v1/payments', ['product' => 'test_item'], ['Idempotency-Key' => 'cle-1'])->assertCreated();
});

it('limite les demandes de code par minute, avant les plafonds de SMS', function () {
    $player = rfpPlayer();
    foreach (range(1, 15) as $try) {
        $this->actingAs($player, 'sanctum')->postJson('/api/v1/players/verify-phone', ['phone' => 'bonjour'])->assertStatus(422);
    }

    $this->actingAs($player, 'sanctum')->postJson('/api/v1/players/verify-phone', ['phone' => 'bonjour'])->assertStatus(429);
});
