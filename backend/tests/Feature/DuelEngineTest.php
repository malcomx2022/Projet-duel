<?php

use App\Models\Duel;
use App\Models\DuelAnswer;
use App\Models\Player;
use App\Models\Question;
use App\Services\DuelEngine;
use Database\Factories\DuelFactory;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Lot 2, groupe C : moteur du duel. Le temps est figé, puis avancé à la main : c'est celui du serveur.
// Avec les réglages du lancement, une bonne réponse à 1 s vaut 143 points (voir ScoringTest).

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
});

function playingDuel(array $attributes = [], ?DuelFactory $factory = null, int $count = 7): Duel
{
    if (! Question::query()->exists()) {
        QuestionFactory::playableBank();
    }

    $duel = ($factory ?? Duel::factory())->create($attributes);
    foreach (Question::orderBy('id')->take($count)->get() as $index => $question) {
        $duel->questions()->attach($question->id, ['position' => $index + 1]);
    }

    return $duel;
}

/** Duel différé : le joueur A contre une partie enregistrée dont on donne les points, question par question. */
function asyncDuel(array $recordedPoints): Duel
{
    $recorded = Player::factory()->create();
    $source = playingDuel(['player_a_id' => $recorded->id, 'state' => 'finished']);

    foreach ($recordedPoints as $index => $points) {
        DuelAnswer::create([
            'duel_id' => $source->id, 'player_id' => $recorded->id, 'position' => $index + 1, 'answer_index' => 0,
            'is_correct' => $points > 0, 'elapsed_ms' => 1000, 'points' => $points, 'served_at' => now(), 'answered_at' => now(),
        ]);
    }

    return playingDuel(['mode' => 'async', 'player_b_id' => $recorded->id, 'source_duel_id' => $source->id]);
}

function ask(Duel $duel, Player $player): TestResponse
{
    return test()->actingAs($player, 'sanctum')->getJson("/api/v1/duels/{$duel->id}/question");
}

function reply(Duel $duel, Player $player, int $position, ?int $answerIndex, array $extra = []): TestResponse
{
    return test()->actingAs($player, 'sanctum')
        ->postJson("/api/v1/duels/{$duel->id}/answers", ['position' => $position, 'answer_index' => $answerIndex] + $extra);
}

/** Demande la question, laisse passer $ms millisecondes, puis répond juste ou faux. */
function play(Duel $duel, Player $player, bool $correct = true, int $ms = 1000, array $extra = []): TestResponse
{
    $question = ask($duel, $player)->assertOk()->json('data');
    test()->travel($ms)->milliseconds();
    // Les réponses sont mélangées à chaque question : on cherche où la bonne est affichée.
    $right = array_search(
        Question::find($question['question_id'])->correct_index,
        app(DuelEngine::class)->answerOrder($duel, $question['position']),
        true,
    );

    return reply($duel, $player, $question['position'], $correct ? $right : ($right + 1) % 4, $extra);
}

function playAll(Duel $duel, Player $player, bool $correct = true, int $ms = 1000, int $count = 7): void
{
    foreach (range(1, $count) as $i) {
        play($duel, $player, $correct, $ms)->assertOk();
    }
}

function activeSeason(): int
{
    return DB::table('seasons')->insertGetId([
        'name' => 'Pré-saison', 'starts_on' => now()->subDay(), 'ends_on' => now()->addMonth(), 'status' => 'active',
    ]);
}

// --- C1 : GET /duels/{id}/question ---

it('envoie la question sans sa bonne réponse ni son explication', function () {
    $duel = playingDuel();
    $question = $duel->questions()->first();

    $response = ask($duel, $duel->playerA)->assertOk();

    expect(array_keys($response->json('data')))
        ->toBe(['position', 'total', 'decisive', 'question_id', 'theme', 'prompt', 'answers', 'seconds', 'remaining_ms'])
        ->and($response->json('data'))->toMatchArray([
            'position' => 1, 'total' => 7, 'decisive' => false, 'question_id' => $question->id,
            'theme' => $question->theme, 'seconds' => 8, 'remaining_ms' => 8000,
        ])
        ->and($response->json('data.answers'))->toHaveCount(4)
        ->and($response->getContent())
        ->not->toContain('correct_index')
        ->not->toContain('explanation')
        ->not->toContain($question->translations()->where('locale', 'fr')->value('explanation'));
});

