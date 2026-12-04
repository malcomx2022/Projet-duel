<?php

use App\Models\ApiEndpointSetting;
use App\Models\AuditLog;
use App\Services\Endpoints;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// Lot 7, groupe D : points d'accès réglables (intergiciel « endpoint », commande api:sync-endpoints).
// L'aide gamer() est dans DuelMatchTest.

beforeEach(fn () => $this->seed());

function endpointSetting(string $method, string $path, array $attributes): ApiEndpointSetting
{
    return ApiEndpointSetting::updateOrCreate(['method' => $method, 'path' => $path], $attributes);
}

/** Les couples « MÉTHODE /chemin » des routes de l'API, comme la commande les voit. */
function apiRouteKeys(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn ($route) => collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => "{$m} /{$route->uri()}"))
        ->sort()->values()->all();
}

// --- Synchronisation ---

it('crée une ligne par route de l\'API, avec son mode d\'authentification', function () {
    $this->artisan('api:sync-endpoints')->assertSuccessful();

    $rows = ApiEndpointSetting::all()->keyBy(fn ($s) => "{$s->method} {$s->path}");

    expect($rows->keys()->sort()->values()->all())->toBe(apiRouteKeys())
        ->and($rows['GET /api/v1/health']->auth)->toBe('none')
        ->and($rows['POST /api/v1/players']->auth)->toBe('none')
        ->and($rows['GET /api/v1/me']->auth)->toBe('player')
        ->and($rows['POST /api/v1/trails/{trail}/purchases']->auth)->toBe('player')
        ->and($rows['GET /api/v1/partner/trails']->auth)->toBe('api_key')
        ->and($rows['POST /api/v1/webhooks/payments/{provider}']->auth)->toBe('signature')
        ->and($rows->where('enabled', false)->keys()->all())->toBe(['POST /api/v1/qr/{code}/scan', 'POST /api/v1/coupons/{code}/redeem'])
        ->and($rows->whereNotNull('limit_per_minute')->count())->toBe(0)
        ->and(AuditLog::where('action', 'api_endpoint_setting.created')->count())->toBe($rows->count());
});

it('ne touche pas aux réglages déjà faits et n\'ajoute rien au second passage', function () {
    $this->artisan('api:sync-endpoints');
    endpointSetting('GET', '/api/v1/cards', ['enabled' => false, 'limit_per_minute' => 30, 'description' => 'Collection du joueur']);
    $count = ApiEndpointSetting::count();

    $this->artisan('api:sync-endpoints')->expectsOutputToContain('0 ajouté(s), 0 disparu(s).')->assertSuccessful();

    expect(ApiEndpointSetting::count())->toBe($count)
        ->and(ApiEndpointSetting::where('path', '/api/v1/cards')->sole())
        ->enabled->toBeFalse()->limit_per_minute->toBe(30)->description->toBe('Collection du joueur');
});

it('détecte une route nouvelle et signale une route disparue, sans rien supprimer', function () {
    $this->artisan('api:sync-endpoints');
    Route::middleware(['api', 'endpoint'])->get('/api/v1/essai-nouveau', fn () => ['ok' => true]);
    endpointSetting('GET', '/api/v1/ancienne-route', ['enabled' => false]);

    $this->artisan('api:sync-endpoints')
        ->expectsOutputToContain('Ajouté : GET /api/v1/essai-nouveau')
        ->expectsOutputToContain('Route disparue, réglage gardé : GET /api/v1/ancienne-route')
        ->expectsOutputToContain('1 ajouté(s), 1 disparu(s).')
        ->assertSuccessful();

    expect(ApiEndpointSetting::where('path', '/api/v1/essai-nouveau')->sole()->enabled)->toBeTrue()
        ->and(ApiEndpointSetting::where('path', '/api/v1/ancienne-route')->exists())->toBeTrue();
});

it('supprime avec --prune la ligne d\'une route disparue, et elle seule, en le traçant', function () {
    $this->artisan('api:sync-endpoints');
    endpointSetting('GET', '/api/v1/partner/questions', ['auth' => 'api_key', 'enabled' => false]);
    $count = ApiEndpointSetting::count();

    $this->artisan('api:sync-endpoints --prune')
        ->expectsOutputToContain('Route disparue, réglage supprimé : GET /api/v1/partner/questions')
        ->expectsOutputToContain('0 ajouté(s), 1 disparu(s).')
        ->assertSuccessful();

    expect(ApiEndpointSetting::count())->toBe($count - 1)
        ->and(ApiEndpointSetting::where('path', '/api/v1/partner/questions')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'api_endpoint_setting.deleted')->count())->toBe(1);
});

