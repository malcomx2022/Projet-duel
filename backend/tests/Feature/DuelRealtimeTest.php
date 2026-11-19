<?php

use App\Events\DuelFinished;
use App\Events\OpponentFound;
use App\Events\OpponentProgressed;
use App\Models\Duel;
use App\Models\Player;
use Database\Factories\QuestionFactory;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

// Lot 2, groupe G : temps réel du duel direct. Les aides du duel sont dans DuelEngineTest et DuelMatchTest.
// Une vraie connexion WebSocket ne se teste pas ici : elle se vérifiera avec l'écran de duel (groupe H).

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    QuestionFactory::playableBank();
});

/**
 * Les tests tournent sans diffusion (pilote « null », qui autorise tout). Pour éprouver l'autorisation,
 * on prend le pilote de production avec des clés factices : il signe le canal sans rien envoyer.
 */
function joinChannel(Player $player, string $duelId): TestResponse
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'cle-de-test',
        'broadcasting.connections.reverb.secret' => 'secret-de-test',
        'broadcasting.connections.reverb.app_id' => 'app-de-test',
    ]);
    require base_path('routes/channels.php'); // enregistre le canal auprès de ce pilote

    return test()->actingAs($player, 'sanctum')->postJson('/api/v1/broadcasting/auth', [
        'socket_id' => '1234.5678', 'channel_name' => "private-duel.{$duelId}",
    ]);
}

// --- G1 : canal privé ---

it('ouvre le canal du duel à ses deux joueurs', function () {
    $duel = playingDuel();

    expect(joinChannel($duel->playerA, $duel->id)->assertOk()->json('auth'))->toStartWith('cle-de-test:')
        ->and(joinChannel($duel->playerB, $duel->id)->assertOk()->json('auth'))->toStartWith('cle-de-test:');
});

it('ferme le canal à tout autre joueur', function () {
    $duel = playingDuel();

    joinChannel(gamer(), $duel->id)->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
});

it('ferme le canal d\'un duel différé à l\'auteur de la partie enregistrée', function () {
    $duel = asyncDuel(array_fill(0, 7, 100));

    joinChannel($duel->playerA, $duel->id)->assertOk();
    joinChannel($duel->playerB, $duel->id)->assertStatus(403);
});

it('ferme le canal à un visiteur, à un joueur suspendu et pour un duel inconnu', function () {
    $duel = playingDuel();

    $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-duel.{$duel->id}"])
        ->assertStatus(401);

    $duel->playerA->forceFill(['status' => 'suspended'])->save();
    joinChannel($duel->playerA->refresh(), $duel->id)->assertStatus(403);
    expect(joinChannel(gamer(), '01jd0000000000000000000000')->status())->toBeIn([403, 404]);
});

// --- G2 : événements ---

it('prévient le joueur qui attendait quand un adversaire le rejoint', function () {
    Event::fake([OpponentFound::class]);
    $id = startDuel(gamer())->json('data.duel.id');
    Event::assertNotDispatched(OpponentFound::class); // seul, personne à prévenir

    startDuel(gamer())->assertCreated();

    Event::assertDispatchedTimes(OpponentFound::class, 1);
    Event::assertDispatched(fn (OpponentFound $event) => $event->broadcastOn()->name === "private-duel.{$id}"
        && $event->broadcastAs() === 'opponent.found'
        && $event->broadcastWith() === ['duel_id' => $id]);
});

it('diffuse la progression d\'un joueur sans rien dire de sa réponse', function () {
    Event::fake([OpponentProgressed::class]);
    $duel = playingDuel();

    play($duel, $duel->playerA, correct: true)->assertOk();
    play($duel, $duel->playerB, correct: false)->assertOk();
    play($duel, $duel->playerA, correct: true)->assertOk();

    $sent = Event::dispatched(OpponentProgressed::class)->map(fn (array $call) => $call[0]->broadcastWith())->all();
    expect($sent)->toBe([
        ['duel_id' => $duel->id, 'side' => 'a', 'answered' => 1, 'score' => 143],
        ['duel_id' => $duel->id, 'side' => 'b', 'answered' => 1, 'score' => 0],
        ['duel_id' => $duel->id, 'side' => 'a', 'answered' => 2, 'score' => 286],
    ]);

    $event = Event::dispatched(OpponentProgressed::class)->first()[0];
    expect($event->broadcastOn()->name)->toBe("private-duel.{$duel->id}")
        ->and($event->broadcastAs())->toBe('opponent.progressed')
        // Rien d'autre ne part : ni la réponse choisie, ni la bonne réponse, ni même si elle était juste.
        ->and(array_keys(get_object_vars($event)))->toBe(['duelId', 'side', 'answered', 'score']);
});

