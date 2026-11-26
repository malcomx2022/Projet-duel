<?php

use App\Jobs\SendAnalyticsEvent;
use App\Jobs\SendVerificationCode;
use App\Models\Duel;
use App\Services\Analytics;
use App\Services\Settings;
use Database\Factories\QuestionFactory;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

// Lot 4, groupe D : mesure de l'audience. Les aides gamer(), startDuel(), playingDuel(), asyncDuel(), recording(),
// playAll(), pvPlayer(), pvRequest(), pvConfirm() et PV_PHONE viennent des tests du duel et du téléphone.

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    Queue::fake();
    config(['services.posthog.key' => 'phc_cle_de_test']);
});

/** Événements mis en file, dans l'ordre : [nom, identifiant du joueur, propriétés]. */
function tracked(): array
{
    return Queue::pushed(SendAnalyticsEvent::class)->map(fn ($job) => [$job->event, $job->distinctId, $job->properties])->all();
}

function signUp(array $overrides = []): array
{
    return test()->postJson('/api/v1/players', $overrides + ['nickname' => 'Koffi_229', 'city' => 'Paris', 'locale' => 'fr', 'device_hash' => 'appareil-secret'])
        ->assertCreated()->json('data.player');
}

// --- D2 : interrupteurs ---

it('n\'envoie rien sans clé PostHog dans l\'environnement', function () {
    config(['services.posthog.key' => null]);

    signUp();

    Queue::assertNotPushed(SendAnalyticsEvent::class);
});

it('n\'envoie rien quand la mesure est coupée dans les réglages', function () {
    app(Settings::class)->set('analytics.enabled', false);

    signUp();

    Queue::assertNotPushed(SendAnalyticsEvent::class);
});

// --- D1 : les cinq événements ---

it('mesure une inscription, avec le pays, la ville et la langue seulement', function () {
    $player = signUp();

    expect(tracked())->toBe([['player_registered', $player['id'], ['country' => 'FR', 'city' => 'Paris', 'locale' => 'fr']]]);
});

it('mesure un duel direct fini, une fois par joueur', function () {
    QuestionFactory::playableBank();
    $duel = playingDuel();
    [$a, $b] = [$duel->playerA, $duel->playerB];

    playAll($duel, $a, correct: true);
    playAll($duel, $b, correct: false);

    $duel->refresh();
    expect(tracked())->toEqualCanonicalizing([
        ['duel_finished', $a->id, ['mode' => 'live', 'outcome' => 'win', 'score' => $duel->score_a]],
        ['duel_finished', $b->id, ['mode' => 'live', 'outcome' => 'lose', 'score' => 0]],
    ]);
});

it('mesure une partie contre une partie enregistrée pour le seul joueur présent', function () {
    QuestionFactory::playableBank();
    $duel = asyncDuel([100, 100, 100, 100, 100, 100, 100]);

    playAll($duel, $duel->playerA);

    expect(tracked())->toBe([['duel_finished', $duel->player_a_id, ['mode' => 'async', 'outcome' => 'win', 'score' => $duel->refresh()->score_a]]]);
});

it('mesure un défi par lien relevé, puis sa fin', function () {
    QuestionFactory::playableBank();
    $friend = gamer();
    $source = recording();

    $id = startDuel($friend, ['challenge' => "{$source->id}-a"])->assertCreated()->json('data.duel.id');
    expect(tracked())->toBe([['challenge_accepted', $friend->id, []]]);

    playAll(Duel::findOrFail($id), $friend);

    expect(array_column(tracked(), 0))->toBe(['challenge_accepted', 'duel_finished'])
        ->and(tracked()[1][2]['mode'])->toBe('challenge');
});

it('mesure un défi du jour fini, avec la série, et pas comme un duel', function () {
    QuestionFactory::playableBank();
    $player = gamer();

    $id = startDuel($player, ['mode' => 'daily'])->assertCreated()->json('data.duel.id');
    playAll(Duel::findOrFail($id), $player, count: 5);

    expect(tracked())->toBe([['daily_challenge_finished', $player->id, ['score' => Duel::find($id)->score_a, 'streak_days' => 1]]]);
});

