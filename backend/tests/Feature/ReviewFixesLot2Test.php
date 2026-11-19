<?php

use App\Models\Duel;
use App\Models\Question;
use App\Services\DuelEngine;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;

// Corrections issues de la relecture du lot 2 (19 novembre 2026) : un test par défaut trouvé.
// Les aides gamer(), recording(), startDuel(), showDuel(), playingDuel(), ask(), reply(), play(), playAll(),
// activeSeason(), startDaily(), playDaily() et reportQuestion() sont dans les autres tests du jeu.

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    QuestionFactory::playableBank();
});

// --- Bloquant : victoires à volonté par le lien de défi ---

it('ne fait gagner ni niveau, ni carte, ni points de ville par un défi relevé par lien', function () {
    $season = activeSeason();
    $mule = gamer(['device_hash' => 'appareil-1']);
    $source = recording(player: $mule, points: 0); // le second compte a laissé filer ses sept questions
    $main = gamer(['device_hash' => 'appareil-1']);

    $id = startDuel($main, ['challenge' => "{$source->id}-a"])->assertCreated()->json('data.duel.id');
    playAll(Duel::find($id), $main);

    $result = showDuel($main, $id)->json('data.duel');
    expect($result)->toMatchArray(['mode' => 'challenge', 'state' => 'finished', 'outcome' => 'win', 'card' => null])
        ->and($result['me'])->toMatchArray(['score' => 1001, 'elo' => 1200, 'elo_delta' => null, 'city_points' => 0])
        ->and(DB::table('player_cards')->count())->toBe(0)
        ->and((int) DB::table('city_scores')->where('season_id', $season)->sum('points'))->toBe(0)
        ->and($main->refresh()->elo)->toBe(1200)
        ->and($mule->refresh()->elo)->toBe(1200);
});

it('accepte un lien de défi recopié en majuscules, pour le bon joueur', function () {
    $source = recording(['nickname' => 'Sena_Calavi']);

    startDuel(gamer(), ['challenge' => strtoupper($source->id).'-A'])
        ->assertCreated()
        ->assertJsonPath('data.duel.opponent.nickname', 'Sena_Calavi');
});

// --- Majeur : ordre des réponses figé ---

it('mélange les réponses à chaque question : « toujours la première » ne gagne pas', function () {
    Question::query()->update(['correct_index' => 0]); // comme le fichier de contenu, qui range souvent la bonne en tête
    $duel = playingDuel();
    $engine = app(DuelEngine::class);

    $shownAt = collect(range(1, 7))->map(fn (int $position) => array_search(0, $engine->answerOrder($duel, $position), true));
    expect($shownAt->unique()->count())->toBeGreaterThan(1);

    $correct = 0;
    foreach (range(1, 7) as $position) {
        ask($duel, $duel->playerA)->assertOk();
        $correct += (int) reply($duel, $duel->playerA, $position, 0)->assertOk()->json('data.is_correct');
    }
    expect($correct)->toBe($shownAt->filter(fn ($index) => $index === 0)->count())->toBeLessThan(7);
});

it('montre les quatre réponses d\'origine, dans le même ordre aux deux joueurs d\'un duel', function () {
    $duel = playingDuel();
    $original = $duel->questions()->first()->translations()->where('locale', 'fr')->value('answers');
    $order = app(DuelEngine::class)->answerOrder($duel, 1);

    $shown = ask($duel, $duel->playerA)->json('data.answers');

    expect($shown)->toBe(array_map(fn (int $index) => $original[$index], $order))
        ->and(ask($duel, $duel->playerB)->json('data.answers'))->toBe($shown);
});

it('rend la bonne réponse à sa place affichée, pas à sa place d\'origine', function () {
    $duel = playingDuel();
    $question = ask($duel, $duel->playerA)->json('data');
    $original = Question::find($question['question_id']);

    $result = play($duel, $duel->playerA)->assertOk()->json('data');

    expect($question['answers'][$result['correct_index']])
        ->toBe($original->translations()->where('locale', 'fr')->value('answers')[$original->correct_index]);
});

