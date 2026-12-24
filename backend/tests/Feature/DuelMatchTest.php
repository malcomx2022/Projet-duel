<?php

use App\Models\Duel;
use App\Models\DuelAnswer;
use App\Models\Player;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Services\Settings;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Lot 2, groupe D : lancer un duel, trouver un adversaire, lire le résultat.
// Les aides playingDuel(), ask(), play(), playAll() et activeSeason() sont dans DuelEngineTest.php.

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    QuestionFactory::playableBank(); // 21 questions : trois parties de 7 sans question commune
});

/** Joueur relu depuis la base, avec ses valeurs par défaut (niveau 1200, statut actif). */
function gamer(array $attributes = []): Player
{
    return Player::factory()->create($attributes)->refresh();
}

function startDuel(Player $player, array $body = []): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson('/api/v1/duels', $body);
}

function showDuel(Player $player, string $duelId): TestResponse
{
    return test()->actingAs($player, 'sanctum')->getJson("/api/v1/duels/{$duelId}");
}

/** Lance un duel pour un joueur seul et laisse passer le délai de recherche. */
function searchAlone(Player $player): array
{
    $id = startDuel($player)->assertCreated()->json('data.duel.id');
    test()->travel(10)->seconds();

    return showDuel($player, $id)->assertOk()->json('data.duel');
}

/**
 * Partie enregistrée : un duel terminé, joué seul, sur 7 questions de la banque prises à partir de $offset.
 */
function recording(array $author = [], int $offset = 0, ?Player $player = null, int $points = 100): Duel
{
    $player ??= gamer($author);
    $duel = Duel::factory()->create([
        'mode' => 'async', 'player_a_id' => $player->id, 'player_b_id' => null,
        'state' => 'finished', 'finished_at' => now(), 'score_a' => 7 * $points,
    ]);

    foreach (Question::orderBy('id')->skip($offset)->take(7)->get() as $index => $question) {
        $duel->questions()->attach($question->id, ['position' => $index + 1]);
        DuelAnswer::create([
            'duel_id' => $duel->id, 'player_id' => $player->id, 'position' => $index + 1, 'answer_index' => 0,
            'is_correct' => $points > 0, 'elapsed_ms' => 1000, 'points' => $points, 'served_at' => now(), 'answered_at' => now(),
        ]);
    }

    return $duel;
}

function questionsOf(string $duelId): array
{
    return Duel::findOrFail($duelId)->questions()->pluck('questions.id')->all();
}

// --- D1 : POST /duels, duel direct ---

it('met en recherche un joueur seul, sans tirer encore de question', function () {
    $duel = startDuel(gamer())->assertCreated()->json('data.duel');

    expect($duel)->toMatchArray([
        'mode' => 'live', 'state' => 'searching', 'outcome' => null, 'questions_count' => 7, 'seconds' => 8,
        'channel' => "duel.{$duel['id']}", 'opponent' => null, 'card' => null, 'challenge_url' => null,
        'me' => ['score' => 0, 'elo' => 1200, 'elo_delta' => null, 'city' => 'Ouidah', 'city_points' => null, 'answers' => []],
    ])
        ->and(questionsOf($duel['id']))->toBe([]);
});

it('réunit deux joueurs de niveau proche dans le même duel', function () {
    $season = activeSeason();
    $a = gamer(['nickname' => 'Koffi_229']);
    $b = gamer(['nickname' => 'Adjoa_B', 'elo' => 1350, 'city' => 'Paris']);
    $id = startDuel($a)->json('data.duel.id');

    $this->travel(3)->seconds();
    $joined = startDuel($b)->assertCreated()->json('data.duel');

    expect($joined)->toMatchArray(['id' => $id, 'mode' => 'live', 'state' => 'playing', 'questions_count' => 7])
        ->and($joined['opponent'])->toBe(['nickname' => 'Koffi_229', 'city' => 'Ouidah', 'score' => 0])
        ->and(showDuel($a, $id)->json('data.duel.opponent'))->toBe(['nickname' => 'Adjoa_B', 'city' => 'Paris', 'score' => 0])
        ->and(Duel::count())->toBe(1)
        ->and(Duel::sole()->season_id)->toBe($season);

    $duel = Duel::sole();
    expect(ask($duel, $a)->assertOk()->json('data.question_id'))->toBe(ask($duel, $b)->assertOk()->json('data.question_id'));
});

