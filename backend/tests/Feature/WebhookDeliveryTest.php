<?php

use App\Jobs\DeliverWebhook;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\Duel;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Payments\FakeGateway;
use App\Services\Payments;
use App\Services\QuestionWorkflow;
use App\Services\Rewards;
use App\Services\Seasons;
use App\Services\Webhooks;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

// Lot 7, groupe E : webhooks sortants (Webhooks::dispatch, tâche DeliverWebhook, les huit événements).
// Les aides playingDuel() et playAll() sont dans DuelEngineTest, openPayment() dans PaymentWebhookTest,
// trailsOn(), soldTrail(), trailPlayer(), buyTrail(), settleTrail() dans TrailApiTest, ownTrail() et
// completeStep() dans TrailStepTest, rw*() dans RewardAdminTest, snSeason() dans SeasonAdminTest,
// qaQuestion() et qaMember() dans QuestionAdminTest, spSponsor() dans SponsorAdminTest.

const WH_URL = 'https://8.8.8.8/duelbenin/evenements';

beforeEach(function () {
    $this->seed();
    $this->freezeSecond();
    FakeGateway::reset();
});

/** Webhook de l'équipe, activé ; son secret est celui de la fabrique : whsec_secret_de_test. */
function whHook(array $events = ['duel.completed'], array $attributes = []): Webhook
{
    return Webhook::factory()->create($attributes + ['url' => WH_URL, 'events' => $events]);
}

/** Un envoi en attente, sans rien envoyer : la file est simulée. */
function whPending(Webhook $webhook): WebhookDelivery
{
    Queue::fake();
    app(Webhooks::class)->dispatch($webhook->events[0], ['id' => 7]);

    return $webhook->deliveries()->sole();
}

function whAttempt(WebhookDelivery $delivery): WebhookDelivery
{
    (new DeliverWebhook($delivery->id))->handle();

    return $delivery->refresh();
}

/** Les données du seul envoi de cet événement, les tâches restant en file. */
function whData(string $event): array
{
    return WebhookDelivery::where('event', $event)->sole()->payload['data'];
}

function whLiveDuel(): Duel
{
    return playingDuel([
        'mode' => 'live', 'state' => 'playing',
        'player_a_id' => Player::factory()->create(['city' => 'Ouidah'])->id,
        'player_b_id' => Player::factory()->create(['city' => 'Paris'])->id,
    ]);
}

// --- Envoi et signature ---

it('envoie l\'événement signé, avec son horodatage et ses en-têtes', function () {
    Http::fake([WH_URL => Http::response('', 204)]);
    $webhook = whHook();

    app(Webhooks::class)->dispatch('duel.completed', ['id' => 7, 'mode' => 'live']);

    $delivery = $webhook->deliveries()->sole();
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($delivery) {
        $body = $request->body();
        $at = now()->timestamp;

        expect($request->url())->toBe(WH_URL)
            ->and($request->method())->toBe('POST')
            ->and($request->header('Content-Type')[0])->toBe('application/json')
            ->and($request->header('X-DuelBenin-Event')[0])->toBe('duel.completed')
            ->and($request->header('X-DuelBenin-Delivery')[0])->toBe($delivery->id)
            ->and($request->header('X-DuelBenin-Signature')[0])->toBe("t={$at},v1=".hash_hmac('sha256', "{$at}.{$body}", 'whsec_secret_de_test'))
            ->and(json_decode($body, true))->toMatchArray(['event' => 'duel.completed', 'data' => ['id' => 7, 'mode' => 'live']])
            ->and(array_keys(json_decode($body, true)))->toBe(['id', 'event', 'created_at', 'data'])
            ->and(json_decode($body, true)['created_at'])->toBe(now()->utc()->toIso8601ZuluString());

        return true;
    });

    expect($delivery)->attempt->toBe(1)->status_code->toBe(204)->delivered_at->not->toBeNull()->next_attempt_at->toBeNull()
        ->and($webhook->refresh())->consecutive_failures->toBe(0)->last_delivery_at->not->toBeNull();
});