it('renvoie la même question au second appel : le temps a continué de courir', function () {
    $duel = playingDuel();
    $first = ask($duel, $duel->playerA)->json('data');

    $this->travel(2500)->milliseconds();
    $second = ask($duel, $duel->playerA)->assertOk()->json('data');

    expect($second['question_id'])->toBe($first['question_id'])
        ->and($second['position'])->toBe(1)
        ->and($second['remaining_ms'])->toBe(5500)
        ->and(DuelAnswer::count())->toBe(1);
});

it('sert la question dans la langue du joueur', function () {
    $duel = playingDuel();
    $duel->playerB->update(['locale' => 'en']);
    $question = $duel->questions()->first();

    expect(ask($duel, $duel->playerA)->json('data.prompt'))->toBe($question->translations()->where('locale', 'fr')->value('prompt'))
        ->and(ask($duel, $duel->playerB->refresh())->json('data.prompt'))->toBe($question->translations()->where('locale', 'en')->value('prompt'));
});

it('refuse la question à qui ne joue pas ce duel', function () {
    $duel = playingDuel();

    ask($duel, Player::factory()->create())->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/duels/{$duel->id}/question")->assertStatus(401);
    expect(DuelAnswer::count())->toBe(0);
});

it('répond 404 pour un duel inconnu', function () {
    $this->actingAs(Player::factory()->create(), 'sanctum')
        ->getJson('/api/v1/duels/01JD0000000000000000000000/question')
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('répond 409 quand le duel n\'est pas en cours', function (string $state) {
    $duel = playingDuel(['state' => $state]);

    ask($duel, $duel->playerA)->assertStatus(409)->assertJsonPath('error.code', 'conflict');
})->with(['searching', 'finished', 'cancelled']);

it('passe à la question suivante quand le joueur a laissé filer le temps', function () {
    $duel = playingDuel();
    $first = ask($duel, $duel->playerA)->json('data');

    $this->travel(8600)->milliseconds(); // dans la tolérance de réseau : la question reste ouverte
    expect(ask($duel, $duel->playerA)->json('data'))->toMatchArray(['position' => 1, 'remaining_ms' => 0]);

    $this->travel(500)->milliseconds(); // 9,1 s : l'échéance et la tolérance sont passées
    expect(ask($duel, $duel->playerA)->json('data.position'))->toBe(2);

    $timedOut = DuelAnswer::where('position', 1)->sole();
    expect($timedOut->only(['answer_index', 'is_correct', 'points', 'elapsed_ms']))
        ->toBe(['answer_index' => null, 'is_correct' => false, 'points' => 0, 'elapsed_ms' => 8000])
        ->and(Question::find($first['question_id'])->plays_count)->toBe(1);
});

// --- C2 : POST /duels/{id}/answers ---

it('note une bonne réponse et ne livre la correction qu\'à ce moment', function () {
    $duel = playingDuel();
    $question = $duel->questions()->first();

    $response = play($duel, $duel->playerA, correct: true, ms: 3040)->assertOk();

    expect($response->json('data'))->toBe([
        'position' => 1, 'is_correct' => true, 'timed_out' => false,
        'correct_index' => array_search($question->correct_index, app(DuelEngine::class)->answerOrder($duel, 1), true),
        'explanation' => $question->translations()->where('locale', 'fr')->value('explanation'),
        'points' => 131, 'elapsed_ms' => 3040, 'score' => 131, 'opponent_score' => 0, 'finished' => false,
    ])
        ->and($duel->refresh()->score_a)->toBe(131)
        ->and($question->refresh()->only(['plays_count', 'correct_count']))->toBe(['plays_count' => 1, 'correct_count' => 1]);
});

it('ne donne aucun point à une mauvaise réponse, mais montre la bonne', function () {
    $duel = playingDuel();
    $question = $duel->questions()->first();

    play($duel, $duel->playerA, correct: false)->assertOk()->assertJson(['data' => [
        'is_correct' => false, 'timed_out' => false, 'points' => 0, 'score' => 0, 'correct_index' => array_search($question->correct_index, app(DuelEngine::class)->answerOrder($duel, 1), true),
    ]]);

    expect($question->refresh()->only(['plays_count', 'correct_count']))->toBe(['plays_count' => 1, 'correct_count' => 0]);
});

it('ignore tout temps et tout score envoyés par le client', function () {
    $duel = playingDuel();

    $response = play($duel, $duel->playerA, ms: 4000, extra: [
        'elapsed_ms' => 1, 'served_at' => now()->toIso8601String(), 'points' => 9999, 'is_correct' => true, 'score' => 9999,
    ])->assertOk();

    expect($response->json('data'))->toMatchArray(['elapsed_ms' => 4000, 'points' => 125, 'score' => 125]);
});

it('ne donne pas de bonus à une réponse plus rapide que 400 ms', function () {
    $duel = playingDuel();

    play($duel, $duel->playerA, ms: 200)->assertOk()->assertJson(['data' => ['is_correct' => true, 'points' => 100]]);
});

it('compte comme temps écoulé une réponse arrivée après 8 secondes, même juste', function () {
    $duel = playingDuel();

    play($duel, $duel->playerA, correct: true, ms: 9500)->assertOk()->assertJson(['data' => [
        'timed_out' => true, 'is_correct' => false, 'points' => 0, 'score' => 0,
    ]]);

    expect(DuelAnswer::sole()->answer_index)->toBeNull();
});

it('accepte sans bonus une réponse arrivée dans la tolérance de réseau', function () {
    $duel = playingDuel();

    play($duel, $duel->playerA, correct: true, ms: 8600)->assertOk()->assertJson(['data' => [
        'timed_out' => false, 'is_correct' => true, 'points' => 100,
    ]]);
});

it('enregistre un temps écoulé constaté par le client', function () {
    $duel = playingDuel();
    ask($duel, $duel->playerA);

    reply($duel, $duel->playerA, 1, null)->assertOk()->assertJson(['data' => ['timed_out' => true, 'points' => 0]]);
});

it('refuse une seconde réponse à la même question', function () {
    $duel = playingDuel();
    $first = play($duel, $duel->playerA)->assertOk();
    $right = $first->json('data.correct_index');

    reply($duel, $duel->playerA, 1, $right)->assertStatus(409)->assertJsonPath('error.code', 'conflict');

    expect($duel->refresh()->score_a)->toBe(143)
        ->and(DuelAnswer::count())->toBe(1);
});

it('refuse une réponse à une question qui n\'a pas été envoyée', function (int $position) {
    $duel = playingDuel();
    ask($duel, $duel->playerA); // seule la question 1 est envoyée

    reply($duel, $duel->playerA, $position, 0)->assertStatus(409);

    expect($duel->refresh()->score_a)->toBe(0);
})->with(['la suivante' => 2, 'la dernière' => 7, 'hors du duel' => 12]);

it('refuse une réponse sans avoir demandé la question', function () {
    $duel = playingDuel();

    reply($duel, $duel->playerA, 1, 0)->assertStatus(409);
});

it('refuse une réponse mal formée', function (array $body, string $field) {
    $duel = playingDuel();
    ask($duel, $duel->playerA);

    $this->postJson("/api/v1/duels/{$duel->id}/answers", $body)
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => [$field]]]);
})->with([
    'réponse hors de 0 à 3' => [['position' => 1, 'answer_index' => 4], 'answer_index'],
    'réponse négative' => [['position' => 1, 'answer_index' => -1], 'answer_index'],
    'réponse absente' => [['position' => 1], 'answer_index'],
    'position absente' => [['answer_index' => 0], 'position'],
    'position nulle' => [['position' => 0, 'answer_index' => 0], 'position'],
]);

