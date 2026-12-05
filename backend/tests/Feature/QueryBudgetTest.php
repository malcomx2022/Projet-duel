<?php

use App\Models\Duel;
use App\Models\Player;
use App\Models\Question;
use App\Services\DuelEngine;
use App\Services\Endpoints;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Lot 4, groupe H : « lire une question » et « envoyer une réponse » font 80 % du trafic (test de charge).
// Ces tests comptent leurs requêtes SQL, jeton du joueur compris, et échouent si le compte remonte.

beforeEach(function () {
    $this->seed();
    QuestionFactory::playableBank();

    $this->a = Player::factory()->create();
    $this->b = Player::factory()->create();
    $this->duel = Duel::factory()->create(['mode' => 'live', 'state' => 'playing', 'player_a_id' => $this->a->id, 'player_b_id' => $this->b->id]);
    foreach (Question::orderBy('id')->take(7)->get() as $index => $question) {
        $this->duel->questions()->attach($question->id, ['position' => $index + 1]);
    }
    $this->token = $this->a->createToken('game')->plainTextToken;

    // Les réglages des points d'accès (lot 7) vivent en cache jusqu'à leur prochain changement :
    // leur premier chargement n'est pas le coût d'un appel du jeu.
    app(Endpoints::class)->for('GET', '/api/v1/cards');
});

/** @return array{0: TestResponse, 1: list<string>} La réponse et les requêtes SQL qu'elle a coûtées */
function qbCall(string $method, string $uri, string $token, array $data = []): array
{
    // Comme une vraie requête : rien de ce que le test a chargé ne doit servir de cache.
    app('auth')->forgetGuards();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $response = test()->withHeader('Authorization', "Bearer {$token}")->json($method, $uri, $data);
    DB::getEventDispatcher()->forget(QueryExecuted::class);

    return [$response, $queries];
}

function qbRightAnswer(Duel $duel, array $question): int
{
    return array_search(
        Question::find($question['question_id'])->correct_index,
        app(DuelEngine::class)->answerOrder($duel, $question['position']),
        true,
    );
}

it('lit une question en peu de requêtes', function () {
    [$response, $queries] = qbCall('GET', "/api/v1/duels/{$this->duel->id}/question", $this->token);

    $response->assertOk()->assertJsonPath('data.position', 1);
    expect(count($queries))->toBeLessThanOrEqual(11, implode("\n", $queries));
});

it('relit la même question sans rien écrire', function () {
    qbCall('GET', "/api/v1/duels/{$this->duel->id}/question", $this->token);
    [$response, $queries] = qbCall('GET', "/api/v1/duels/{$this->duel->id}/question", $this->token);

    $response->assertOk()->assertJsonPath('data.position', 1);
    $writes = array_filter($queries, fn (string $sql) => preg_match('/^(insert|update|delete)/i', $sql));
    expect($writes)->toBeEmpty(implode("\n", $writes));
});

it('ne réécrit la date d\'usage du jeton qu\'au plus toutes les cinq minutes', function () {
    $uri = "/api/v1/duels/{$this->duel->id}/question";
    $tokenWrites = fn (array $queries) => count(array_filter($queries, fn (string $sql) => str_starts_with($sql, 'update "personal_access_tokens"')));

    [, $first] = qbCall('GET', $uri, $this->token);
    $this->travel(30)->seconds();
    [, $soon] = qbCall('GET', $uri, $this->token);
    $this->travel(6)->minutes();
    [, $later] = qbCall('GET', $uri, $this->token);

    expect([$tokenWrites($first), $tokenWrites($soon), $tokenWrites($later)])->toBe([1, 0, 1]);
});

it('enregistre une réponse en peu de requêtes', function () {
    [$asked] = qbCall('GET', "/api/v1/duels/{$this->duel->id}/question", $this->token);
    $question = $asked->json('data');

    [$response, $queries] = qbCall('POST', "/api/v1/duels/{$this->duel->id}/answers", $this->token, [
        'position' => 1, 'answer_index' => qbRightAnswer($this->duel, $question),
    ]);

    $response->assertOk()->assertJsonPath('data.is_correct', true);
    // 13 : le compteur de la question passe dans sa propre transaction, sans attendre le disque (DuelEngine::countPlay).
    expect(count($queries))->toBeLessThanOrEqual(13, implode("\n", $queries));
});
