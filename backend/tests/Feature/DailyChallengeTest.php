<?php

use App\Models\DailyChallenge;
use App\Models\Duel;
use App\Models\Player;
use App\Models\Question;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Lot 2, groupe E : défi du jour et série. Les aides gamer(), startDuel(), showDuel(), play(), playAll()
// et activeSeason() sont dans DuelMatchTest.php et DuelEngineTest.php.
// Le test commence le lundi 28 décembre 2026 à 10 h, heure de Cotonou (9 h en temps universel).

beforeEach(function () {
    $this->seed();
    $this->travelTo('2026-12-28 09:00:00');
    QuestionFactory::playableBank();
});

function startDaily(Player $player): TestResponse
{
    return startDuel($player, ['mode' => 'daily']);
}

function dailyState(Player $player): array
{
    return test()->actingAs($player, 'sanctum')->getJson('/api/v1/daily-challenge')->assertOk()->json('data');
}

/** Lance le défi du jour et le joue en entier. */
function playDaily(Player $player, bool $correct = true, int $ms = 1000): Duel
{
    $duel = Duel::findOrFail(startDaily($player)->assertCreated()->json('data.duel.id'));
    playAll($duel, $player, $correct, $ms, count: 5);

    return $duel->refresh();
}

// --- E1 : tirage figé du jour ---

it('donne à deux joueurs les cinq mêmes questions, dans le même ordre', function () {
    $first = startDaily(gamer())->assertCreated()->json('data.duel');
    $second = startDaily(gamer())->assertCreated()->json('data.duel');

    expect($first)->toMatchArray(['mode' => 'daily', 'state' => 'playing', 'questions_count' => 5, 'opponent' => null])
        ->and(questionsOf($first['id']))->toHaveCount(5)
        ->and(questionsOf($second['id']))->toBe(questionsOf($first['id']))
        ->and(DailyChallenge::sole()->played_on->toDateString())->toBe('2026-12-28');
});

it('ne change pas le défi quand une question est retirée dans la journée', function () {
    $a = gamer();
    $first = startDaily($a)->json('data.duel.id');
    $questions = questionsOf($first);

    Question::whereKey($questions[0])->update(['status' => 'retired']); // retirée à midi
    Question::factory()->published()->translated('fr', 'en')->count(5)->create(); // et de nouvelles publiées
    $b = gamer();
    $second = Duel::find(startDaily($b)->json('data.duel.id'));

    expect(questionsOf($second->id))->toBe($questions)
        ->and(ask($second, $b)->assertOk()->json('data.question_id'))->toBe($questions[0]);
});

it('change de défi à minuit, heure de Cotonou', function () {
    $a = gamer();
    $this->travelTo('2026-12-28 22:59:00'); // 23 h 59 à Cotonou
    playDaily($a);
    expect(dailyState($a))->toMatchArray(['date' => '2026-12-28', 'played' => true]);

    $this->travelTo('2026-12-28 23:01:00'); // 0 h 01 à Cotonou, encore le 28 en temps universel
    expect(dailyState($a))->toMatchArray(['date' => '2026-12-29', 'played' => false, 'duel_id' => null]);

    startDaily($a)->assertCreated();
    expect(DailyChallenge::orderBy('played_on')->pluck('played_on')->map->toDateString()->all())->toBe(['2026-12-28', '2026-12-29']);
});

it('répond 503 quand la banque ne suffit pas au défi du jour', function () {
    Question::query()->update(['status' => 'retired']);

    startDaily(gamer())->assertStatus(503)->assertJsonPath('error.code', 'maintenance');

    expect(DailyChallenge::count())->toBe(0);
});

it('garde le défi en français quand la banque ne suffit pas dans toutes les langues', function () {
    DB::table('question_translations')->where('locale', 'en')->delete();
    $english = gamer(['locale' => 'en']);

    $duel = Duel::find(startDaily($english)->assertCreated()->json('data.duel.id'));

    expect(ask($duel, $english)->assertOk()->json('data.prompt'))->toBeString()->not->toBeEmpty();
});