// --- Majeur : position démesurée ---

it('refuse une position démesurée sans erreur du serveur', function () {
    $duel = playingDuel();
    ask($duel, $duel->playerA);

    reply($duel, $duel->playerA, 99999, 0)->assertStatus(422);
});

// --- Majeur : duel direct bloqué par l'adversaire ---

it('clôt la partie d\'un joueur qui laisse filer chaque question en revenant juste à temps', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);

    ask($duel, $duel->playerB)->assertOk();          // question 1
    $this->travel(100)->seconds();                    // revient avant les deux minutes
    ask($duel, $duel->playerB)->assertOk();          // question 2
    $this->travel(100)->seconds();                    // 200 s : plus que la durée maximale d'une partie (183 s)

    ask($duel, $duel->playerB)->assertStatus(409);
    expect($duel->refresh()->only(['state', 'winner_id']))->toBe(['state' => 'finished', 'winner_id' => $duel->player_a_id]);
});

it('ne pose pas de question décisive quand les deux joueurs ont abandonné', function () {
    $duel = playingDuel();
    ask($duel, $duel->playerA);
    ask($duel, $duel->playerB);

    $this->travel(5)->minutes();
    $duel = app(DuelEngine::class)->refresh($duel);

    expect($duel->only(['state', 'score_a', 'score_b', 'winner_id']))->toBe(['state' => 'finished', 'score_a' => 0, 'score_b' => 0, 'winner_id' => null])
        ->and($duel->questions()->count())->toBe(7);
});

// --- Mineurs ---

it('n\'ajoute pas la question décisive au score', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);
    playAll($duel, $duel->playerB);

    play($duel, $duel->playerA, ms: 500)->assertJson(['data' => ['is_correct' => true, 'points' => 0, 'score' => 1001]]);
    play($duel, $duel->playerB, ms: 2000)->assertOk();

    expect($duel->refresh()->only(['score_a', 'score_b', 'winner_id']))
        ->toBe(['score_a' => 1001, 'score_b' => 1001, 'winner_id' => $duel->player_a_id]);
});

it('ne fait pas reculer la série quand un défi d\'hier se clôt après celui d\'aujourd\'hui', function () {
    $this->travelTo('2026-12-28 09:00:00');
    $player = gamer();
    $yesterday = startDaily($player)->json('data.duel.id'); // commencé, jamais fini

    $this->travelTo('2026-12-29 09:00:00');
    playDaily($player);
    expect($player->refresh()->last_played_on->toDateString())->toBe('2026-12-29');

    showDuel($player, $yesterday)->assertJsonPath('data.duel.state', 'finished'); // l'ancien défi se clôt maintenant

    expect($player->refresh()->only(['streak_days']))->toBe(['streak_days' => 1])
        ->and($player->last_played_on->toDateString())->toBe('2026-12-29');
});

// --- Majeur : vider la banque par signalements ---

it('plafonne les signalements d\'un joueur par jour', function () {
    config(['duel.reports_per_day' => 2]);
    $duel = playingDuel();
    $player = $duel->playerA;
    foreach (range(1, 3) as $i) {
        play($duel, $player)->assertOk();
    }
    [$first, $second, $third] = $duel->questions()->pluck('questions.id')->all();

    reportQuestion($player, $first)->assertCreated();
    reportQuestion($player, $second)->assertCreated();
    reportQuestion($player, $third)->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');

    $this->travel(1)->days();
    reportQuestion($player, $third)->assertCreated();
});

it('ne laisse pas signaler une question close d\'office après un abandon', function () {
    $duel = playingDuel();
    $player = $duel->playerA;
    play($duel, $player)->assertOk();

    $this->travel(5)->minutes();
    app(DuelEngine::class)->refresh($duel); // les six questions restantes sont closes sans avoir été montrées
    $questions = $duel->questions()->pluck('questions.id')->all();

    reportQuestion($player, $questions[3])->assertStatus(403);
    reportQuestion($player, $questions[0])->assertCreated();
});