it('n\'apparie pas deux joueurs qui ne doivent pas se rencontrer', function (array $waiting, array $arriving, int $wait) {
    $a = gamer($waiting);
    $b = gamer($arriving);
    $first = startDuel($a)->json('data.duel.id');
    if (($waiting['status'] ?? null) === 'suspended_after') {
        $a->forceFill(['status' => 'suspended'])->save();
    }

    $this->travel($wait)->seconds();
    $second = startDuel($b)->assertCreated()->json('data.duel');

    expect($second['id'])->not->toBe($first)
        ->and($second['state'])->toBe('searching');
})->with([
    'écart de niveau trop grand' => [[], ['elo' => 1500], 1],
    'même appareil' => [['device_hash' => 'appareil-1'], ['device_hash' => 'appareil-1'], 1],
    'joueur suspendu pendant sa recherche' => [['status' => 'suspended_after'], [], 1],
    'recherche vieille de plus de 10 secondes' => [[], [], 11],
]);

// --- D2 : bascule en différé ---

it('attend 10 secondes avant de proposer une partie enregistrée', function () {
    $source = recording(['nickname' => 'Sena_Calavi']);
    $a = gamer();
    $id = startDuel($a)->json('data.duel.id');

    $this->travel(9)->seconds();
    showDuel($a, $id)->assertJsonPath('data.duel.state', 'searching');

    $this->travel(1)->seconds();
    $duel = showDuel($a, $id)->assertOk()->json('data.duel');

    expect($duel)->toMatchArray(['mode' => 'async', 'state' => 'playing', 'questions_count' => 7, 'outcome' => null])
        ->and($duel['opponent'])->toBe(['nickname' => 'Sena_Calavi', 'city' => 'Ouidah', 'score' => 0])
        ->and(Duel::find($id)->source_duel_id)->toBe($source->id)
        ->and(questionsOf($id))->toBe(questionsOf($source->id));
});

it('fait avancer le score de la partie enregistrée, puis donne le résultat', function () {
    recording(points: 100);
    $a = gamer();
    $duel = Duel::find(searchAlone($a)['id']);

    play($duel, $a)->assertJsonPath('data.opponent_score', 100);
    expect(showDuel($a, $duel->id)->json('data.duel.opponent.score'))->toBe(100);

    playAll($duel, $a, count: 6);

    expect(showDuel($a, $duel->id)->json('data.duel'))->toMatchArray(['state' => 'finished', 'outcome' => 'win'])
        ->and(showDuel($a, $duel->id)->json('data.duel.opponent.score'))->toBe(700);
});

// --- D3 : choix de la partie enregistrée ---

it('choisit la partie du joueur de niveau le plus proche', function () {
    recording(['elo' => 1600], offset: 0);
    $near = recording(['elo' => 1250], offset: 7);

    $duel = searchAlone(gamer());

    expect(Duel::find($duel['id'])->source_duel_id)->toBe($near->id);
});

it('préfère une partie dont le joueur n\'a vu aucune question, même de niveau plus éloigné', function () {
    $a = gamer();
    recording(player: $a, offset: 0);            // il a déjà joué les 7 premières questions
    recording(['elo' => 1200], offset: 0);        // même niveau, mais questions déjà vues
    $fresh = recording(['elo' => 1390], offset: 7);
    $this->travel(2)->hours(); // hors de la limite par heure

    $duel = searchAlone($a);

    expect(Duel::find($duel['id'])->source_duel_id)->toBe($fresh->id);
});

it('accepte à défaut une partie aux questions déjà vues, qu\'il n\'a pas encore affrontée', function () {
    $a = gamer();
    recording(player: $a, offset: 0);
    $seen = recording(offset: 0);
    $this->travel(2)->hours();

    $duel = searchAlone($a);

    expect(Duel::find($duel['id'])->source_duel_id)->toBe($seen->id);
});