it('n\'envoie qu\'aux webhooks activés et abonnés à l\'événement', function () {
    Http::fake([WH_URL => Http::response('', 200)]);
    $subscribed = whHook(['season.closed', 'duel.completed']);
    whHook(['season.closed']);
    whHook(['duel.completed'], ['enabled' => false]);

    app(Webhooks::class)->dispatch('duel.completed', ['id' => 7]);

    Http::assertSentCount(1);
    expect(WebhookDelivery::pluck('webhook_id')->all())->toBe([$subscribed->id]);
});

it('n\'envoie rien tant que la transaction n\'est pas validée, ni si elle est annulée', function () {
    Queue::fake();
    whHook();

    try {
        DB::transaction(function () {
            app(Webhooks::class)->dispatch('duel.completed', ['id' => 7]);
            expect(WebhookDelivery::count())->toBe(0);

            throw new RuntimeException('annulée');
        });
    } catch (RuntimeException) {
    }

    expect(WebhookDelivery::count())->toBe(0);
    Queue::assertNothingPushed();
});

// --- Reprises ---

it('reprend aux bons intervalles, garde le même identifiant d\'envoi, et abandonne à la cinquième tentative', function () {
    Http::fake([WH_URL => Http::response('panne', 500)]);
    $webhook = whHook();
    $delivery = whPending($webhook);

    foreach ([300, 1800, 14400, 68400] as $index => $seconds) {
        whAttempt($delivery);

        expect($delivery)->attempt->toBe($index + 1)->status_code->toBe(500)->delivered_at->toBeNull()
            ->and($delivery->next_attempt_at->timestamp)->toBe(now()->addSeconds($seconds)->timestamp);
        Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job) => $job->deliveryId === $delivery->id && $job->delay === $seconds);

        whAttempt($delivery); // une tâche arrivée avant l'heure de la reprise n'envoie rien
        expect($delivery->attempt)->toBe($index + 1);
        $this->travelTo($delivery->next_attempt_at);
    }

    whAttempt($delivery);

    expect($delivery)->attempt->toBe(5)->delivered_at->toBeNull()->next_attempt_at->toBeNull()
        ->and($webhook->refresh())->consecutive_failures->toBe(1)->enabled->toBeTrue(); // un envoi abandonné, un échec compté
    Queue::assertPushed(DeliverWebhook::class, 5); // la mise en file d'origine et quatre reprises

    whAttempt($delivery); // une tâche rejouée après l'abandon n'envoie plus rien
    Http::assertSentCount(5);
    expect(collect(Http::recorded())->map(fn (array $pair) => $pair[0]->header('X-DuelBenin-Delivery')[0])->unique()->all())->toBe([$delivery->id]);
});

it('compte pour un échec toute réponse hors 2xx, redirection comprise', function (int $status) {
    Http::fake([WH_URL => Http::response('', $status, ['Location' => 'https://8.8.4.4/ailleurs'])]);
    $delivery = whAttempt(whPending(whHook()));

    expect($delivery)->status_code->toBe($status)->delivered_at->toBeNull()->next_attempt_at->not->toBeNull();
    Http::assertSentCount(1);
})->with([302, 404, 500]);

it('compte pour un échec l\'absence de réponse, sans garder de code', function () {
    Http::fake(fn () => throw new ConnectionException('Délai dépassé'));
    $delivery = whAttempt(whPending(whHook()));

    expect($delivery)->attempt->toBe(1)->status_code->toBeNull()->next_attempt_at->not->toBeNull();
});

it('n\'appelle pas une adresse qui n\'est plus publique', function (string $url) {
    Http::fake();
    $delivery = whAttempt(whPending(whHook(attributes: ['url' => $url])));

    Http::assertNothingSent();
    expect($delivery)->attempt->toBe(1)->status_code->toBeNull()->delivered_at->toBeNull();
})->with([
    'https://10.0.0.5/hook', 'https://127.0.0.1/hook', 'http://8.8.8.8/hook', 'https://[::1]/hook',
    // Adresses IPv6 de traduction, qui portent une IPv4 interne : NAT64, 6to4, IPv4 compatible, IPv4 traduite.
    'https://[64:ff9b::a00:5]/hook', 'https://[2002:a00:5::1]/hook', 'https://[::a00:5]/hook', 'https://[::ffff:0:7f00:1]/hook',
]);