it('refuse la réponse de qui ne joue pas ce duel', function () {
    $duel = playingDuel();
    ask($duel, $duel->playerA);

    reply($duel, Player::factory()->create(), 1, 0)->assertStatus(403);
});

it('fait avancer le score de la partie enregistrée au rythme du joueur', function () {
    $duel = asyncDuel([100, 0, 150, 0, 0, 0, 0]);

    expect(play($duel, $duel->playerA)->json('data.opponent_score'))->toBe(100)
        ->and(play($duel, $duel->playerA)->json('data.opponent_score'))->toBe(100)
        ->and(play($duel, $duel->playerA)->json('data.opponent_score'))->toBe(250);
});

// --- C4 : clôture ---

it('clôt le duel quand les deux joueurs ont fini, et désigne le vainqueur', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA, correct: true);
    expect($duel->refresh()->state)->toBe('playing'); // B n'a pas joué

    ask($duel, $duel->playerA)->assertStatus(409); // A n'a plus de question

    foreach (range(1, 6) as $i) {
        play($duel, $duel->playerB, correct: false)->assertJsonPath('data.finished', false);
    }
    play($duel, $duel->playerB, correct: false)->assertJsonPath('data.finished', true);

    $duel->refresh();
    expect($duel->only(['state', 'score_a', 'score_b', 'winner_id']))
        ->toBe(['state' => 'finished', 'score_a' => 1001, 'score_b' => 0, 'winner_id' => $duel->player_a_id])
        ->and($duel->finished_at)->not->toBeNull();
});