// --- Désactivation ---

it('coupe un point d\'accès désactivé, et lui seul, puis le rouvre', function () {
    $this->actingAs(gamer(), 'sanctum');
    $setting = endpointSetting('GET', '/api/v1/cards', ['enabled' => false]);

    $this->getJson('/api/v1/cards')->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled');
    $this->getJson('/api/v1/me')->assertOk();
    $this->patchJson('/api/v1/me', ['city' => 'Paris'])->assertOk(); // même chemin, autre méthode : autre point d'accès

    $setting->update(['enabled' => true]); // le cache se vide avec le réglage
    $this->getJson('/api/v1/cards')->assertOk();

    $setting->delete();
    $this->getJson('/api/v1/cards')->assertOk();
});

it('laisse ouverte une route que la synchronisation n\'a pas encore vue', function () {
    expect(ApiEndpointSetting::count())->toBe(0);

    $this->actingAs(gamer(), 'sanctum')->getJson('/api/v1/cards')->assertOk();
});

it('ne coupe jamais GET /health', function () {
    endpointSetting('GET', '/api/v1/health', ['enabled' => false, 'limit_per_minute' => 1]);

    $this->getJson('/api/v1/health')->assertOk();
    $this->getJson('/api/v1/health')->assertOk();
});

it('coupe aussi un point d\'accès à paramètre et l\'autorisation du temps réel', function () {
    $this->actingAs(gamer(), 'sanctum');
    endpointSetting('POST', '/api/v1/webhooks/payments/{provider}', ['enabled' => false]);
    endpointSetting('POST', '/api/v1/broadcasting/auth', ['enabled' => false]);

    $this->postJson('/api/v1/webhooks/payments/fedapay')->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled');
    $this->postJson('/api/v1/broadcasting/auth')->assertStatus(503);
});

// --- Limite ---

it('applique la limite par minute du point d\'accès, par jeton, avec Retry-After', function () {
    endpointSetting('GET', '/api/v1/cards', ['limit_per_minute' => 2]);
    $first = gamer()->createToken('jeu')->plainTextToken;
    $second = gamer()->createToken('jeu')->plainTextToken;
    $cards = fn (string $token) => $this->getJson('/api/v1/cards', ['Authorization' => "Bearer {$token}"]);

    $cards($first)->assertOk();
    $cards($first)->assertOk();
    $cards($first)->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');
    $cards($second)->assertOk(); // la limite est celle de chaque joueur
    $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$first}"])->assertOk(); // et de chaque point d'accès

    $this->travel(61)->seconds();
    $cards($first)->assertOk();
});

it('compte par adresse sur une route publique : un jeton inventé n\'ouvre pas de compteur neuf', function () {
    endpointSetting('POST', '/api/v1/players', ['limit_per_minute' => 1]);
    $create = fn (string $token) => $this->postJson('/api/v1/players', [], ['Authorization' => "Bearer {$token}"]);

    expect($create('jeton-invente-1')->status())->not->toBe(429);
    $create('jeton-invente-2')->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
});

// --- Coût ---

it('ne fait aucune requête de plus par appel du jeu une fois le cache chargé', function () {
    $this->actingAs(gamer(), 'sanctum');
    endpointSetting('GET', '/api/v1/cards', ['limit_per_minute' => 100]);
    $this->getJson('/api/v1/cards')->assertOk(); // charge le cache

    DB::enableQueryLog();
    $this->getJson('/api/v1/cards')->assertOk();
    $this->getJson('/api/v1/me')->assertOk();

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'api_endpoint_settings'))->all())->toBe([])
        ->and(app(Endpoints::class)->for('GET', '/api/v1/cards'))->toBe(['enabled' => true, 'limit' => 100]);
});

it('ne coupe jamais le désabonnement des campagnes', function () {
    endpointSetting('POST', '/api/v1/notifications/unsubscribe', ['enabled' => false, 'limit_per_minute' => 1]);

    $this->postJson('/api/v1/notifications/unsubscribe', ['token' => 'inconnu.faux'])->assertNoContent();
    $this->postJson('/api/v1/notifications/unsubscribe', ['token' => 'inconnu.faux'])->assertNoContent();
});
