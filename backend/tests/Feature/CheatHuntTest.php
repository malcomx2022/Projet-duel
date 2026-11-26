<?php

use App\Models\CheatFlag;
use App\Models\DuelAnswer;
use App\Models\QuestionTranslation;
use App\Services\Settings;
use Database\Factories\QuestionFactory;

/*
 * Lot 4, tâche C2 : chasse à la triche. Chaque test se met à la place d'un tricheur et tente une attaque
 * par l'API réelle. Le nom du test dit le résultat : « tient » quand la défense arrête l'attaque,
 * « PASSE AUJOURD'HUI » quand elle réussit. Ces derniers décrivent l'état actuel, pour qu'une correction
 * les fasse échouer et oblige à les retourner. Le rapport est dans docs/plans/lot-4.md.
 * Les aides gamer(), startDuel(), showDuel(), playingDuel(), asyncDuel(), ask(), reply(), play() et playAll()
 * sont dans DuelEngineTest.php et DuelMatchTest.php.
 */

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    QuestionFactory::playableBank();
});

// --- Attaque 1 : rejouer une requête ---

it('rejeu d\'une réponse : tient, la seconde est refusée et ne rapporte rien', function () {
    $duel = playingDuel();
    $player = $duel->playerA;

    $points = play($duel, $player)->assertOk()->json('data.points');
    expect($points)->toBeGreaterThan(0);

    reply($duel, $player, 1, 0)->assertStatus(409)->assertJsonPath('error.code', 'conflict');
    reply($duel, $player, 1, 1)->assertStatus(409);

    expect(DuelAnswer::where('duel_id', $duel->id)->where('player_id', $player->id)->where('position', 1)->count())->toBe(1)
        ->and((int) DuelAnswer::where('duel_id', $duel->id)->where('player_id', $player->id)->sum('points'))->toBe($points);
});

it('rejeu de la demande de duel : tient, un seul duel en cours par joueur', function () {
    $player = gamer();

    $id = startDuel($player)->assertCreated()->json('data.duel.id');

    startDuel($player)->assertStatus(409)->assertJsonPath('error.details.duel_id', $id);
});

// --- Attaque 2 : modifier le temps ---

it('temps envoyé par le client : tient, seul le temps du serveur compte', function () {
    $honest = playingDuel();
    $cheater = playingDuel();

    $fair = play($honest, $honest->playerA, ms: 7000)->assertOk()->json('data');
    // Mêmes sept secondes, mais le client prétend avoir répondu en une milliseconde et se donne des points.
    $forged = play($cheater, $cheater->playerA, ms: 7000, extra: [
        'elapsed_ms' => 1, 'served_at' => now()->subSeconds(7)->toIso8601String(), 'answered_at' => now()->subSeconds(7)->toIso8601String(),
        'points' => 999, 'is_correct' => true, 'score' => 9999,
    ])->assertOk()->json('data');

    expect($forged['elapsed_ms'])->toBe(7000)
        ->and($forged['points'])->toBe($fair['points'])
        ->and($forged['score'])->toBe($fair['score']);
});

it('mauvaise réponse déclarée juste par le client : tient', function () {
    $duel = playingDuel();

    $result = play($duel, $duel->playerA, correct: false, extra: ['is_correct' => true, 'points' => 150])->assertOk()->json('data');

    expect($result['is_correct'])->toBeFalse()->and($result['points'])->toBe(0);
});

it('redemander la question pour relancer le chrono : tient, le chrono part au premier envoi', function () {
    $duel = playingDuel();
    $player = $duel->playerA;

    expect(ask($duel, $player)->json('data.remaining_ms'))->toBe(8000);
    $this->travel(5)->seconds();
    expect(ask($duel, $player)->json('data'))->toMatchArray(['position' => 1, 'remaining_ms' => 3000]);

    // La bonne réponse arrive après les huit secondes et la tolérance de réseau : temps écoulé, zéro point.
    $late = play($duel, $player, ms: 4100)->assertOk()->json('data');
    expect($late['timed_out'])->toBeTrue()->and($late['points'])->toBe(0);
});

it('sauter une question ou répondre sans l\'avoir demandée : tient', function () {
    $duel = playingDuel();
    $player = $duel->playerA;

    reply($duel, $player, 1, 0)->assertStatus(409); // jamais demandée : pas de chrono, pas de réponse
    ask($duel, $player)->assertOk();
    reply($duel, $player, 2, 0)->assertStatus(409); // la deuxième avant la première

    expect(DuelAnswer::where('duel_id', $duel->id)->whereNotNull('answered_at')->count())->toBe(0);
});

// --- Attaque 3 : créer des comptes en série ---