// --- E2 : une tentative par joueur ---

it('refuse une seconde tentative, pendant et après le défi', function () {
    $a = gamer();
    $id = startDaily($a)->assertCreated()->json('data.duel.id');

    startDaily($a)->assertStatus(409)->assertJsonPath('error.details.duel_id', $id); // commencé : à reprendre

    playAll(Duel::find($id), $a, count: 5);
    startDaily($a)->assertStatus(409)->assertJsonPath('error.details', null); // fini : c'est joué pour aujourd'hui

    expect(Duel::where('mode', 'daily')->count())->toBe(1);
});

it('ne compte le défi du jour ni comme duel en cours, ni dans la limite par heure', function () {
    $a = gamer();
    startDaily($a)->assertCreated();

    startDuel($a)->assertCreated()->assertJsonPath('data.duel.mode', 'live');
});

it('refuse un mode inconnu, ou un défi par lien en même temps', function (array $body) {
    startDuel(gamer(), $body)->assertStatus(422);
})->with([
    'mode inconnu' => [['mode' => 'weekly']],
    'mode et défi par lien' => [['mode' => 'daily', 'challenge' => '01jd0000000000000000000000-a']],
]);

it('refuse un joueur suspendu', function () {
    startDaily(gamer(['status' => 'suspended']))->assertStatus(403);
});

// --- E3 : GET /daily-challenge ---

it('décrit le défi avant d\'y jouer', function () {
    expect(dailyState(gamer()))->toBe([
        'date' => '2026-12-28', 'questions_count' => 5, 'played' => false, 'duel_id' => null,
        'streak_days' => 0, 'joker_available' => true, 'me' => null, 'leaderboard' => [],
    ]);
});

it('signale un défi commencé, sans rang tant qu\'il n\'est pas fini', function () {
    $a = gamer();
    $id = startDaily($a)->json('data.duel.id');
    play(Duel::find($id), $a);

    expect(dailyState($a))->toMatchArray(['played' => true, 'duel_id' => $id, 'me' => null, 'leaderboard' => []]);
});

it('classe les joueurs du jour par score, puis par ordre d\'arrivée', function () {
    $slow = gamer(['nickname' => 'Lent_01']);
    $fast = gamer(['nickname' => 'Rapide_01', 'city' => 'Paris']);
    $twin = gamer(['nickname' => 'Jumeau_01']);
    $wrong = gamer(['nickname' => 'Perdu_01']);
    $staff = gamer(['nickname' => 'Equipe_01', 'is_staff' => true]);

    playDaily($slow, ms: 4000);   // 5 × 125 = 625
    playDaily($fast, ms: 1000);   // 5 × 143 = 715
    playDaily($twin, ms: 4000);   // 625 aussi, mais arrivé après Lent_01
    playDaily($wrong, correct: false);
    playDaily($staff, ms: 500);   // meilleur score, mais compte de l'équipe

    $state = dailyState($twin);
    expect($state['leaderboard'])->toBe([
        ['rank' => 1, 'nickname' => 'Rapide_01', 'city' => 'Paris', 'score' => 715],
        ['rank' => 2, 'nickname' => 'Lent_01', 'city' => 'Ouidah', 'score' => 625],
        ['rank' => 3, 'nickname' => 'Jumeau_01', 'city' => 'Ouidah', 'score' => 625],
        ['rank' => 4, 'nickname' => 'Perdu_01', 'city' => 'Ouidah', 'score' => 0],
    ])
        ->and($state['me'])->toBe(['rank' => 3, 'score' => 625])
        ->and(dailyState($fast)['me'])->toBe(['rank' => 1, 'score' => 715])
        ->and(dailyState($staff)['me'])->toBe(['rank' => null, 'score' => 730]); // 5 × 146
});