it('ne diffuse rien pour une réponse refusée', function () {
    Event::fake([OpponentProgressed::class]);
    $duel = playingDuel();
    $right = play($duel, $duel->playerA)->json('data.correct_index');

    reply($duel, $duel->playerA, 1, $right)->assertStatus(409);

    Event::assertDispatchedTimes(OpponentProgressed::class, 1);
});

it('ne diffuse rien quand le joueur est seul : duel différé et défi du jour', function () {
    Event::fake([OpponentProgressed::class, DuelFinished::class, OpponentFound::class]);
    $async = asyncDuel(array_fill(0, 7, 100));
    $daily = playingDuel([], Duel::factory()->daily(), count: 5);

    playAll($async, $async->playerA);
    playAll($daily, $daily->playerA, count: 5);

    Event::assertNothingDispatched();
});

it('annonce la fin du duel direct une seule fois, aux deux joueurs', function () {
    Event::fake([DuelFinished::class]);
    $duel = playingDuel();

    playAll($duel, $duel->playerA, correct: true);
    Event::assertNotDispatched(DuelFinished::class); // B n'a pas fini
    playAll($duel, $duel->playerB, correct: false);

    Event::assertDispatchedTimes(DuelFinished::class, 1);
    Event::assertDispatched(fn (DuelFinished $event) => $event->broadcastOn()->name === "private-duel.{$duel->id}"
        && $event->broadcastAs() === 'duel.finished'
        && $event->broadcastWith() === ['duel_id' => $duel->id]);
});

it('annonce aussi la fin quand elle vient d\'un abandon constaté à la lecture', function () {
    Event::fake([DuelFinished::class]);
    $duel = playingDuel();
    playAll($duel, $duel->playerA);

    $this->travel(3)->minutes();
    showDuel($duel->playerA, $duel->id)->assertJsonPath('data.duel.state', 'finished');

    Event::assertDispatchedTimes(DuelFinished::class, 1);
});

it('donne à chaque joueur son côté, pour reconnaître ses propres événements', function () {
    $duel = playingDuel();

    expect(showDuel($duel->playerA, $duel->id)->json('data.duel.side'))->toBe('a')
        ->and(showDuel($duel->playerB, $duel->id)->json('data.duel.side'))->toBe('b');
});

// --- G3 : repli par requêtes courtes ---

it('laisse jouer tout le duel quand le serveur de temps réel est en panne', function () {
    // 1 adversaire trouvé + 14 réponses + 1 fin de duel : chaque diffusion est tentée, et chacune échoue.
    $this->mock(BroadcastFactory::class)->shouldReceive('queue')->times(16)->andThrow(new RuntimeException('Reverb injoignable'));
    $a = gamer();
    $b = gamer();
    $id = startDuel($a)->assertCreated()->json('data.duel.id');
    startDuel($b)->assertCreated()->assertJsonPath('data.duel.state', 'playing'); // l'adversaire est trouvé quand même

    $duel = Duel::find($id);
    playAll($duel, $a, correct: true);
    playAll($duel, $b, correct: false);

    // Sans événement, chacun lit l'état et le résultat par requête.
    expect(showDuel($a, $id)->json('data.duel'))->toMatchArray(['state' => 'finished', 'outcome' => 'win'])
        ->and(showDuel($b, $id)->json('data.duel'))->toMatchArray(['state' => 'finished', 'outcome' => 'lose']);
});

it('montre la progression de l\'adversaire par simple lecture du duel', function () {
    $duel = playingDuel();
    play($duel, $duel->playerB)->assertOk();

    expect(showDuel($duel->playerA, $duel->id)->json('data.duel.opponent.score'))->toBe(143);
});

// --- G4 : reprise ---
// La reprise dans les deux minutes et l'abandon au-delà sont testés avec le moteur (DuelEngineTest, C4) :
// ils ne dépendent pas du temps réel.

it('reprend un duel après une coupure, par les mêmes requêtes', function () {
    $duel = playingDuel();
    play($duel, $duel->playerA)->assertOk();
    ask($duel, $duel->playerA); // la question 2 est envoyée, puis la connexion tombe

    $this->travel(60)->seconds();

    $state = showDuel($duel->playerA, $duel->id)->json('data.duel');
    expect($state)->toMatchArray(['state' => 'playing'])
        ->and($state['me']['answers'])->toBe([true, false]) // la question en cours pendant la coupure est perdue
        ->and(ask($duel, $duel->playerA)->assertOk()->json('data.position'))->toBe(3);
});
