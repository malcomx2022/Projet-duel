<?php

use App\Models\ApiEndpointSetting;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Question;
use App\Models\Trail;
use App\Models\Webhook;
use App\Rules\PublicHttpsUrl;
use Illuminate\Support\Facades\DB;

// Lot 7, groupe C : les quatre points d'accès des partenaires.
// Les aides partnerKey(), expectContract(), trailsOn() et soldTrail() sont dans les autres tests.

beforeEach(fn () => $this->seed());

/** En-têtes d'un partenaire dont la clé porte ces portées. */
function asPartner(string ...$scopes): array
{
    return ['Authorization' => 'Bearer '.partnerKey(['scopes' => $scopes])[1]];
}

function partnerQuestionsOn(): void
{
    ApiEndpointSetting::create(['method' => 'GET', 'path' => '/api/v1/partner/questions', 'auth' => 'api_key', 'enabled' => true]);
}

const PARTNER_WEBHOOK = ['url' => 'https://8.8.8.8/duelbenin/evenements', 'events' => ['trail.completed']];

// --- Classement des villes ---

it('rend le classement des villes à un partenaire, sans le champ « mine »', function () {
    $headers = asPartner('leaderboards:read');

    $response = $this->getJson('/api/v1/partner/leaderboards/cities', $headers)->assertOk();
    expectContract($response, 'get', '/partner/leaderboards/cities');

    expect($response->json('data.0'))->toHaveKeys(['rank', 'city', 'country', 'points'])->not->toHaveKey('mine')
        ->and(collect($response->json('data'))->pluck('city'))->toContain('Ouidah')->not->toContain('Paris')
        ->and(collect($this->getJson('/api/v1/partner/leaderboards/cities?kind=diaspora', $headers)->json('data'))->pluck('city'))->toContain('Paris');

    expectContract($this->getJson('/api/v1/partner/leaderboards/cities?kind=mars', $headers)->assertStatus(422), 'get', '/partner/leaderboards/cities');
});

it('exige une clé et la bonne portée sur chaque route', function () {
    partnerQuestionsOn();

    foreach (['/leaderboards/cities', '/trails', '/questions?theme=history'] as $path) {
        expectContract($this->getJson("/api/v1/partner{$path}")->assertStatus(401), 'get', '/partner'.strtok($path, '?'));
        expectContract($this->getJson("/api/v1/partner{$path}", asPartner('webhooks:manage'))->assertStatus(403), 'get', '/partner'.strtok($path, '?'));
    }

    expectContract($this->postJson('/api/v1/partner/webhooks', PARTNER_WEBHOOK)->assertStatus(401), 'post', '/partner/webhooks');
    expectContract($this->postJson('/api/v1/partner/webhooks', PARTNER_WEBHOOK, asPartner('trails:read'))->assertStatus(403), 'post', '/partner/webhooks');
});

it('ne mélange pas clé de partenaire et jeton de joueur', function () {
    $this->getJson('/api/v1/me', asPartner(...ApiKey::SCOPES))->assertStatus(401);

    $this->actingAs(Player::factory()->create(), 'sanctum')->getJson('/api/v1/partner/leaderboards/cities')->assertStatus(401);
});

// --- Parcours ---

it('rend les parcours publiés, sans étapes, ni code, ni créateur', function () {
    trailsOn();
    $trail = soldTrail(['price_eur' => 5]);
    Trail::factory()->create(); // brouillon

    $response = $this->getJson('/api/v1/partner/trails', asPartner('trails:read'))->assertOk()->assertJsonCount(1, 'data');
    expectContract($response, 'get', '/partner/trails');

    expect(array_keys($response->json('data.0')))->toBe(['id', 'name', 'type', 'summary', 'steps_count', 'price', 'price_eur'])
        ->and($response->json('data.0'))->toMatchArray([
            'id' => $trail->id, 'steps_count' => 2,
            'price' => ['amount' => $trail->price_xof, 'currency' => 'XOF'],
            'price_eur' => ['amount' => 5, 'currency' => 'EUR'],
        ])
        ->and($response->getContent())->not->toContain('CODE-2')->not->toContain('creator');
});

it('ferme les parcours des partenaires quand les parcours sont coupés', function () {
    trailsOn(false);
    soldTrail();

    $response = $this->getJson('/api/v1/partner/trails', asPartner('trails:read'))->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled');
    expectContract($response, 'get', '/partner/trails');
});

// --- Questions ---

it('garde les questions fermées par défaut, même avec la portée', function () {
    Question::factory()->published()->translated('fr')->create(['theme' => 'history']);

    $response = $this->getJson('/api/v1/partner/questions?theme=history', asPartner('questions:read'))
        ->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled');
    expectContract($response, 'get', '/partner/questions');

    expect($response->getContent())->not->toContain('correct_index');

    // Fermé avant même la lecture de la clé : rien à apprendre sans y être invité.
    $this->getJson('/api/v1/partner/questions?theme=history')->assertStatus(503);
});