it('ne garde que les dix premiers au classement, mais donne son rang à chacun', function () {
    foreach (range(1, 11) as $i) {
        playDaily(gamer());
    }
    $last = gamer();
    playDaily($last, correct: false);

    $state = dailyState($last);
    expect($state['leaderboard'])->toHaveCount(10)
        ->and($state['me'])->toBe(['rank' => 12, 'score' => 0]);
});

it('clôt à la lecture un défi abandonné en route', function () {
    $a = gamer();
    $id = startDaily($a)->json('data.duel.id');
    play(Duel::find($id), $a);

    $this->travel(5)->minutes();

    expect(dailyState($a)['me'])->toBe(['rank' => 1, 'score' => 143])
        ->and(Duel::find($id)->state)->toBe('finished');
});

it('exige un jeton', function () {
    $this->getJson('/api/v1/daily-challenge')->assertStatus(401);
});

// --- E4 : série de jours ---

it('fait avancer la série d\'un jour à l\'autre, et la montre dans le profil', function () {
    $a = gamer();

    playDaily($a);
    expect($a->refresh()->only(['streak_days']))->toBe(['streak_days' => 1])
        ->and($a->last_played_on->toDateString())->toBe('2026-12-28');

    $this->travelTo('2026-12-29 09:00:00');
    expect(dailyState($a))->toMatchArray(['streak_days' => 1, 'played' => false]); // à jouer aujourd'hui pour continuer
    playDaily($a);

    expect(dailyState($a)['streak_days'])->toBe(2)
        ->and($this->actingAs($a, 'sanctum')->getJson('/api/v1/me')->json('data.player.streak_days'))->toBe(2);
});

it('rattrape un jour manqué avec le joker de la semaine, une seule fois', function () {
    $a = gamer();
    playDaily($a); // lundi 28

    $this->travelTo('2026-12-30 09:00:00'); // mercredi : mardi manqué
    expect(dailyState($a))->toMatchArray(['streak_days' => 1, 'joker_available' => true]);
    playDaily($a);
    expect(dailyState($a))->toMatchArray(['streak_days' => 2, 'joker_available' => false])
        ->and($a->refresh()->streak_joker_used_on->toDateString())->toBe('2026-12-30');

    $this->travelTo('2027-01-01 09:00:00'); // vendredi : jeudi manqué, plus de joker cette semaine
    expect(dailyState($a)['streak_days'])->toBe(0);
    playDaily($a);
    expect(dailyState($a)['streak_days'])->toBe(1);
});

it('remet la série à zéro dans le profil après deux jours sans défi', function () {
    $a = gamer();
    playDaily($a);

    $this->travelTo('2026-12-31 09:00:00');

    expect($this->actingAs($a, 'sanctum')->getJson('/api/v1/me')->json('data.player.streak_days'))->toBe(0)
        ->and($a->refresh()->streak_days)->toBe(1); // la base garde l'ancien compte jusqu'au prochain défi
});

it('ne fait pas avancer la série avec un duel ordinaire', function () {
    $a = gamer();
    $solo = searchAlone($a);
    playAll(Duel::find($solo['id']), $a);

    expect($a->refresh()->streak_days)->toBe(0)
        ->and($a->last_played_on)->toBeNull();
});

it('compte le défi au jour où il a été lancé, même fini après minuit', function () {
    $a = gamer();
    $this->travelTo('2026-12-28 22:59:58'); // 23 h 59 min 58 s à Cotonou
    playDaily($a);                           // cinq secondes de jeu : il finit le 29

    expect($a->refresh()->last_played_on->toDateString())->toBe('2026-12-28');
});

it('crédite la ville du joueur, comme un duel', function () {
    $season = activeSeason();
    $a = gamer(['city' => 'Parakou']);

    playDaily($a); // 715 points → 72

    expect(DB::table('city_scores')->where('season_id', $season)->where('city', 'Parakou')->value('points'))->toBe(72);
});