it('comptes en série sur un appareil : tient, la limite de duels suit l\'appareil', function () {
    app(Settings::class)->set('duel.per_hour', 1);

    startDuel(gamer(['device_hash' => 'appareil-1']))->assertCreated();
    startDuel(gamer(['device_hash' => 'appareil-1']))->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
});

it('comptes en série avec un identifiant d\'appareil inventé à chaque fois : PASSE AUJOURD\'HUI', function () {
    app(Settings::class)->set('duel.per_hour', 1);

    // L'identifiant d'appareil est déclaré par le client : un script en invente un par compte, ou n'en envoie pas.
    startDuel(gamer(['device_hash' => 'appareil-1']))->assertCreated();
    startDuel(gamer(['device_hash' => 'invente-2']))->assertCreated();
    startDuel(gamer(['device_hash' => null]))->assertCreated();
});

// --- Attaque 4 : lire la réponse dans le réseau ---

it('lecture du réseau en cours de duel : tient, ni bonne réponse ni explication avant d\'avoir répondu', function () {
    $duel = playingDuel();
    $player = $duel->playerA;
    play($duel, $player)->assertOk(); // première question jouée : sa correction est connue, c'est normal

    $seen = showDuel($player, $duel->id)->assertOk()->getContent().ask($duel, $player)->assertOk()->getContent();

    // Explications des six questions pas encore répondues : aucune ne doit être sortie.
    $pending = $duel->questions()->wherePivot('position', '>', 1)->pluck('questions.id');
    foreach (QuestionTranslation::whereIn('question_id', $pending)->pluck('explanation') as $explanation) {
        expect($seen)->not->toContain($explanation);
    }

    expect($seen)->not->toContain('correct_index')->not->toContain('"seed"');
});

it('lecture du réseau face à une partie enregistrée : tient, le score adverse ne devance pas le mien', function () {
    $duel = asyncDuel([100, 100, 100, 100, 100, 100, 100]);
    $player = $duel->playerA;

    $before = showDuel($player, $duel->id)->assertOk()->json('data.duel');
    expect($before['opponent']['score'])->toBe(0)
        ->and(array_keys($before['opponent']))->toEqualCanonicalizing(['nickname', 'city', 'score']);

    play($duel, $player)->assertOk();
    // Après ma première réponse, je ne vois de l'adversaire que sa première question.
    expect(showDuel($player, $duel->id)->json('data.duel.opponent.score'))->toBe(100);
});

it('lecture du duel d\'un autre joueur : tient', function () {
    $duel = playingDuel();
    $stranger = gamer();

    showDuel($stranger, $duel->id)->assertStatus(403);
    ask($duel, $stranger)->assertStatus(403);
    reply($duel, $stranger, 1, 0)->assertStatus(403);
});

// --- Attaque 5 : s'affronter soi-même ---

it('son propre lien de défi : tient', function () {
    $author = gamer();
    $source = recording(player: $author);

    startDuel($author, ['challenge' => "{$source->id}-a"])->assertStatus(422);
});

it('deux comptes du même appareil : tient, ils ne sont jamais réunis', function () {
    $first = startDuel(gamer(['device_hash' => 'appareil-1']))->assertCreated()->json('data.duel.id');
    $second = startDuel(gamer(['device_hash' => 'appareil-1']))->assertCreated()->json('data.duel');

    expect($second['id'])->not->toBe($first)->and($second['state'])->toBe('searching');
});

it('deux comptes, deux identifiants d\'appareil, l\'un perd exprès : PASSE AUJOURD\'HUI sous le seuil d\'alerte', function () {
    $threshold = app(Settings::class)->int('anticheat.pair_per_hour'); // 5 au lancement
    $main = gamer(['device_hash' => 'telephone']);
    $puppet = gamer(['device_hash' => 'navigation-privee']);

    // Un duel de moins que le seuil, chaque heure : le compte principal gagne à chaque fois, rien n'est signalé.
    foreach (range(1, $threshold - 1) as $i) {
        $duel = playingDuel(['player_a_id' => $main->id, 'player_b_id' => $puppet->id]);
        playAll($duel, $main, correct: true);
        playAll($duel, $puppet, correct: false);
    }

    expect($main->refresh()->elo)->toBeGreaterThan(1200)
        ->and($puppet->refresh()->elo)->toBeLessThan(1200)
        ->and(CheatFlag::count())->toBe(0);

    // Au duel suivant, le seuil est atteint : l'alerte part, mais elle ne bloque rien toute seule.
    $duel = playingDuel(['player_a_id' => $main->id, 'player_b_id' => $puppet->id]);
    playAll($duel, $main, correct: true);
    playAll($duel, $puppet, correct: false);

    expect(CheatFlag::where('rule', 'loop')->count())->toBe(1);
});
