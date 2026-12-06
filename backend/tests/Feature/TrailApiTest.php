<?php

use App\Models\Creator;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Models\TrailStep;
use App\Payments\FakeGateway;
use App\Services\Payments;
use App\Services\Settings;
use Illuminate\Testing\TestResponse;

// Lot 6, groupe B : GET /trails, GET /trails/{trail}, POST /trails/{trail}/purchases, livraison et retrait
// par le paiement, part du créateur. Contre l'agrégateur simulé. expectContract() est dans ContractTest.

beforeEach(function () {
    $this->seed();
    FakeGateway::reset();
    trailsOn();
});

function trailsOn(bool $trails = true, bool $purchases = true): void
{
    app(Settings::class)->set('features', ['trails' => $trails, 'purchases' => $purchases, 'tournaments' => false, 'whatsapp_bot' => false]);
}

/** Parcours publié, à deux étapes, 2000 XOF, dont 30 % pour son créateur. */
function soldTrail(array $attributes = []): Trail
{
    $trail = Trail::factory()->published()->create($attributes + [
        'creator_id' => Creator::factory(), 'creator_share_percent' => 30,
    ]);
    TrailStep::factory()->create(['trail_id' => $trail->id, 'position' => 1]);
    TrailStep::factory()->create(['trail_id' => $trail->id, 'position' => 2, 'qr_code' => 'CODE-2']);

    return $trail;
}

function trailPlayer(array $attributes = []): Player
{
    $player = Player::factory()->create();
    $player->forceFill($attributes)->save();

    return $player->refresh();
}

function buyTrail(Player $player, Trail $trail, array $body = [], ?string $key = 'cle-1'): TestResponse
{
    return test()->actingAs($player, 'sanctum')
        ->postJson("/api/v1/trails/{$trail->id}/purchases", $body, $key ? ['Idempotency-Key' => $key] : []);
}

/** L'agrégateur règle (ou rembourse) le paiement, puis le serveur le relit. */
function settleTrail(string $paymentId, string $status = Payment::SUCCEEDED): Payment
{
    $payment = Payment::findOrFail($paymentId);
    FakeGateway::settle($payment->provider_reference, $status);

    return app(Payments::class)->sync($payment);
}

function readTrails(Player $player, string $path = ''): TestResponse
{
    return test()->actingAs($player, 'sanctum')->getJson("/api/v1/trails{$path}");
}

it('liste les parcours publiés, au prix du serveur', function () {
    $trail = soldTrail();
    Trail::factory()->create(); // brouillon
    Trail::factory()->published()->create(['country' => 'TG']); // autre édition

    $response = readTrails(trailPlayer())->assertOk()->assertJsonCount(1, 'data');

    expect($response->json('data.0'))->toBe([
        'id' => $trail->id, 'name' => 'Parcours de test', 'type' => 'self_guided',
        'summary' => 'Un parcours fictif, pour les tests.', 'icon' => 'chemin', 'steps_count' => 2,
        'price' => ['amount' => 2000, 'currency' => 'XOF'], 'display_price' => null, 'purchase' => null,
    ]);
    expectContract($response, 'get', '/trails');
});

it('montre le prix en euros hors zone CFA, sans changer ce qui est encaissé', function () {
    soldTrail();

    readTrails(trailPlayer(['city' => 'Paris', 'country' => 'FR']))
        ->assertJsonPath('data.0.price', ['amount' => 2000, 'currency' => 'XOF'])
        ->assertJsonPath('data.0.display_price', ['amount' => 10, 'currency' => 'EUR']);
    readTrails(trailPlayer(['city' => 'Abidjan', 'country' => 'CI']))->assertJsonPath('data.0.display_price', null);
});

it('ferme tout quand les parcours sont coupés, et l\'achat seul quand les achats le sont', function () {
    $trail = soldTrail();
    $player = trailPlayer();

    trailsOn(purchases: false);
    readTrails($player)->assertOk();
    $closed = buyTrail($player, $trail)->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled');
    expectContract($closed, 'post', '/trails/{trail}/purchases');

    trailsOn(trails: false);
    readTrails($player)->assertStatus(503);
    readTrails($player, "/{$trail->id}")->assertStatus(503);
    buyTrail($player, $trail)->assertStatus(503);
    expect(Payment::count())->toBe(0);
});