it('laisse deux minutes à un joueur absent avant de clore sa partie', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);
    ask($duel, $duel->playerB); // B reçoit sa première question, puis disparaît

    $this->travel(100)->seconds();
    expect(app(DuelEngine::class)->refresh($duel)->state)->toBe('playing');

    $this->travel(30)->seconds(); // 130 s : plus de 2 minutes après l'échéance de sa question
    $duel = app(DuelEngine::class)->refresh($duel);

    expect($duel->only(['state', 'score_b', 'winner_id']))->toBe(['state' => 'finished', 'score_b' => 0, 'winner_id' => $duel->player_a_id])
        ->and(DuelAnswer::where('player_id', $duel->player_b_id)->whereNotNull('answered_at')->where('points', 0)->count())->toBe(7);
});

it('ne compte plus la réponse d\'un joueur revenu après deux minutes', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);
    ask($duel, $duel->playerB);

    $this->travel(3)->minutes();

    reply($duel, $duel->playerB, 1, 0)->assertStatus(409);
    ask($duel, $duel->playerB)->assertStatus(409);
    expect($duel->refresh()->only(['state', 'score_b']))->toBe(['state' => 'finished', 'score_b' => 0]);
});

it('laisse reprendre un duel interrompu moins de deux minutes : seule la question en cours est perdue', function () {
    $duel = playingDuel();
    ask($duel, $duel->playerA);

    $this->travel(90)->seconds(); // coupure de réseau

    expect(ask($duel, $duel->playerA)->assertOk()->json('data.position'))->toBe(2);
    play($duel, $duel->playerA)->assertOk()->assertJsonPath('data.points', 143);
    expect($duel->refresh()->state)->toBe('playing');
});

// --- C5 : question décisive ---

