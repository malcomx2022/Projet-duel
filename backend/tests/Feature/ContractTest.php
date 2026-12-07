<?php

use App\Jobs\SendVerificationCode;
use App\Models\Duel;
use App\Payments\FakeGateway;
use App\Services\Settings;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Yaml\Yaml;

// Lot 2, tâche I3 : la forme des vraies réponses du serveur, comparée à backend/openapi.yaml.
// Le test échoue dans les deux sens : un champ documenté qui manque, ou un champ renvoyé sans être documenté.
// Les aides gamer(), startDuel(), showDuel(), playingDuel(), ask(), play(), playAll(), recording() et
// reportQuestion() sont dans les autres tests du jeu.

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    QuestionFactory::playableBank();
});

function contract(): array
{
    static $spec;

    return $spec ??= Yaml::parseFile(base_path('openapi.yaml'));
}

/** Suit un renvoi « #/a/b » du fichier, y compris un chemin d'API échappé (~1 pour /). */
function contractNode(string $pointer): array
{
    $node = contract();
    foreach (explode('/', substr($pointer, 2)) as $key) {
        $node = $node[str_replace(['~1', '~0'], ['/', '~'], $key)];
    }

    return $node;
}

/**
 * ponytail: contrôle minimal écrit à la main (types, champs obligatoires, valeurs permises, champs non documentés).
 * Passer à un vrai validateur JSON Schema si le contrat se met à user de formats, de bornes ou de allOf.
 *
 * @return list<string> Les écarts trouvés
 */
function contractGaps(array $schema, mixed $value, string $path = 'data'): array
{
    if (isset($schema['$ref'])) {
        $schema = contractNode($schema['$ref']);
    }
    if (isset($schema['oneOf'])) {
        foreach ($schema['oneOf'] as $option) {
            if (contractGaps($option, $value, $path) === []) {
                return [];
            }
        }

        return ["{$path} : ne correspond à aucune variante"];
    }

    $types = (array) ($schema['type'] ?? []);
    if ($value === null) {
        return $types === [] || in_array('null', $types, true) ? [] : ["{$path} : nul non prévu"];
    }

    $actual = match (true) {
        is_bool($value) => 'boolean',
        is_int($value) => 'integer',
        is_float($value) => 'number',
        is_string($value) => 'string',
        $value === [] => null, // un tableau vide vaut aussi bien une liste qu'un objet
        array_is_list($value) => 'array',
        default => 'object',
    };
    $gaps = [];
    if ($types !== [] && $actual !== null && ! in_array($actual, $types, true) && ! ($actual === 'integer' && in_array('number', $types, true))) {
        return ["{$path} : {$actual} au lieu de ".implode('|', $types)];
    }
    if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
        $gaps[] = "{$path} : valeur « {$value} » hors de la liste";
    }

    if ($actual === 'array') {
        foreach ($value as $index => $item) {
            array_push($gaps, ...contractGaps($schema['items'] ?? [], $item, "{$path}[{$index}]"));
        }
    }
    if ($actual === 'object') {
        foreach ($schema['required'] ?? [] as $key) {
            if (! array_key_exists($key, $value)) {
                $gaps[] = "{$path}.{$key} : champ obligatoire absent";
            }
        }
        foreach ($value as $key => $item) {
            if (isset($schema['properties'][$key])) {
                array_push($gaps, ...contractGaps($schema['properties'][$key], $item, "{$path}.{$key}"));
            } elseif (isset($schema['properties'])) {
                $gaps[] = "{$path}.{$key} : champ renvoyé mais non documenté";
            }
        }
    }

    return $gaps;
}

/** Vérifie une réponse contre le schéma de son opération et de son statut. */
function expectContract(TestResponse $response, string $method, string $path): void
{
    $status = (string) $response->status();
    $answer = contract()['paths'][$path][$method]['responses'][$status] ?? null;
    expect($answer)->not->toBeNull("{$method} {$path} : le statut {$status} n'est pas documenté");

    if (isset($answer['$ref'])) {
        $answer = contractNode($answer['$ref']);
    }
    $schema = $answer['content']['application/json']['schema'] ?? null;
    expect($schema)->not->toBeNull("{$method} {$path} {$status} : aucun schéma de réponse");

    expect(contractGaps($schema, $response->json(), 'réponse'))->toBe([], "{$method} {$path} {$status}");
}

