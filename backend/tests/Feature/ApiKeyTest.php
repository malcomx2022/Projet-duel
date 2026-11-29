<?php

use App\Models\AdminUser;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\AuditLog;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\ApiKeys;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

// Lot 7, groupe B : clés d'API, intergiciel « partner », portées, quota, journal des appels, purge.
// Les routes des partenaires arrivent au groupe C : ici, une route d'essai porte l'intergiciel.

const PARTNER_PROBE = '/api/v1/partner/probe';

beforeEach(fn () => Route::middleware(['api', 'partner:trails:read'])->get(PARTNER_PROBE, fn () => ['ok' => true]));

/** @return array{0: ApiKey, 1: string} */
function partnerKey(array $attributes = []): array
{
    return app(ApiKeys::class)->create($attributes + ['name' => 'Office du tourisme', 'scopes' => ['trails:read']]);
}

function partnerProbe(?string $plain): TestResponse
{
    return test()->getJson(PARTNER_PROBE, $plain ? ['Authorization' => "Bearer {$plain}"] : []);
}

it('crée une clé db_live_ rendue une seule fois, jamais stockée en clair', function () {
    $this->actingAs($admin = AdminUser::factory()->create(), 'admin');
    [$key, $plain] = partnerKey();

    expect($plain)->toMatch('/^db_live_[a-z0-9]{4}[A-Za-z0-9]{40}$/')
        ->and($key->prefix)->toBe(substr($plain, 0, 12))
        ->and($key->key_hash)->toBe(hash('sha256', $plain))
        ->and($key->created_by)->toBe($admin->id)
        ->and(json_encode(DB::table('api_keys')->get()))->not->toContain($plain)
        ->and(AuditLog::all()->toJson())->not->toContain($plain)->not->toContain($key->key_hash);
});

it('ne garde que les portées connues', function () {
    [$key] = partnerKey(['scopes' => ['trails:read', 'players:write']]);

    expect($key->refresh()->scopes)->toBe(['trails:read']);
});

it('répond 401 sans clé, avec une clé inconnue ou une clé au bon préfixe mais fausse', function () {
    [$key, $plain] = partnerKey();

    foreach ([null, 'n-importe-quoi', 'db_live_zzzz'.str_repeat('a', 40), $key->prefix.str_repeat('a', 40), substr($plain, 0, -1)] as $wrong) {
        partnerProbe($wrong)->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
    }

    expect(ApiRequestLog::count())->toBe(0);
});

it('laisse passer une clé active et note l\'appel', function () {
    [$key, $plain] = partnerKey();

    test()->getJson(PARTNER_PROBE.'?theme=history', ['Authorization' => "Bearer {$plain}"])->assertOk()->assertJson(['ok' => true]);

    $log = ApiRequestLog::sole();
    expect($log->api_key_id)->toBe($key->id)
        ->and($log->method)->toBe('GET')
        ->and($log->path)->toBe(PARTNER_PROBE)
        ->and($log->status_code)->toBe(200)
        ->and($log->ip)->toBe('127.0.0.1')
        ->and($log->duration_ms)->toBeGreaterThanOrEqual(0)
        ->and($key->refresh()->last_used_at)->not->toBeNull();
});

it('refuse une clé révoquée', function () {
    [$key, $plain] = partnerKey();
    app(ApiKeys::class)->revoke($key);

    partnerProbe($plain)->assertStatus(401);
    expect($key->refresh()->isRevoked())->toBeTrue()
        ->and(AuditLog::where('action', 'api_key.updated')->count())->toBe(1);
});

it('régénère une clé : l\'ancienne ne marche plus, la nouvelle oui, sur la même ligne', function () {
    [$key, $old] = partnerKey();
    $new = app(ApiKeys::class)->regenerate($key);

    partnerProbe($old)->assertStatus(401);
    partnerProbe($new)->assertOk();

    expect(ApiKey::count())->toBe(1)
        ->and($new)->not->toBe($old)
        ->and($key->refresh()->scopes)->toBe(['trails:read'])
        ->and(AuditLog::all()->toJson())->not->toContain($new)->not->toContain($key->key_hash);
});

it('ne rouvre pas une clé révoquée en la régénérant', function () {
    [$key] = partnerKey();
    app(ApiKeys::class)->revoke($key);

    partnerProbe(app(ApiKeys::class)->regenerate($key))->assertStatus(401);
});

it('répond 403 quand la portée manque, et le note', function () {
    [, $plain] = partnerKey(['scopes' => ['leaderboards:read']]);

    partnerProbe($plain)->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    expect(ApiRequestLog::sole()->status_code)->toBe(403);
});

it('répond 429 avec Retry-After au-delà du quota de la clé, sans rien écrire de plus', function () {
    [, $plain] = partnerKey(['quota_per_minute' => 2]);
    [, $other] = partnerKey();

    partnerProbe($plain)->assertOk();
    partnerProbe($plain)->assertOk();
    partnerProbe($plain)->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');
    partnerProbe($other)->assertOk(); // le quota est celui de chaque clé

    expect(ApiRequestLog::count())->toBe(3);

    $this->travel(61)->seconds();
    partnerProbe($plain)->assertOk();
});

it('n\'écrit le dernier usage qu\'une fois par minute, hors du journal', function () {
    [$key, $plain] = partnerKey();
    $recent = now()->subSeconds(30)->startOfSecond();
    DB::table('api_keys')->where('id', $key->id)->update(['last_used_at' => $recent]);

    partnerProbe($plain)->assertOk();
    expect($key->refresh()->last_used_at->equalTo($recent))->toBeTrue();

    $this->travel(2)->minutes();
    partnerProbe($plain)->assertOk();
    expect($key->refresh()->last_used_at->gt($recent))->toBeTrue()
        ->and(AuditLog::where('action', 'api_key.updated')->count())->toBe(0);
});

it('purge après 90 jours le journal des appels et les envois des webhooks', function () {
    $webhook = Webhook::factory()->create();
    foreach ([91, 89] as $days) {
        ApiRequestLog::forceCreate(['method' => 'GET', 'path' => PARTNER_PROBE, 'status_code' => 200, 'duration_ms' => 1, 'created_at' => now()->subDays($days)]);
        WebhookDelivery::forceCreate(['webhook_id' => $webhook->id, 'event' => 'duel.completed', 'payload' => [], 'created_at' => now()->subDays($days)]);
    }

    $this->artisan('model:prune')->assertSuccessful();

    expect(ApiRequestLog::count())->toBe(1)
        ->and(WebhookDelivery::count())->toBe(1)
        ->and(ApiRequestLog::sole()->created_at->gt(now()->subDays(90)))->toBeTrue();
});

it('planifie la purge chaque nuit', function () {
    $commands = collect(app(Schedule::class)->events())->pluck('command')->implode(' ');

    expect($commands)->toContain('model:prune');
});