it('ajoute une question décisive quand un duel direct finit à égalité', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);
    playAll($duel, $duel->playerB);

    $duel->refresh();
    $decisive = $duel->questions()->wherePivot('decisive', true)->sole();
    expect($duel->only(['state', 'score_a', 'score_b']))->toBe(['state' => 'playing', 'score_a' => 1001, 'score_b' => 1001])
        ->and($duel->questions()->count())->toBe(8)
        ->and($duel->questions()->wherePivot('decisive', false)->pluck('questions.id'))->not->toContain($decisive->id);

    expect(ask($duel, $duel->playerA)->json('data'))->toMatchArray([
        'position' => 8, 'total' => 8, 'decisive' => true, 'question_id' => $decisive->id,
    ]);
});

it('départage par la question décisive', function (array $a, array $b, ?string $winner) {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);
    playAll($duel, $duel->playerB);

    play($duel, $duel->playerA, ...$a)->assertOk();
    play($duel, $duel->playerB, ...$b)->assertOk()->assertJsonPath('data.finished', true);

    $duel->refresh();
    expect($duel->state)->toBe('finished')
        ->and($duel->winner_id)->toBe($winner ? $duel->{"player_{$winner}_id"} : null)
        ->and($duel->questions()->count())->toBe(8); // une seule question décisive, jamais deux
})->with([
    'seul A répond juste' => [['correct' => true], ['correct' => false], 'a'],
    'seul B répond juste' => [['correct' => false], ['correct' => true], 'b'],
    'deux bonnes réponses : A plus rapide' => [['ms' => 500], ['ms' => 2000], 'a'],
    'deux bonnes réponses : B plus rapide' => [['ms' => 3000], ['ms' => 900], 'b'],
    'deux erreurs : égalité' => [['correct' => false], ['correct' => false], null],
    'deux bonnes réponses dans le même temps : égalité' => [['ms' => 1500], ['ms' => 1500], null],
]);

it('laisse l\'égalité telle quelle en duel différé, sans question décisive', function () {
    $duel = asyncDuel(array_fill(0, 7, 143));

    playAll($duel, $duel->playerA);

    $duel->refresh();
    expect($duel->only(['state', 'score_a', 'score_b', 'winner_id', 'elo_delta_a']))
        ->toBe(['state' => 'finished', 'score_a' => 1001, 'score_b' => 1001, 'winner_id' => null, 'elo_delta_a' => 0])
        ->and($duel->questions()->count())->toBe(7);
});

// --- C6 : niveau Elo et points de ville ---

it('fait monter le vainqueur et descendre le vaincu du même nombre de points', function (int $eloA, int $eloB, int $delta) {
    $duel = playingDuel();
    $duel->playerA->forceFill(['elo' => $eloA])->save();
    $duel->playerB->forceFill(['elo' => $eloB])->save();

    playAll($duel, $duel->playerA, correct: true);
    playAll($duel, $duel->playerB, correct: false);

    $duel->refresh();
    expect($duel->only(['elo_delta_a', 'elo_delta_b']))->toBe(['elo_delta_a' => $delta, 'elo_delta_b' => -$delta])
        ->and($duel->playerA->elo)->toBe($eloA + $delta)
        ->and($duel->playerB->elo)->toBe($eloB - $delta);
})->with([
    'niveaux égaux' => [1200, 1200, 16],
    'le favori gagne' => [1400, 1200, 8],
    'l\'outsider gagne' => [1200, 1400, 24],
]);

it('ne touche pas au niveau de l\'auteur d\'une partie enregistrée', function () {
    $duel = asyncDuel(array_fill(0, 7, 100));

    playAll($duel, $duel->playerA);

    $duel->refresh();
    expect($duel->only(['score_a', 'score_b', 'winner_id', 'elo_delta_a', 'elo_delta_b', 'city_points_b']))->toBe([
        'score_a' => 1001, 'score_b' => 700, 'winner_id' => $duel->player_a_id,
        'elo_delta_a' => 16, 'elo_delta_b' => null, 'city_points_b' => null,
    ])
        ->and($duel->playerA->elo)->toBe(1216)
        ->and($duel->playerB->elo)->toBe(1200);
});