it('respecte le contrat pour le joueur et son profil', function () {
    expectContract($this->getJson('/api/v1/health'), 'get', '/health');
    expectContract($this->postJson('/api/v1/players', ['nickname' => 'Koffi_229', 'city' => 'Ouidah']), 'post', '/players');
    expectContract($this->postJson('/api/v1/players', ['nickname' => 'ab', 'city' => 'Ouidah']), 'post', '/players'); // 422

    $player = gamer();
    expectContract($this->actingAs($player, 'sanctum')->getJson('/api/v1/me'), 'get', '/me');
    expectContract($this->patchJson('/api/v1/me', ['city' => 'Paris']), 'patch', '/me');
    expectContract($this->patchJson('/api/v1/me', ['city' => 'Atlantide']), 'patch', '/me'); // 422
    expectContract($this->getJson('/api/v1/cards'), 'get', '/cards');
    expectContract($this->getJson('/api/v1/daily-challenge'), 'get', '/daily-challenge');
    expectContract($this->getJson('/api/v1/leaderboards/cities'), 'get', '/leaderboards/cities');
    expectContract($this->getJson('/api/v1/leaderboards/players'), 'get', '/leaderboards/players');

    // Vérification du téléphone (lot 4) : le code ne se lit que dans la tâche mise en file.
    Queue::fake();
    expectContract($this->postJson('/api/v1/players/verify-phone', ['phone' => 'bonjour']), 'post', '/players/verify-phone'); // 422
    expectContract($this->postJson('/api/v1/players/verify-phone', ['phone' => '+229 01 97 00 00 00']), 'post', '/players/verify-phone');
    expectContract($this->postJson('/api/v1/players/verify-phone/confirm', ['code' => 'abc']), 'post', '/players/verify-phone/confirm'); // 422
    $code = Queue::pushed(SendVerificationCode::class)->last()->code;
    expectContract($this->postJson('/api/v1/players/verify-phone/confirm', ['code' => $code]), 'post', '/players/verify-phone/confirm');
    expectContract($this->postJson('/api/v1/players/verify-phone', ['phone' => '+229 01 97 00 00 00']), 'post', '/players/verify-phone'); // 409

    $this->app['auth']->forgetGuards();
    expectContract($this->getJson('/api/v1/me'), 'get', '/me'); // 401
});

it('respecte le contrat tout au long d\'un duel', function () {
    $a = gamer();
    $b = gamer();
    $searching = startDuel($a);
    expectContract($searching, 'post', '/duels');
    expectContract(startDuel($a), 'post', '/duels'); // 409, avec l'identifiant du duel en cours
    expectContract(startDuel($b), 'post', '/duels'); // rejoint : le duel commence

    $duel = Duel::findOrFail($searching->json('data.duel.id'));
    expectContract(showDuel($a, $duel->id), 'get', '/duels/{duel}');
    expectContract(ask($duel, $a), 'get', '/duels/{duel}/question');
    $this->travel(1)->seconds();
    expectContract(reply($duel, $a, 1, 0), 'post', '/duels/{duel}/answers');
    expectContract(reply($duel, $a, 1, 0), 'post', '/duels/{duel}/answers'); // 409 : déjà répondu
    expectContract(reply($duel, $a, 1, 9), 'post', '/duels/{duel}/answers'); // 422
    expectContract(showDuel(gamer(), $duel->id), 'get', '/duels/{duel}');   // 403

    playAll($duel, $a, count: 6);
    expectContract(ask($duel, $a), 'get', '/duels/{duel}/question'); // 409 : plus de question
    playAll($duel, $b, correct: false);
    expectContract(showDuel($a, $duel->id), 'get', '/duels/{duel}'); // terminé, avec la carte gagnée
    expectContract(showDuel($b, $duel->id), 'get', '/duels/{duel}');

    $question = $duel->questions()->first()->id;
    expectContract(reportQuestion($a, $question), 'post', '/question-reports');
    expectContract(reportQuestion($a, $question), 'post', '/question-reports'); // 409
    expectContract(reportQuestion(gamer(), $question), 'post', '/question-reports'); // 403
});