it('rend le détail sans le code QR ni la réponse, et le récit seulement à qui possède le parcours', function () {
    $trail = soldTrail();
    $player = trailPlayer();

    $before = readTrails($player, "/{$trail->id}")->assertOk();
    expect($before->json('data.steps'))->toBe([
        ['position' => 1, 'title' => 'Étape 1', 'status' => 'locked', 'story' => null, 'riddle' => null],
        ['position' => 2, 'title' => 'Étape 2', 'status' => 'locked', 'story' => null, 'riddle' => null],
    ]);
    expectContract($before, 'get', '/trails/{trail}');

    settleTrail(buyTrail($player, $trail)->json('data.payment.id'));

    $after = readTrails($player, "/{$trail->id}")->assertOk()
        ->assertJsonPath('data.purchase.status', 'active')
        ->assertJsonPath('data.steps.0.status', 'current')
        ->assertJsonPath('data.steps.0.story', 'Récit de test.')
        ->assertJsonPath('data.steps.1.status', 'locked')
        ->assertJsonPath('data.steps.1.story', null);
    expectContract($after, 'get', '/trails/{trail}');

    expect($before->getContent().$after->getContent())
        ->not->toContain('CODE-1')->not->toContain('CODE-2')->not->toContain('qr_code')->not->toContain('answer');
});

it('répond 404 pour un parcours en brouillon, à la lecture comme à l\'achat', function () {
    $draft = Trail::factory()->create();
    $player = trailPlayer();

    expectContract(readTrails($player, "/{$draft->id}")->assertStatus(404), 'get', '/trails/{trail}');
    expectContract(buyTrail($player, $draft)->assertStatus(404), 'post', '/trails/{trail}/purchases');
});

it('ne vend pas un parcours guidé, même publié', function () {
    buyTrail(trailPlayer(), soldTrail(['type' => 'guided']))->assertStatus(404);

    expect(Payment::count())->toBe(0);
});

it('ouvre un achat pour soi, au prix du parcours quoi que dise le client', function () {
    $trail = soldTrail();
    $player = trailPlayer();

    $response = buyTrail($player, $trail, ['amount' => 1, 'price' => 1, 'currency' => 'EUR', 'trail_id' => 999])->assertCreated();

    $response->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.trail_id', $trail->id)
        ->assertJsonPath('data.gift', false)
        ->assertJsonPath('data.beneficiary', null)
        ->assertJsonPath('data.payment.amount', 2000)
        ->assertJsonPath('data.payment.currency', 'XOF')
        ->assertJsonPath('data.payment.product', "trail:{$trail->id}");
    expect($response->json('data.payment.checkout_url'))->toStartWith('https://');
    expectContract($response, 'post', '/trails/{trail}/purchases');

    $purchase = TrailPurchase::sole();
    expect($purchase->buyer_id)->toBe($player->id)
        ->and($purchase->beneficiary_id)->toBe($player->id)
        ->and($purchase->creator_amount)->toBeNull();
    // Tant que rien n'est payé, le parcours n'est pas à lui.
    readTrails($player)->assertJsonPath('data.0.purchase', null);
});

it('ne crée qu\'un achat et qu\'un paiement pour un double clic', function () {
    $trail = soldTrail();
    $player = trailPlayer();

    $first = buyTrail($player, $trail)->assertCreated();
    $second = buyTrail($player, $trail)->assertOk();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and($second->json('data.payment.id'))->toBe($first->json('data.payment.id'))
        ->and(Payment::count())->toBe(1)
        ->and(TrailPurchase::count())->toBe(1);
    expectContract($second, 'post', '/trails/{trail}/purchases');
});

it('exige la clé d\'idempotence', function () {
    $response = buyTrail(trailPlayer(), soldTrail(), key: null)->assertStatus(422);

    expect($response->json('error.details'))->toHaveKey('idempotency_key');
});

it('offre un parcours à un proche, par son numéro vérifié ou par son pseudo', function (string $how) {
    $trail = soldTrail();
    $buyer = trailPlayer(['city' => 'Paris', 'country' => 'FR']);
    $friend = trailPlayer(['nickname' => 'Koffi_229', 'phone' => '+2290197000000', 'phone_verified_at' => now()]);

    $response = buyTrail($buyer, $trail, ['beneficiary' => $how === 'numéro' ? '+229 01 97 00 00 00' : 'Koffi_229'])->assertCreated();

    // Tant que rien n'est payé, le pseudo du proche n'est pas rendu : un numéro ne se relie pas à un pseudo pour rien.
    $response->assertJsonPath('data.gift', true)->assertJsonPath('data.beneficiary', null);
    expectContract($response, 'post', '/trails/{trail}/purchases');
    expect(TrailPurchase::sole())->buyer_id->toBe($buyer->id)->beneficiary_id->toBe($friend->id)
        ->and(Payment::sole()->player_id)->toBe($buyer->id);

    settleTrail($response->json('data.payment.id'));
    buyTrail($buyer, $trail, ['beneficiary' => 'Koffi_229'])->assertOk()->assertJsonPath('data.beneficiary', 'Koffi_229');

    // Le parcours apparaît chez le proche, pas chez celui qui l'a payé.
    $seen = readTrails($friend)->assertJsonPath('data.0.purchase.status', 'active')
        ->assertJsonPath('data.0.purchase.gift_from', $buyer->nickname);
    expectContract($seen, 'get', '/trails');
    readTrails($buyer)->assertJsonPath('data.0.purchase', null);
})->with(['numéro', 'pseudo']);

