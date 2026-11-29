<?php

use App\Models\ApiEndpointSetting;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\AuditLog;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Lot 7, groupe A : les tables et les modèles des API partenaires, sur lesquels les groupes B à F s'appuient.

const API_TABLES = ['api_keys', 'api_endpoint_settings', 'webhooks', 'webhook_deliveries', 'api_request_logs'];

it('crée les tables des API partenaires', function () {
    foreach (API_TABLES as $table) {
        expect(Schema::hasTable($table))->toBeTrue("table {$table} absente");
    }
});

it('défait et refait la migration', function () {
    $migration = require database_path('migrations/2026_11_29_000001_create_partner_api_tables.php');

    $migration->down();
    foreach (API_TABLES as $table) {
        expect(Schema::hasTable($table))->toBeFalse("table {$table} encore là");
    }

    $migration->up();
    expect(Schema::hasTable('api_request_logs'))->toBeTrue();
});

it('crée une clé active, sans portée, à 60 appels par minute', function () {
    $key = ApiKey::factory()->create()->refresh();

    expect($key->scopes)->toBe([])
        ->and($key->quota_per_minute)->toBe(60)
        ->and($key->isRevoked())->toBeFalse()
        ->and($key->allows('trails:read'))->toBeFalse()
        ->and(ApiKey::factory()->create(['scopes' => ['trails:read']])->allows('trails:read'))->toBeTrue();
});

it('connaît les cinq portées et les huit événements du contexte', function () {
    expect(ApiKey::SCOPES)->toBe(['leaderboards:read', 'reports:read', 'questions:read', 'trails:read', 'webhooks:manage'])
        ->and(Webhook::EVENTS)->toHaveCount(8)->toContain('duel.completed', 'payment.refunded', 'question.published');
});

it('refuse deux clés au même préfixe', function () {
    $key = ApiKey::factory()->create();

    expect(fn () => ApiKey::factory()->create(['prefix' => $key->prefix]))->toThrow(QueryException::class);
});

it('ne laisse sortir ni l\'empreinte d\'une clé ni le secret d\'un webhook', function () {
    expect(ApiKey::factory()->create()->toArray())->not->toHaveKey('key_hash')
        ->and(Webhook::factory()->create()->toArray())->not->toHaveKey('secret');
});

it('chiffre le secret d\'un webhook en base, et sait le relire', function () {
    $webhook = Webhook::factory()->create();

    expect(DB::table('webhooks')->value('secret'))->not->toContain('whsec_secret_de_test')
        ->and($webhook->refresh()->secret)->toBe('whsec_secret_de_test');
});

it('écrit au journal les gestes sur une clé et un webhook, secrets masqués, sans le bruit des compteurs', function () {
    $key = ApiKey::factory()->create();
    $key->forceFill(['last_used_at' => now()])->save(); // usage : pas au journal
    $key->forceFill(['revoked_at' => now()])->save();
    $webhook = Webhook::factory()->create();
    $webhook->forceFill(['consecutive_failures' => 3, 'last_delivery_at' => now()])->save(); // envois : pas au journal
    $webhook->update(['enabled' => false]);

    $logs = AuditLog::whereIn('subject_type', ['api_key', 'webhook'])->orderBy('id')->get();

    expect($logs->pluck('action')->all())->toBe(['api_key.created', 'api_key.updated', 'webhook.created', 'webhook.updated'])
        ->and($logs[0]->after['key_hash'])->toBe('***')
        ->and($logs[2]->after['secret'])->toBe('***')
        ->and($logs->toJson())->not->toContain($key->key_hash)->not->toContain('whsec_secret_de_test');
});

it('refuse deux réglages pour le même point d\'accès, et les trace', function () {
    ApiEndpointSetting::create(['method' => 'GET', 'path' => '/api/v1/trails', 'auth' => 'player']);

    expect(ApiEndpointSetting::sole()->refresh())->enabled->toBeTrue()->limit_per_minute->toBeNull()
        ->and(AuditLog::where('subject_type', 'api_endpoint_setting')->pluck('action')->all())->toBe(['api_endpoint_setting.created'])
        // En dernier : après une erreur de base, PostgreSQL refuse toute lecture dans la transaction du test.
        ->and(fn () => ApiEndpointSetting::create(['method' => 'GET', 'path' => '/api/v1/trails']))->toThrow(QueryException::class);
});

it('garde les envois d\'un webhook, et les retire avec lui', function () {
    $webhook = Webhook::factory()->create();
    $delivery = WebhookDelivery::create(['webhook_id' => $webhook->id, 'event' => 'duel.completed', 'payload' => ['id' => 'x']])->refresh();

    expect(strlen($delivery->id))->toBe(26)
        ->and($delivery->attempt)->toBe(0)
        ->and($delivery->payload)->toBe(['id' => 'x'])
        ->and($webhook->deliveries()->count())->toBe(1);

    $webhook->delete();
    expect(WebhookDelivery::count())->toBe(0);
});

it('note un appel une fois pour toutes, et le garde quand la clé disparaît', function () {
    $key = ApiKey::factory()->create();
    $log = ApiRequestLog::create(['api_key_id' => $key->id, 'method' => 'GET', 'path' => '/api/v1/partner/trails', 'status_code' => 200, 'duration_ms' => 18, 'ip' => '203.0.113.7']);

    expect($log->refresh()->created_at)->not->toBeNull()
        ->and(Schema::hasColumn('api_request_logs', 'updated_at'))->toBeFalse()
        ->and(AuditLog::where('subject_type', 'api_request_log')->count())->toBe(0);

    $key->delete();
    expect($log->refresh()->api_key_id)->toBeNull();
});