it('écarte les parties qu\'il ne doit pas affronter, et joue alors seul', function (Closure $setup) {
    $a = $setup();

    $duel = searchAlone($a);

    expect($duel)->toMatchArray(['mode' => 'async', 'state' => 'playing', 'opponent' => null, 'questions_count' => 7])
        ->and(Duel::find($duel['id'])->source_duel_id)->toBeNull();
})->with([
    'sa propre partie' => [function () {
        $a = gamer();
        recording(player: $a);
        test()->travel(2)->hours();

        return $a;
    }],
    'une partie du même appareil' => [function () {
        recording(['device_hash' => 'appareil-1']);

        return gamer(['device_hash' => 'appareil-1']);
    }],
    'la partie d\'un joueur suspendu' => [function () {
        recording(['status' => 'suspended']);

        return gamer();
    }],
    'une partie dont une question a été retirée' => [function () {
        $source = recording();
        $source->questions()->first()->update(['status' => 'retired']);

        return gamer();
    }],
    'une partie non traduite dans sa langue' => [function () {
        $source = recording();
        QuestionTranslation::where('question_id', $source->questions()->first()->id)->where('locale', 'en')->delete();

        return gamer(['locale' => 'en']);
    }],
    'un défi du jour' => [function () {
        recording()->update(['mode' => 'daily']);

        return gamer();
    }],
]);

// --- D7 : aucune partie enregistrée ---

it('fait jouer seul le premier joueur, sans résultat, puis sert sa partie au suivant', function () {
    $a = gamer(['nickname' => 'Premier_01']);
    $solo = searchAlone($a);
    expect($solo)->toMatchArray(['mode' => 'async', 'state' => 'playing', 'opponent' => null]);

    playAll(Duel::find($solo['id']), $a);

    $result = showDuel($a, $solo['id'])->json('data.duel');
    expect($result)->toMatchArray(['state' => 'finished', 'outcome' => null, 'opponent' => null])
        ->and($result['me'])->toMatchArray(['score' => 1001, 'elo' => 1200, 'elo_delta' => null])
        ->and($result['challenge_url'])->toEndWith("/#/defi/{$solo['id']}-a");

    $next = searchAlone(gamer());
    expect($next['opponent']['nickname'])->toBe('Premier_01')
        ->and(Duel::find($next['id'])->source_duel_id)->toBe($solo['id']);
});

// --- D4 : défi par lien ---

it('fait relever un défi : mêmes questions, contre la partie du joueur qui défie', function () {
    $source = recording(['nickname' => 'Sena_Calavi'], points: 120);

    $duel = startDuel(gamer(), ['challenge' => "{$source->id}-a"])->assertCreated()->json('data.duel');

    expect($duel)->toMatchArray(['mode' => 'challenge', 'state' => 'playing', 'questions_count' => 7])
        ->and($duel['opponent']['nickname'])->toBe('Sena_Calavi')
        ->and(questionsOf($duel['id']))->toBe(questionsOf($source->id))
        ->and(Duel::find($duel['id'])->source_duel_id)->toBe($source->id);
});

it('refuse un défi qui ne mène nulle part', function (Closure $challenge, int $status) {
    $c = gamer();

    startDuel($c, ['challenge' => $challenge($c)])->assertStatus($status);

    expect(Duel::where('player_a_id', $c->id)->where('state', 'playing')->count())->toBe(0);
})->with([
    'duel inconnu' => [fn () => '01jd0000000000000000000000-a', 404],
    'duel pas encore terminé' => [fn () => tap(recording())->update(['state' => 'playing'])->id.'-a', 404],
    'côté sans joueur présent' => [fn () => recording()->id.'-b', 404],
    'sa propre partie' => [fn (Player $c) => recording(player: $c)->id.'-a', 422],
    'lien mal formé' => [fn () => 'nimporte-quoi', 422],
    'questions retirées depuis' => [function () {
        $source = recording();
        $source->questions()->first()->update(['status' => 'retired']);

        return "{$source->id}-a";
    }, 409],
]);

it('ne laisse pas relever deux fois le même défi', function () {
    $source = recording();
    $c = gamer();
    $first = startDuel($c, ['challenge' => "{$source->id}-a"])->assertCreated()->json('data.duel.id');
    playAll(Duel::find($first), $c);

    startDuel($c, ['challenge' => "{$source->id}-a"])->assertStatus(409)->assertJsonPath('error.code', 'conflict');
});