it('mesure un téléphone vérifié, au nom du compte retrouvé le cas échéant', function () {
    $player = pvPlayer();
    pvRequest($player);
    pvConfirm($player, Queue::pushed(SendVerificationCode::class)->last()->code)->assertOk();

    $owner = pvPlayer(['phone' => '+2290197111111', 'phone_verified_at' => now()]);
    $guest = pvPlayer();
    pvRequest($guest, '01 97 11 11 11');
    pvConfirm($guest, Queue::pushed(SendVerificationCode::class)->last()->code)->assertOk();

    expect(tracked())->toBe([
        ['phone_verified', $player->id, ['recovered' => false]],
        ['phone_verified', $owner->id, ['recovered' => true]],
    ]);
});

// --- D2 : aucune donnée personnelle ---

it('ne met dans aucun événement le pseudo, le numéro, l\'appareil ni l\'adresse IP', function () {
    $player = signUp();
    $model = pvPlayer(['nickname' => 'Pseudo_secret']);
    pvRequest($model);
    pvConfirm($model, Queue::pushed(SendVerificationCode::class)->last()->code)->assertOk();

    $jobs = Queue::pushed(SendAnalyticsEvent::class);
    expect($jobs)->toHaveCount(2);

    foreach ($jobs as $job) {
        expect(json_encode([$job->distinctId, $job->properties]))
            ->not->toContain('Koffi_229')->not->toContain('Pseudo_secret')
            ->not->toContain('appareil-secret')->not->toContain('97000000')->not->toContain('127.0.0.1')
            ->and(array_diff(array_keys($job->properties), Analytics::EVENTS[$job->event]))->toBe([]);
    }
});

it('écarte toute propriété hors de la liste de l\'événement', function () {
    app(Analytics::class)->track('phone_verified', 'joueur-1', ['recovered' => true, 'phone' => '+2290197000000', 'nickname' => 'Koffi']);

    expect(tracked())->toBe([['phone_verified', 'joueur-1', ['recovered' => true]]]);
});

it('envoie à PostHog, en Europe, un événement sans profil de personne', function () {
    Http::fake(['*' => Http::response(['status' => 'Ok'])]);

    (new SendAnalyticsEvent('duel_finished', '01jd0000000000000000000000', ['mode' => 'live', 'outcome' => 'win', 'score' => 843], '2026-12-28T10:00:00+00:00'))->handle();

    Http::assertSent(fn ($request) => $request->url() === 'https://eu.i.posthog.com/i/v0/e/'
        && $request->method() === 'POST'
        && $request->data() == [
            'api_key' => 'phc_cle_de_test',
            'event' => 'duel_finished',
            'distinct_id' => '01jd0000000000000000000000',
            'timestamp' => '2026-12-28T10:00:00+00:00',
            'properties' => ['mode' => 'live', 'outcome' => 'win', 'score' => 843, '$process_person_profile' => false, '$geoip_disable' => true],
        ]);
});

// --- D2 : une panne ne gêne aucun joueur ---

it('laisse l\'inscription aboutir quand la file d\'attente est en panne', function () {
    $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new RuntimeException('Redis arrêté'));

    signUp();
});

it('laisse la demande aboutir quand un événement est mal nommé', function () {
    app(Analytics::class)->track('evenement_inconnu', 'joueur-1');

    Queue::assertNotPushed(SendAnalyticsEvent::class);
});

it('fait échouer la tâche, pas le joueur, quand PostHog est en panne', function () {
    Http::fake(['*' => Http::response('panne', 503)]);
    $job = new SendAnalyticsEvent('player_registered', 'joueur-1', [], now()->toIso8601String());

    expect(fn () => $job->handle())->toThrow(RequestException::class)
        ->and($job->tries)->toBe(3);
});

it('n\'appelle pas PostHog si la clé a été retirée entre-temps', function () {
    Http::fake();
    config(['services.posthog.key' => null]);

    (new SendAnalyticsEvent('player_registered', 'joueur-1', [], now()->toIso8601String()))->handle();

    Http::assertNothingSent();
});