it('rend, une fois ouvert, les questions publiées du thème demandé', function () {
    partnerQuestionsOn();
    $headers = asPartner('questions:read');
    $question = Question::factory()->published()->translated('fr')->create(['theme' => 'history', 'correct_index' => 2]);
    Question::factory()->translated('fr')->create(['theme' => 'history']); // brouillon
    Question::factory()->published()->translated('fr')->create(['theme' => 'geography']);

    $response = $this->getJson('/api/v1/partner/questions?theme=history', $headers)->assertOk()->assertJsonCount(1, 'data');
    expectContract($response, 'get', '/partner/questions');

    expect($response->json('data.0'))->toMatchArray([
        'id' => $question->id, 'theme' => 'history', 'correct_index' => 2,
        'prompt' => $question->fr->prompt, 'answers' => $question->fr->answers, 'source' => 'Source de test',
    ])->and($response->json('meta.next_cursor'))->toBeNull();

    foreach (['', '?theme=sorcellerie', '?theme=history&cursor=abc'] as $query) {
        expectContract($this->getJson("/api/v1/partner/questions{$query}", $headers)->assertStatus(422), 'get', '/partner/questions');
    }
});

it('pagine les questions par curseur, cinquante par page', function () {
    partnerQuestionsOn();
    $headers = asPartner('questions:read');
    Question::factory()->published()->translated('fr')->count(51)->create(['theme' => 'languages']);

    $first = $this->getJson('/api/v1/partner/questions?theme=languages', $headers)->assertOk()->assertJsonCount(50, 'data');
    $cursor = $first->json('meta.next_cursor');
    $second = $this->getJson("/api/v1/partner/questions?theme=languages&cursor={$cursor}", $headers)->assertOk()->assertJsonCount(1, 'data');

    expect($cursor)->toBeString()
        ->and($second->json('meta.next_cursor'))->toBeNull()
        ->and($first->json('data.*.id'))->not->toContain($second->json('data.0.id'));
});

// --- Webhooks ---

it('déclare un webhook désactivé et ne rend son secret qu\'une fois', function () {
    [$key, $plain] = partnerKey(['scopes' => ['webhooks:manage']]);

    $response = $this->postJson('/api/v1/partner/webhooks', PARTNER_WEBHOOK, ['Authorization' => "Bearer {$plain}"])->assertStatus(201);
    expectContract($response, 'post', '/partner/webhooks');

    $webhook = Webhook::sole();
    $secret = $response->json('data.secret');

    expect($response->json('data'))->toMatchArray(['id' => $webhook->id, 'enabled' => false] + PARTNER_WEBHOOK)
        ->and($secret)->toMatch('/^whsec_[A-Za-z0-9]{40}$/')
        ->and($webhook->secret)->toBe($secret)
        ->and($webhook->enabled)->toBeFalse()
        ->and($webhook->api_key_id)->toBe($key->id)
        ->and(json_encode(DB::table('webhooks')->get()))->not->toContain($secret)
        ->and(AuditLog::all()->toJson())->not->toContain($secret)
        ->and(AuditLog::where('action', 'webhook.created')->count())->toBe(1);
});

it('refuse une adresse interne, un événement inconnu ou une liste vide', function (array $body) {
    $response = $this->postJson('/api/v1/partner/webhooks', $body + PARTNER_WEBHOOK, asPartner('webhooks:manage'))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    expectContract($response, 'post', '/partner/webhooks');

    expect(Webhook::count())->toBe(0);
})->with([
    'http' => [['url' => 'http://8.8.8.8/evenements']],
    'boucle locale' => [['url' => 'https://127.0.0.1/evenements']],
    'réseau privé' => [['url' => 'https://10.0.0.5/evenements']],
    'métadonnées du nuage' => [['url' => 'https://169.254.169.254/latest/meta-data']],
    'nom local' => [['url' => 'https://localhost/evenements']],
    'événement inconnu' => [['events' => ['player.created']]],
    'aucun événement' => [['events' => []]],
    'événement en double' => [['events' => ['trail.completed', 'trail.completed']]],
]);

it('s\'arrête à dix webhooks par clé', function () {
    [$key, $plain] = partnerKey(['scopes' => ['webhooks:manage']]);
    Webhook::factory()->count(10)->create(['api_key_id' => $key->id]);

    $response = $this->postJson('/api/v1/partner/webhooks', PARTNER_WEBHOOK, ['Authorization' => "Bearer {$plain}"])->assertStatus(409);
    expectContract($response, 'post', '/partner/webhooks');

    expect(Webhook::count())->toBe(10);
});

it('ne tient pour publique qu\'une adresse https qui mène hors de tout réseau interne', function () {
    foreach (['https://8.8.8.8/x', 'https://[2001:4860:4860::8888]/x', 'HTTPS://8.8.8.8:8443/x?a=1'] as $url) {
        expect(PublicHttpsUrl::allows($url))->toBeTrue($url);
    }

    foreach ([
        'http://8.8.8.8', 'ftp://8.8.8.8', 'pas une adresse', 'https://', 'https://user:secret@8.8.8.8',
        'https://127.0.0.1', 'https://0.0.0.0', 'https://10.0.0.5', 'https://172.16.0.1', 'https://192.168.1.1',
        'https://169.254.169.254', 'https://100.64.0.1', 'https://[::1]', 'https://[fe80::1]', 'https://[fd00::1]',
        'https://[::ffff:127.0.0.1]', 'https://localhost', 'https://2130706433',
    ] as $url) {
        expect(PublicHttpsUrl::allows($url))->toBeFalse($url);
    }
});