it('crédite la ville de chaque joueur de son score divisé par 10, victoire ou défaite', function () {
    $season = activeSeason();
    DB::table('city_scores')->insert(['season_id' => $season, 'city' => 'Ouidah', 'country' => 'BJ', 'kind' => 'home', 'points' => 50]);
    $duel = playingDuel(['season_id' => $season]);
    $duel->playerB->update(['city' => 'Paris']);

    playAll($duel, $duel->playerA, correct: true);              // 7 × 143 = 1001 → 100 points
    play($duel, $duel->playerB, correct: true)->assertOk();     // 143 → 14 points, et B perd le duel
    playAll($duel, $duel->playerB, correct: false, count: 6);

    $duel->refresh();
    // Le duel retient la ville créditée : une annulation la débitera, même après un déménagement (revue du 12 décembre).
    expect($duel->only(['winner_id', 'city_points_a', 'city_points_b', 'city_a', 'city_b']))
        ->toBe(['winner_id' => $duel->player_a_id, 'city_points_a' => 100, 'city_points_b' => 14, 'city_a' => 'Ouidah', 'city_b' => 'Paris'])
        ->and(DB::table('city_scores')->where('season_id', $season)->orderBy('city')->get(['city', 'country', 'kind', 'points'])->map(fn ($row) => (array) $row)->all())
        ->toBe([
            ['city' => 'Ouidah', 'country' => 'BJ', 'kind' => 'home', 'points' => 150],
            ['city' => 'Paris', 'country' => 'FR', 'kind' => 'diaspora', 'points' => 14],
        ]);
});

it('ne donne aucun point de ville hors saison active', function () {
    $duel = playingDuel(); // season_id nul : aucune saison active à la création du duel

    playAll($duel, $duel->playerA, correct: true);
    playAll($duel, $duel->playerB, correct: false);

    expect($duel->refresh()->only(['state', 'city_points_a', 'city_points_b']))
        ->toBe(['state' => 'finished', 'city_points_a' => 0, 'city_points_b' => 0])
        ->and(DB::table('city_scores')->count())->toBe(0);
});

it('ne crédite pas la ville d\'un compte de l\'équipe', function () {
    $duel = playingDuel(['season_id' => activeSeason()]);
    $duel->playerA->forceFill(['is_staff' => true])->save();

    playAll($duel, $duel->playerA, correct: true);
    playAll($duel, $duel->playerB, correct: false);

    expect($duel->refresh()->city_points_a)->toBe(0)
        ->and(DB::table('city_scores')->where('city', 'Ouidah')->sum('points'))->toBe(0);
});

it('joue le défi du jour seul : un score, des points de ville, aucun niveau en jeu', function () {
    $duel = playingDuel(['season_id' => activeSeason()], Duel::factory()->daily(), count: 5);

    foreach (range(1, 4) as $i) {
        play($duel, $duel->playerA)->assertJson(['data' => ['opponent_score' => null, 'finished' => false]]);
    }
    play($duel, $duel->playerA)->assertJsonPath('data.finished', true);

    $duel->refresh();
    expect($duel->only(['state', 'score_a', 'winner_id', 'elo_delta_a', 'city_points_a']))
        ->toBe(['state' => 'finished', 'score_a' => 715, 'winner_id' => null, 'elo_delta_a' => null, 'city_points_a' => 72])
        ->and($duel->playerA->elo)->toBe(1200);
});

// --- Serveur qui fait foi ---

it('ne laisse jamais sortir la bonne réponse avant celle du joueur, sur tout un duel', function () {
    $duel = playingDuel();

    foreach (range(1, 7) as $i) {
        $response = ask($duel, $duel->playerA)->assertOk();
        $question = Question::with('translations')->find($response->json('data.question_id'));

        expect($response->json('data'))->not->toHaveKeys(['correct_index', 'explanation', 'is_correct'])
            ->and($response->getContent())->not->toContain($question->translations->firstWhere('locale', 'fr')->explanation);

        reply($duel, $duel->playerA, $i, $question->correct_index)->assertOk();
    }
});