it('remet le compteur d\'échecs à zéro au premier succès', function () {
    Http::fake([WH_URL => Http::response('', 200)]);
    $webhook = whHook(attributes: ['consecutive_failures' => 19]);

    whAttempt(whPending($webhook));

    expect($webhook->refresh())->consecutive_failures->toBe(0)->enabled->toBeTrue();
});

// --- Désactivation ---

it('ne compte pas d\'échec tant que l\'envoi sera repris : une panne courte ne coupe rien', function () {
    Http::fake([WH_URL => Http::response('', 500)]);
    $webhook = whHook();
    Queue::fake();

    // Vingt duels se terminent pendant que le récepteur redémarre : vingt premières tentatives en échec.
    foreach (range(1, 20) as $n) {
        app(Webhooks::class)->dispatch('duel.completed', ['id' => $n]);
    }
    $webhook->deliveries()->get()->each(fn (WebhookDelivery $delivery) => whAttempt($delivery));

    expect($webhook->refresh())->enabled->toBeTrue()->consecutive_failures->toBe(0)
        ->and($webhook->deliveries()->whereNotNull('next_attempt_at')->count())->toBe(20); // toutes seront reprises
});

it('désactive le webhook au vingtième envoi abandonné de suite, et le dit au journal', function () {
    Http::fake([WH_URL => Http::response('', 500)]);
    $webhook = whHook(attributes: ['consecutive_failures' => 19]);
    $delivery = whPending($webhook);
    $delivery->forceFill(['attempt' => 4])->save(); // la prochaine tentative est la dernière

    whAttempt($delivery);

    expect($webhook->refresh())->enabled->toBeFalse()->disabled_reason->toBe('failures')->consecutive_failures->toBe(20)
        ->and($delivery)->next_attempt_at->toBeNull()
        ->and(AuditLog::where('action', 'webhook.updated')->latest('id')->first()->after)->toMatchArray(['enabled' => false, 'disabled_reason' => 'failures']);
    Queue::assertPushed(DeliverWebhook::class, 1); // aucune reprise

    app(Webhooks::class)->dispatch('duel.completed', ['id' => 8]);
    expect(WebhookDelivery::count())->toBe(1); // plus aucun envoi pour lui
});

it('n\'envoie pas à un webhook désactivé après la mise en file', function () {
    Http::fake();
    $webhook = whHook();
    $delivery = whPending($webhook);
    $webhook->update(['enabled' => false]);

    whAttempt($delivery);

    Http::assertNothingSent();
    expect($delivery)->attempt->toBe(0)->next_attempt_at->toBeNull()
        ->and($webhook->refresh()->consecutive_failures)->toBe(0);
});

// --- Le jeu d'abord ---

it('ne fait aucun appel sortant pendant la requête du joueur : l\'envoi attend la file', function () {
    Queue::fake();
    Http::fake();
    whHook();
    $duel = whLiveDuel();

    playAll($duel, $duel->playerA);
    playAll($duel, $duel->playerB, correct: false); // à égalité, une question décisive s'ajouterait

    expect($duel->refresh()->state)->toBe('finished');
    Http::assertNothingSent();
    Queue::assertPushed(DeliverWebhook::class, 1);
});

it('termine le duel même quand le récepteur est en panne et que la file est immédiate', function () {
    Http::fake(fn () => throw new ConnectionException('Récepteur en panne'));
    $webhook = whHook();
    $duel = whLiveDuel();

    playAll($duel, $duel->playerA);
    playAll($duel, $duel->playerB, correct: false); // à égalité, une question décisive s'ajouterait

    // La file immédiate ignore le délai : la reprise arrive avant son heure et n'envoie rien, une seule tentative est faite.
    expect($duel->refresh()->state)->toBe('finished')
        ->and($webhook->deliveries()->sole())->attempt->toBe(1)->status_code->toBeNull()->next_attempt_at->not->toBeNull();
});

// --- Balayage des envois restés en attente (webhooks:sweep) ---