it('donne la même réponse pour un bénéficiaire introuvable, suspendu, non vérifié ou au pseudo partagé', function (string $case) {
    $trail = soldTrail();
    trailPlayer(['nickname' => 'Suspendu_1', 'status' => 'suspended', 'phone' => '+2290197000001', 'phone_verified_at' => now()]);
    trailPlayer(['nickname' => 'NonVerifie_1', 'phone' => '+2290197000002']);
    trailPlayer(['nickname' => 'Jumeau_1']);
    trailPlayer(['nickname' => 'Jumeau_1']);

    $response = buyTrail(trailPlayer(), $trail, ['beneficiary' => match ($case) {
        'inconnu' => 'Personne_000',
        'numéro inconnu' => '+2290197999999',
        'suspendu, par numéro' => '+2290197000001',
        'suspendu, par pseudo' => 'Suspendu_1',
        'numéro non vérifié' => '+2290197000002',
        'pseudo partagé' => 'Jumeau_1',
    }])->assertStatus(422);

    expect($response->json('error.details'))->toBe(['beneficiary' => [__('errors.beneficiary_invalid')]])
        ->and(Payment::count())->toBe(0)
        ->and(TrailPurchase::count())->toBe(0);
    expectContract($response, 'post', '/trails/{trail}/purchases');
})->with(['inconnu', 'numéro inconnu', 'suspendu, par numéro', 'suspendu, par pseudo', 'numéro non vérifié', 'pseudo partagé']);

it('refuse la même clé pour un autre bénéficiaire', function () {
    $trail = soldTrail();
    $buyer = trailPlayer();
    trailPlayer(['nickname' => 'Koffi_229']);

    buyTrail($buyer, $trail)->assertCreated();
    buyTrail($buyer, $trail, ['beneficiary' => 'Koffi_229'])->assertStatus(409);

    expect(TrailPurchase::count())->toBe(1);
});

it('refuse d\'acheter un parcours déjà possédé, pour soi comme pour un proche', function () {
    $trail = soldTrail();
    $owner = trailPlayer(['nickname' => 'Koffi_229']);
    settleTrail(buyTrail($owner, $trail)->json('data.payment.id'));

    $again = buyTrail($owner, $trail, key: 'cle-2')->assertStatus(409)->assertJsonPath('error.code', 'conflict');
    buyTrail(trailPlayer(), $trail, ['beneficiary' => 'Koffi_229'])->assertStatus(409);

    expectContract($again, 'post', '/trails/{trail}/purchases');
    expect(Payment::count())->toBe(1);
    // La première clé, rejouée, rend toujours le même achat.
    buyTrail($owner, $trail)->assertOk()->assertJsonPath('data.status', 'active');
});

it('ne garde rien quand l\'agrégateur ne répond pas', function () {
    FakeGateway::$down = true;

    $response = buyTrail(trailPlayer(), soldTrail())->assertStatus(502)->assertJsonPath('error.code', 'payment_provider_unavailable');

    expectContract($response, 'post', '/trails/{trail}/purchases');
    expect(Payment::count())->toBe(0)->and(TrailPurchase::count())->toBe(0);
});

it('livre le parcours et fige la part du créateur quand le paiement réussit', function () {
    $trail = soldTrail(['price_xof' => 1999]);
    $player = trailPlayer();
    $paymentId = buyTrail($player, $trail)->json('data.payment.id');
    $trail->update(['creator_share_percent' => 50]); // changée après coup : ne compte que ce qui vaut au paiement

    $payment = settleTrail($paymentId);
    $trail->update(['creator_share_percent' => 10]);
    settleTrail($paymentId); // relu une seconde fois : rien ne bouge

    expect($payment->delivered_at)->not->toBeNull()
        ->and(TrailPurchase::sole())
        ->status->toBe(TrailPurchase::ACTIVE)
        ->activated_at->not->toBeNull()
        ->creator_id->toBe($trail->creator_id)
        ->creator_share_percent->toBe(50)
        ->creator_amount->toBe(999); // 1999 × 50 %, arrondi à l'entier inférieur
});

