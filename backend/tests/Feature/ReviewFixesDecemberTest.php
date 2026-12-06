<?php

use App\Models\AuditLog;
use App\Models\CheatFlag;
use App\Models\Duel;
use App\Models\DuelAnswer;
use App\Services\DuelEngine;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;

// Corrections issues de la revue complète de décembre 2026 (duel, appariement, tournois, défi du jour).
// Les aides playingDuel(), ask(), play(), playAll() sont dans DuelEngineTest ; gamer(), startDuel(), showDuel()
// dans DuelMatchTest ; startDaily() dans DailyChallengeTest ; tnLive(), tnStart() dans TournamentTest.

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    QuestionFactory::playableBank();
});

it('clôt un duel dont l\'adversaire a été supprimé en route (compte invité fusionné)', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);
    ask($duel, $duel->playerB);
    $duel->playerB->delete(); // PhoneVerification::confirm supprime l'invité qui retrouve son ancien compte

    $this->travel(3)->minutes();

    showDuel($duel->playerA, $duel->id)->assertOk()->assertJsonPath('data.duel.state', 'finished');
    expect($duel->refresh()->winner_id)->toBe($duel->player_a_id);
});

it('compte l\'inactivité devant la question décisive depuis son ajout, pas depuis la dernière réponse', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA); // A a fini vers 7 s

    // B joue lentement, sans jamais rester deux minutes inactif, et finit à égalité vers 140 s.
    $this->travel(10)->seconds();
    foreach (range(1, 7) as $i) {
        play($duel, $duel->playerB)->assertOk();
        $this->travel(19)->seconds();
    }

    expect(ask($duel, $duel->playerA)->assertOk()->json('data'))->toMatchArray(['position' => 8, 'decisive' => true]);
});

it('enregistre une réponse arrivée après l\'échéance au plafond, comme un temps écoulé', function () {
    $duel = playingDuel();

    play($duel, $duel->playerA, correct: true, ms: 60000)->assertOk()->assertJsonPath('data.timed_out', true);

    $answer = DuelAnswer::sole();
    expect($answer->elapsed_ms)->toBe(8000)
        ->and($answer->answered_at->equalTo($answer->served_at->copy()->addSeconds(8)))->toBeTrue();
});

it('garde l\'alerte levée en constatant un abandon à la clôture d\'un tournoi', function () {
    $this->travelTo('2027-01-09 16:00:00');
    $player = gamer();
    $tournament = tnLive($player);
    $duel = Duel::findOrFail(tnStart($player, $tournament)->assertStatus(201)->json('data.duel.id'));
    foreach (range(1, 4) as $i) {
        play($duel, $player, ms: 100)->assertOk(); // trop rapide : sous duel.min_ms
    }
    // puis il quitte

    $this->travelTo('2027-01-09 17:30:00');
    $this->artisan('tournaments:tick')->expectsOutputToContain('En attente : Tournoi du samedi');

    expect($duel->refresh()->state)->toBe('finished')
        ->and(CheatFlag::where('duel_id', $duel->id)->where('decision', 'pending')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'duel.flagged')->exists())->toBeTrue();
});

it('garde la clôture d\'une partie de tournoi abandonnée, constatée en refusant une seconde partie', function () {
    $this->travelTo('2027-01-09 16:00:00');
    $player = gamer();
    $tournament = tnLive($player);
    $duel = Duel::findOrFail(tnStart($player, $tournament)->assertStatus(201)->json('data.duel.id'));
    play($duel, $player)->assertOk();

    $this->travel(3)->minutes();

    tnStart($player, $tournament)->assertStatus(409);
    expect($duel->refresh()->state)->toBe('finished');
});

it('garde la clôture d\'un défi du jour abandonné, constatée en refusant de le relancer', function () {
    $player = gamer();
    $duel = Duel::findOrFail(startDaily($player)->assertCreated()->json('data.duel.id'));
    play($duel, $player)->assertOk();

    $this->travel(3)->minutes();

    startDaily($player)->assertStatus(409);
    expect($duel->refresh()->state)->toBe('finished');
});

it('n\'annule pas une recherche expirée qu\'un adversaire vient d\'engager', function () {
    $a = gamer();
    $id = startDuel($a)->assertCreated()->json('data.duel.id');
    $this->travel(30)->seconds();

    // Entre la lecture de guardInProgress et l'annulation, un adversaire (ou resolve) engage le duel.
    Duel::retrieved(function (Duel $duel) use ($id) {
        if ($duel->id === $id && $duel->state === 'searching') {
            DB::table('duels')->where('id', $id)->update(['state' => 'playing']);
        }
    });

    // Ici l'engagement simulé tombe dans la transaction refusée ; en vrai, il est validé par l'autre requête.
    startDuel($a)->assertStatus(409)->assertJsonPath('error.details.duel_id', $id);
    expect(Duel::find($id)->state)->not->toBe('cancelled')
        ->and(Duel::count())->toBe(1);
});

it('mélange les réponses du défi du jour autrement pour chaque joueur', function () {
    $first = Duel::findOrFail(startDaily(gamer())->assertCreated()->json('data.duel.id'));
    $second = Duel::findOrFail(startDaily(gamer())->assertCreated()->json('data.duel.id'));
    $engine = app(DuelEngine::class);
    $orders = fn (Duel $duel) => array_map(fn (int $position) => $engine->answerOrder($duel, $position), range(1, 5));

    expect($second->questions()->pluck('questions.id')->all())->toBe($first->questions()->pluck('questions.id')->all())
        ->and($orders($second))->not->toBe($orders($first));
});