it('remet en file un envoi en retard, une fois, et laisse un envoi récent', function () {
    $delivery = whPending(whHook());
    $delivery->forceFill(['next_attempt_at' => now()->subSeconds(Webhooks::STALE_AFTER + 1)])->save();
    // À la limite : une tâche encore normalement en file, que le balayage ne double pas.
    $recent = (new WebhookDelivery)->forceFill(['webhook_id' => $delivery->webhook_id, 'event' => 'duel.completed', 'payload' => [], 'next_attempt_at' => now()->subSeconds(Webhooks::STALE_AFTER)]);
    $recent->save();
    // Une reprise prévue dans quatre heures n'est pas en retard.
    $planned = (new WebhookDelivery)->forceFill(['webhook_id' => $delivery->webhook_id, 'event' => 'duel.completed', 'payload' => [], 'attempt' => 3, 'next_attempt_at' => now()->addSeconds(14400)]);
    $planned->save();

    $this->artisan('webhooks:sweep')->expectsOutput('1 envoi(s) de webhook remis en file.')->assertSuccessful();

    Queue::assertPushed(DeliverWebhook::class, 2); // la mise en file d'origine, puis le balayage
    Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job) => $job->deliveryId === $delivery->id);
    expect($delivery->refresh()->next_attempt_at->timestamp)->toBe(now()->timestamp)
        ->and($recent->refresh()->next_attempt_at->timestamp)->toBe(now()->subSeconds(Webhooks::STALE_AFTER)->timestamp);

    // Au passage suivant, l'envoi vient d'être remis en file : il n'est pas doublé.
    $this->artisan('webhooks:sweep')->expectsOutput('0 envoi(s) de webhook remis en file.')->assertSuccessful();
    Queue::assertPushed(DeliverWebhook::class, 2);
});

it('n\'envoie qu\'une fois quand la tâche d\'origine s\'exécute après celle du balayage', function () {
    Http::fake([WH_URL => Http::response('', 500)]);
    $delivery = whPending(whHook());
    $delivery->forceFill(['next_attempt_at' => now()->subHour()])->save();
    $this->artisan('webhooks:sweep')->assertSuccessful();

    whAttempt($delivery); // la tâche du balayage : en échec, reprise dans cinq minutes
    whAttempt($delivery); // la tâche d'origine, retrouvée : elle ne prend rien

    Http::assertSentCount(1);
    expect($delivery)->attempt->toBe(1)
        ->and($delivery->next_attempt_at->timestamp)->toBe(now()->addSeconds(300)->timestamp);
});

it('ne reprend ni l\'envoi d\'un webhook désactivé ou d\'une clé révoquée, ni un envoi livré ou abandonné', function () {
    $late = now()->subDay();
    $disabled = whPending(whHook());
    $disabled->forceFill(['next_attempt_at' => $late])->save();
    $disabled->webhook->update(['enabled' => false]);

    // Révoquer une clé désactive ses webhooks ; même resté activé, le webhook d'une clé révoquée ne reçoit rien.
    // L'envoi date d'avant la révocation : dispatch() ne sert plus une clé révoquée.
    $key = ApiKey::factory()->create();
    $revoked = whPending(whHook(attributes: ['api_key_id' => $key->id]));
    $revoked->forceFill(['next_attempt_at' => $late])->save();
    $key->forceFill(['revoked_at' => now()])->save();

    $closed = whPending(whHook());
    $closed->forceFill(['attempt' => 5, 'next_attempt_at' => null])->save(); // abandonné ; livré : même état

    Queue::fake(); // repart d'une file vide : seules compteraient les tâches du balayage
    $this->artisan('webhooks:sweep')->expectsOutput('0 envoi(s) de webhook remis en file.')->assertSuccessful();

    Queue::assertNothingPushed();
    expect($disabled->refresh()->next_attempt_at->timestamp)->toBe($late->timestamp)
        ->and($revoked->refresh()->next_attempt_at->timestamp)->toBe($late->timestamp)
        ->and($closed->refresh()->next_attempt_at)->toBeNull();
});