it('refuse le défi à qui a déjà joué ce duel, et l\'ouvre aux autres des deux côtés', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA, correct: true);
    playAll($duel, $duel->playerB, correct: false);
    $this->travel(2)->hours();

    startDuel($duel->playerB->refresh(), ['challenge' => "{$duel->id}-a"])->assertStatus(409);

    $versusB = startDuel(gamer(), ['challenge' => "{$duel->id}-b"])->assertCreated()->json('data.duel');
    expect($versusB['opponent']['nickname'])->toBe($duel->playerB->nickname)
        ->and(questionsOf($versusB['id']))->toHaveCount(7); // sans la question décisive, s'il y en avait une
});

// --- D5 : limites ---

it('renvoie le duel en cours plutôt que d\'en lancer un second', function () {
    $a = gamer();
    $id = startDuel($a)->json('data.duel.id');

    startDuel($a)->assertStatus(409)->assertJson(['error' => ['code' => 'conflict', 'details' => ['duel_id' => $id]]]);

    startDuel(gamer()); // un adversaire arrive : le duel est en cours
    startDuel($a)->assertStatus(409)->assertJsonPath('error.details.duel_id', $id);
    expect(Duel::count())->toBe(1);
});

it('annule une recherche restée sans suite et en lance une nouvelle', function () {
    $a = gamer();
    $old = startDuel($a)->json('data.duel.id');

    $this->travel(30)->seconds(); // il a quitté l'écran sans attendre
    $new = startDuel($a)->assertCreated()->json('data.duel');

    expect($new['id'])->not->toBe($old)
        ->and($new['state'])->toBe('searching')
        ->and(Duel::find($old)->state)->toBe('cancelled');
});

it('laisse relancer un duel dès que le précédent est fini', function () {
    $a = gamer();
    $solo = searchAlone($a);
    playAll(Duel::find($solo['id']), $a);

    startDuel($a)->assertCreated();
});

it('limite le nombre de duels par heure, par joueur', function () {
    app(Settings::class)->set('duel.per_hour', 2);
    $a = gamer();
    recording(player: $a, offset: 0);
    recording(player: $a, offset: 7);

    startDuel($a)->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');

    $this->travel(61)->minutes();
    startDuel($a)->assertCreated();
});

it('limite le nombre de duels par heure pour tous les comptes d\'un même appareil', function () {
    app(Settings::class)->set('duel.per_hour', 2);
    $other = gamer(['device_hash' => 'appareil-1']);
    recording(player: $other, offset: 0);
    recording(player: $other, offset: 7);

    startDuel(gamer(['device_hash' => 'appareil-1']))->assertStatus(429);
    startDuel(gamer(['device_hash' => 'appareil-2']))->assertCreated();
    startDuel(gamer())->assertCreated(); // sans identifiant d'appareil : seule la limite par joueur s'applique
});

it('refuse un joueur suspendu', function () {
    startDuel(gamer(['status' => 'suspended']))->assertStatus(403);

    expect(Duel::count())->toBe(0);
});

it('répond 503 quand la banque ne permet pas de lancer le duel, et laisse la recherche intacte', function () {
    Question::query()->update(['status' => 'retired']);
    $a = gamer();
    $id = startDuel($a)->assertCreated()->json('data.duel.id');

    $this->travel(10)->seconds();
    showDuel($a, $id)->assertStatus(503)->assertJsonPath('error.code', 'maintenance');

    expect(Duel::find($id)->only(['state', 'mode']))->toBe(['state' => 'searching', 'mode' => 'live']);
});

// --- D6 : GET /duels/{id} ---

it('donne au vainqueur et au vaincu de quoi afficher l\'écran de résultat', function () {
    $duel = playingDuel(['season_id' => activeSeason()]);
    [$a, $b] = [$duel->playerA, $duel->playerB];
    playAll($duel, $a, correct: true);
    playAll($duel, $b, correct: false);

    $forA = showDuel($a, $duel->id)->assertOk()->json('data.duel');
    $forB = showDuel($b, $duel->id)->assertOk()->json('data.duel');

    expect($forA)->toMatchArray([
        'state' => 'finished', 'outcome' => 'win',
        'challenge_url' => "http://localhost:5173/#/defi/{$duel->id}-a",
        'me' => ['score' => 1001, 'elo' => 1216, 'elo_delta' => 16, 'city' => 'Ouidah', 'city_points' => 100, 'answers' => array_fill(0, 7, true)],
        'opponent' => ['nickname' => $b->nickname, 'city' => 'Ouidah', 'score' => 0],
    ])
        ->and($forA['card'])->toHaveKeys(['code', 'icon', 'name']) // le vainqueur gagne une carte
        ->and($forB)->toMatchArray([
            'state' => 'finished', 'outcome' => 'lose', 'card' => null,
            'challenge_url' => "http://localhost:5173/#/defi/{$duel->id}-b",
            'me' => ['score' => 0, 'elo' => 1184, 'elo_delta' => -16, 'city' => 'Ouidah', 'city_points' => 0, 'answers' => array_fill(0, 7, false)],
            'opponent' => ['nickname' => $a->nickname, 'city' => 'Ouidah', 'score' => 1001],
        ]);
});