it('respecte le contrat pour le défi du jour et le défi par lien', function () {
    $player = gamer();
    $daily = startDuel($player, ['mode' => 'daily']);
    expectContract($daily, 'post', '/duels');
    expectContract($this->getJson('/api/v1/daily-challenge'), 'get', '/daily-challenge'); // commencé
    playAll(Duel::findOrFail($daily->json('data.duel.id')), $player, count: 5);
    expectContract($this->getJson('/api/v1/daily-challenge'), 'get', '/daily-challenge'); // fini, avec rang et classement

    $source = recording();
    expectContract(startDuel(gamer(), ['challenge' => "{$source->id}-a"]), 'post', '/duels');
    expectContract(startDuel(gamer(), ['challenge' => '01jd0000000000000000000000-a']), 'post', '/duels'); // 404
});

it('respecte le contrat pour les paiements', function () {
    app(Settings::class)->set('features', ['trails' => false, 'purchases' => true, 'tournaments' => false, 'whatsapp_bot' => false]);
    FakeGateway::reset();
    $player = gamer();
    $pay = fn (array $body = ['product' => 'test_item'], array $headers = ['Idempotency-Key' => 'cle-1']) => $this->actingAs($player, 'sanctum')
        ->postJson('/api/v1/payments', $body, $headers);

    $created = $pay();
    expectContract($created, 'post', '/payments'); // 201
    expectContract($pay(), 'post', '/payments'); // 200
    expectContract($pay(headers: []), 'post', '/payments'); // 422
    expectContract($this->getJson('/api/v1/payments/'.$created->json('data.id')), 'get', '/payments/{payment}');
    expectContract($this->getJson('/api/v1/payments/01ARZ3NDEKTSV4RRFFQ69G5FAV'), 'get', '/payments/{payment}'); // 404

    $hook = function (?string $signature) {
        [$payload, $valid] = FakeGateway::webhook('FAKE-INCONNUE');

        return $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_FAKE_SIGNATURE' => $signature ?? $valid,
        ], $payload);
    };
    expectContract($hook(null), 'post', '/webhooks/payments/{provider}'); // 200
    expectContract($hook('0000'), 'post', '/webhooks/payments/{provider}'); // 400

    FakeGateway::$down = true;
    expectContract($pay(headers: ['Idempotency-Key' => 'cle-2']), 'post', '/payments'); // 502
});

it('respecte le contrat pour le règlement et les données personnelles', function () {
    expectContract($this->getJson('/api/v1/legal/rules'), 'get', '/legal/{document}');
    expectContract($this->getJson('/api/v1/legal/privacy', ['Accept-Language' => 'en']), 'get', '/legal/{document}');
    app(Settings::class)->set('legal.rules', ['fr' => '', 'en' => '']);
    expectContract($this->getJson('/api/v1/legal/rules'), 'get', '/legal/{document}');
});

it('signale un écart dans les deux sens', function () {
    $schema = ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer'], 'mode' => ['enum' => ['live']]]];

    expect(contractGaps($schema, ['id' => 1, 'mode' => 'live']))->toBe([])
        ->and(contractGaps($schema, ['mode' => 'live']))->toBe(['data.id : champ obligatoire absent'])
        ->and(contractGaps($schema, ['id' => 1, 'extra' => true]))->toBe(['data.extra : champ renvoyé mais non documenté'])
        ->and(contractGaps($schema, ['id' => 'un']))->toBe(['data.id : string au lieu de integer'])
        ->and(contractGaps($schema, ['id' => 1, 'mode' => 'async']))->toBe(['data.mode : valeur « async » hors de la liste']);
});