it('planifie le balayage toutes les quinze minutes, sous un verrou de cinq minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'webhooks:sweep'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/15 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(5);
});

// --- Les huit événements, sans rien de personnel ---

it('émet duel.completed avec des scores, sans aucune ville ni aucun joueur', function () {
    Queue::fake();
    whHook();
    $duel = whLiveDuel();

    playAll($duel, $duel->playerA);
    playAll($duel, $duel->playerB, correct: false);
    $duel->refresh();

    expect(whData('duel.completed'))->toBe([
        'id' => $duel->id, 'mode' => 'live',
        'score_a' => $duel->score_a, 'score_b' => 0, 'outcome' => 'a',
    ]);

    $payload = json_encode(WebhookDelivery::sole()->payload);
    foreach ([$duel->playerA, $duel->playerB] as $player) {
        expect($payload)->not->toContain($player->id)->not->toContain($player->nickname)->not->toContain($player->city);
    }
    expect($payload)->not->toContain('city');
});

it('émet season.closed', function () {
    Queue::fake();
    whHook(['season.closed']);
    $season = snSeason('active');

    app(Seasons::class)->close($season);

    expect(whData('season.closed'))->toBe(['id' => $season->id, 'name' => 'Royaumes', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-28']);
});

it('émet payment.succeeded puis payment.refunded, sans le joueur', function () {
    Queue::fake();
    whHook(['payment.succeeded', 'payment.refunded']);
    $payment = openPayment();
    $expected = ['id' => $payment->id, 'product' => 'test_item', 'amount' => $payment->amount, 'currency' => $payment->currency];

    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);
    app(Payments::class)->sync($payment);
    app(Payments::class)->sync($payment); // relu sans changement : pas de second événement

    FakeGateway::settle($payment->provider_reference, Payment::REFUNDED);
    app(Payments::class)->sync($payment);

    expect(whData('payment.succeeded'))->toBe($expected)
        ->and(whData('payment.refunded'))->toBe($expected);
});

it('émet trail.purchased à la livraison et trail.completed à la dernière étape', function () {
    Queue::fake();
    trailsOn();
    whHook(['trail.purchased', 'trail.completed']);
    $trail = soldTrail();
    $player = trailPlayer();

    $purchase = ownTrail($player, $trail);
    completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->assertOk();
    expect(WebhookDelivery::where('event', 'trail.completed')->count())->toBe(0);
    completeStep($player, $purchase, 2, ['code' => 'CODE-2'])->assertOk();

    expect(whData('trail.purchased'))->toBe(['trail_id' => $trail->id, 'type' => $trail->type, 'gift' => false])
        ->and(whData('trail.completed'))->toBe(['trail_id' => $trail->id, 'type' => $trail->type])
        ->and(json_encode(WebhookDelivery::pluck('payload')))->not->toContain($player->id)->not->toContain($player->nickname);
});

it('émet reward.assigned avec le lot et son sponsor, sans le gagnant', function () {
    Queue::fake();
    whHook(['reward.assigned']);
    $season = rwSeason();
    $reward = rwReward($season, ['sponsor_id' => spSponsor('signed', ['name' => 'Hôtel de la Plage'])->id]);
    rwStandings($season, $winner = rwPlayer('Koffi_229'));

    app(Rewards::class)->assignToFirst($reward);

    expect(whData('reward.assigned'))->toBe(['id' => $reward->id, 'name' => 'Nuit d\'hôtel à Ouidah pour deux', 'sponsor' => 'Hôtel de la Plage'])
        ->and(json_encode(WebhookDelivery::sole()->payload))->not->toContain('Koffi_229')->not->toContain($winner->id)->not->toContain($winner->phone);
});

it('émet question.published à la publication seulement', function () {
    Queue::fake();
    whHook(['question.published']);
    $question = qaQuestion('draft');
    $workflow = app(QuestionWorkflow::class);

    $workflow->submit($question);
    expect(WebhookDelivery::count())->toBe(0);
    $workflow->publish($question, qaMember());

    expect(whData('question.published'))->toBe(['id' => $question->id, 'theme' => $question->theme, 'difficulty' => $question->difficulty]);
});