it('crédite les deux villes toujours dans le même ordre, pour que deux duels croisés ne se bloquent pas', function (string $cityA, string $cityB) {
    $season = activeSeason();
    $duel = playingDuel([
        'season_id' => $season,
        'player_a_id' => Player::factory()->create(['city' => $cityA])->id,
        'player_b_id' => Player::factory()->create(['city' => $cityB])->id,
    ]);
    playAll($duel, $duel->playerA, correct: true);

    $credited = [];
    DB::listen(function ($query) use (&$credited) {
        if (str_starts_with($query->sql, 'insert into "city_scores"')) {
            $credited[] = array_values(array_intersect($query->bindings, ['Ouidah', 'Paris']))[0];
        }
    });
    playAll($duel, $duel->playerB, correct: true, ms: 4000); // plus lent : à score égal, une question décisive s'ajouterait

    expect($credited)->toBe(['Ouidah', 'Paris'])
        ->and($duel->refresh()->only(['state', 'city_a', 'city_b', 'city_points_a']))
        ->toBe(['state' => 'finished', 'city_a' => $cityA, 'city_b' => $cityB, 'city_points_a' => 100]) // chaque côté garde sa ville
        ->and($duel->city_points_b)->toBeGreaterThan(0)->toBeLessThan(100);
})->with([['Ouidah', 'Paris'], ['Paris', 'Ouidah']]);

it('annonce une égalité aux deux joueurs', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);
    playAll($duel, $duel->playerB);
    play($duel, $duel->playerA, correct: false); // question décisive : deux erreurs
    play($duel, $duel->playerB, correct: false);

    expect(showDuel($duel->playerA, $duel->id)->json('data.duel.outcome'))->toBe('draw')
        ->and(showDuel($duel->playerB, $duel->id)->json('data.duel.outcome'))->toBe('draw');
});

it('laisse le premier arrivé en attente de son adversaire', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);

    $waiting = showDuel($duel->playerA, $duel->id)->json('data.duel');

    expect($waiting)->toMatchArray(['state' => 'playing', 'outcome' => null, 'challenge_url' => null])
        ->and($waiting['me']['score'])->toBe(1001)
        ->and($waiting['opponent']['score'])->toBe(0);
});

it('constate à la lecture l\'abandon de l\'adversaire', function () {
    $duel = playingDuel();
    playAll($duel, $duel->playerA);
    ask($duel, $duel->playerB);

    $this->travel(3)->minutes();

    expect(showDuel($duel->playerA, $duel->id)->json('data.duel'))->toMatchArray(['state' => 'finished', 'outcome' => 'win']);
});

it('ne montre un duel qu\'aux joueurs qui le jouent', function () {
    $source = recording();
    $a = gamer();
    $duel = searchAlone($a);

    showDuel(gamer(), $duel['id'])->assertStatus(403);
    showDuel($source->playerA, $duel['id'])->assertStatus(403); // l'auteur de la partie enregistrée n'y est pas
    showDuel($a, '01jd0000000000000000000000')->assertStatus(404);
});

it('ne contient jamais de bonne réponse, pendant ni après le duel', function () {
    $duel = playingDuel();
    play($duel, $duel->playerA);
    $during = showDuel($duel->playerA, $duel->id)->getContent();
    playAll($duel, $duel->playerA, count: 6);
    playAll($duel, $duel->playerB, correct: false);
    $after = showDuel($duel->playerA, $duel->id)->getContent();

    expect($during.$after)->not->toContain('correct_index')->not->toContain('explanation');
});