it('ne doit rien à personne quand le parcours n\'a pas de créateur', function () {
    $trail = soldTrail(['creator_id' => null]);
    settleTrail(buyTrail(trailPlayer(), $trail)->json('data.payment.id'));

    expect(TrailPurchase::sole())->creator_id->toBeNull()->creator_amount->toBe(0);
});

it('retire le parcours et annule la part du créateur au remboursement', function () {
    $trail = soldTrail();
    $player = trailPlayer();
    $paymentId = buyTrail($player, $trail)->json('data.payment.id');
    settleTrail($paymentId);

    $payment = settleTrail($paymentId, Payment::REFUNDED);

    expect($payment->delivered_at)->toBeNull()
        ->and(TrailPurchase::sole())->status->toBe(TrailPurchase::REVOKED)->creator_amount->toBe(0);
    readTrails($player)->assertJsonPath('data.0.purchase', null);
    // Le parcours peut être racheté.
    buyTrail($player, $trail, key: 'cle-2')->assertCreated();
});

it('ne livre pas deux fois le même parcours quand deux paiements sont réglés', function () {
    $trail = soldTrail();
    $player = trailPlayer();
    $first = buyTrail($player, $trail)->json('data.payment.id');
    // Tant que le premier est en attente, un second achat le rend (ReviewFixesPaymentsTest). Abandonné par
    // payments:expire, il peut encore aboutir chez l'agrégateur : c'est le cas où deux paiements réussissent.
    app(Payments::class)->expire(Payment::findOrFail($first));
    $second = buyTrail($player, $trail, key: 'cle-2')->assertCreated()->json('data.payment.id');

    settleTrail($first);
    $late = settleTrail($second);

    // Le second paiement est encaissé mais rien n'est livré : il se voit « réussi, non livré », à rembourser.
    expect($late->status)->toBe(Payment::SUCCEEDED)
        ->and($late->delivered_at)->toBeNull()
        ->and(TrailPurchase::whereIn('status', TrailPurchase::OWNED)->count())->toBe(1)
        ->and(TrailPurchase::where('payment_id', $second)->sole()->status)->toBe(TrailPurchase::PENDING);
});

it('ne laisse pas payer un parcours par POST /payments, sans achat', function () {
    $trail = soldTrail();

    test()->actingAs(trailPlayer(), 'sanctum')
        ->postJson('/api/v1/payments', ['product' => "trail:{$trail->id}"], ['Idempotency-Key' => 'cle-1'])
        ->assertStatus(422);

    expect(Payment::count())->toBe(0);
});

it('livre toujours l\'article d\'essai du lot 5', function () {
    $payment = app(Payments::class)->start(trailPlayer(), 'test_item', 'cle-1')[0];
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);

    expect(app(Payments::class)->sync($payment)->delivered_at)->not->toBeNull();
});

// --- Groupe H : corrections de la relecture ---

it('répond 404 pour un identifiant de parcours qui n\'est pas un nombre', function () {
    readTrails(trailPlayer(), '/abc')->assertStatus(404);
    test()->postJson('/api/v1/trails/abc/purchases', [], ['Idempotency-Key' => 'cle-1'])->assertStatus(404);
});

it('ne vend pas un parcours d\'une autre édition', function () {
    buyTrail(trailPlayer(), soldTrail(['country' => 'TG']))->assertStatus(404);

    expect(Payment::count())->toBe(0);
});

it('livre un parcours réglé après l\'abandon de son paiement', function () {
    $paymentId = buyTrail(trailPlayer(), soldTrail())->json('data.payment.id');
    $this->travel(31)->minutes();
    $this->artisan('payments:expire');
    expect(Payment::find($paymentId)->status)->toBe(Payment::FAILED)
        ->and(TrailPurchase::sole()->status)->toBe(TrailPurchase::PENDING);

    settleTrail($paymentId);

    expect(TrailPurchase::sole())->status->toBe(TrailPurchase::ACTIVE)->creator_amount->toBe(600);
});

it('dit au payeur si son paiement a livré quelque chose', function () {
    $trail = soldTrail();
    $player = trailPlayer();
    $first = buyTrail($player, $trail)->assertJsonPath('data.payment.delivered', false)->json('data.payment.id');
    app(Payments::class)->expire(Payment::findOrFail($first)); // sinon le second achat rend le premier
    $second = buyTrail($player, $trail, key: 'cle-2')->json('data.payment.id');
    settleTrail($first);
    settleTrail($second);

    $read = fn (string $id) => test()->actingAs($player, 'sanctum')->getJson("/api/v1/payments/{$id}")->assertOk();

    $read($first)->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.delivered', true);
    $read($second)->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.delivered', false);
});
