<?php

use App\Enums\AdminRole;
use App\Filament\Resources\ApiEndpoints\Pages\ManageApiEndpoints;
use App\Filament\Resources\ApiKeys\Pages\ManageApiKeys;
use App\Filament\Resources\Webhooks\Pages\ManageWebhooks;
use App\Models\AdminUser;
use App\Models\ApiEndpointSetting;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\AuditLog;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\ApiKeys;
use App\Services\Endpoints;
use App\Services\Webhooks;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

// Lot 7, groupe F : modules « Clés d'API », « Points d'accès », « Webhooks » et « Journal des appels »
// de l'administration (docs/plans/lot-7.md). Les signaux du tableau de bord sont dans DashboardTest.

const PA_URL = 'https://8.8.8.8/duelbenin/evenements';

function paMember(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

/** Ce que les notifications en attente montrent à l'administrateur : c'est là que passe un secret montré une fois. */
function paShown(): string
{
    app(NotificationMailbox::class)->flush();
    $inbox = new Notifications;
    $inbox->mount();
    $inbox->pullNotifications();

    return $inbox->notifications->map(fn (Notification $n) => $n->getTitle().' '.$n->getBody())->implode(' ');
}

function paEndpoint(string $method, string $path, array $attributes = []): ApiEndpointSetting
{
    return ApiEndpointSetting::create($attributes + ['method' => $method, 'path' => $path, 'auth' => 'player'])->refresh(); // relu : « enabled » vient de la valeur par défaut de la base
}

// --- Droits ---

it('n\'ouvre les quatre modules qu\'à l\'administrateur', function (string $path, AdminRole $role, int $status) {
    $this->actingAs(paMember($role), 'admin')->get("/admin/{$path}")->assertStatus($status);
})->with(['api-keys', 'api-endpoints', 'webhooks', 'api-request-logs'])->with([
    [AdminRole::Admin, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Sales, 403],
    [AdminRole::Support, 403],
]);

// --- Clés d'API ---

it('affiche les colonnes des clés de la démo', function () {
    ApiKey::factory()->create(['name' => 'Écran classement Ouidah', 'prefix' => 'db_live_7c2e', 'scopes' => ['leaderboards:read'], 'last_used_at' => now()->subMinutes(4)]);
    ApiKey::factory()->create(['name' => 'Essai marque blanche', 'client' => 'sponsor', 'prefix' => 'db_live_19bd'])->forceFill(['revoked_at' => now()])->save();

    $this->actingAs(paMember(), 'admin')
        ->get('/admin/api-keys')
        ->assertSeeInOrder(['Clés d\'API', 'Nouvelle clé', 'Nom', 'Client', 'Portée', 'Quota par min', 'Préfixe', 'Dernier usage', 'Statut'])
        ->assertSee(['Écran classement Ouidah', 'Partenaire', 'Sponsor', 'leaderboards:read', 'db_live_7c2e', 'Jamais', 'Active', 'Révoquée', 'Régénérer', 'Révoquer']);
});

it('crée une clé, la montre une seule fois, et n\'en garde que le préfixe et l\'empreinte', function () {
    $this->actingAs($member = paMember(), 'admin');

    Livewire::test(ManageApiKeys::class)
        ->callAction('create', ['name' => 'Écran classement Ouidah', 'client' => 'partner', 'scopes' => ['leaderboards:read', 'trails:read'], 'quota_per_minute' => 30])
        ->assertHasNoActionErrors();

    $key = ApiKey::sole();
    expect(preg_match('/db_live_\w{44}/', paShown(), $shown))->toBe(1)
        ->and(app(ApiKeys::class)->find($shown[0])?->id)->toBe($key->id)
        ->and($key)->name->toBe('Écran classement Ouidah')->scopes->toBe(['leaderboards:read', 'trails:read'])->quota_per_minute->toBe(30)
        ->and($key->created_by)->toBe($member->id)
        ->and(AuditLog::where('action', 'api_key.created')->count())->toBe(1)
        ->and(AuditLog::all()->toJson())->not->toContain($shown[0])->not->toContain($key->key_hash);

    $this->get('/admin/api-keys')->assertSee($key->prefix)->assertDontSee($shown[0]);
});

it('refuse une clé sans nom ou au quota nul', function (array $overrides, string $field) {
    $this->actingAs(paMember(), 'admin');

    Livewire::test(ManageApiKeys::class)
        ->callAction('create', $overrides + ['name' => 'Clé', 'client' => 'partner', 'scopes' => [], 'quota_per_minute' => 60])
        ->assertHasActionErrors([$field]);

    expect(ApiKey::count())->toBe(0);
})->with([
    'sans nom' => [['name' => ''], 'name'],
    'quota à zéro' => [['quota_per_minute' => 0], 'quota_per_minute'],
    'client inconnu' => [['client' => 'autre'], 'client'],
]);

it('régénère une clé : l\'ancienne valeur cesse de marcher, la nouvelle se montre une fois', function () {
    $this->actingAs(paMember(), 'admin');
    [$key, $old] = app(ApiKeys::class)->create(['name' => 'Clé', 'scopes' => ['trails:read']]);

    Livewire::test(ManageApiKeys::class)->callAction(TestAction::make('regenerate')->table($key))->assertHasNoActionErrors();

    expect(preg_match('/db_live_\w{44}/', paShown(), $shown))->toBe(1)
        ->and($shown[0])->not->toBe($old)
        ->and(app(ApiKeys::class)->find($old))->toBeNull()
        ->and(app(ApiKeys::class)->find($shown[0])?->id)->toBe($key->id)
        ->and(AuditLog::where('action', 'api_key.updated')->exists())->toBeTrue();
});

it('révoque une clé, qui ne se modifie plus ensuite', function () {
    $this->actingAs(paMember(), 'admin');
    [$key, $plain] = app(ApiKeys::class)->create(['name' => 'Clé', 'scopes' => ['trails:read']]);

    $declared = app(Webhooks::class)->register($key, PA_URL, ['payment.succeeded'])[0];
    $declared->update(['enabled' => true]);
    $own = Webhook::factory()->create(['url' => PA_URL]);

    $page = Livewire::test(ManageApiKeys::class);
    $page->callAction(TestAction::make('revoke')->table($key))->assertNotified('Clé révoquée');

    expect($key->refresh()->isRevoked())->toBeTrue()
        ->and(app(ApiKeys::class)->find($plain))->toBeNull();

    // Les webhooks de la clé s'arrêtent avec elle ; celui de l'équipe continue.
    expect($declared->refresh())->enabled->toBeFalse()->disabled_reason->toBe('key_revoked')
        ->and($own->refresh()->enabled)->toBeTrue();
    $this->get('/admin/webhooks')->assertSee('Clé du partenaire révoquée');

    foreach (['edit', 'regenerate', 'revoke'] as $action) {
        Livewire::test(ManageApiKeys::class)->assertActionHidden(TestAction::make($action)->table($key));
    }
});

// --- Points d'accès ---

it('affiche les colonnes des points d\'accès de la démo, sans création ni suppression', function () {
    paEndpoint('POST', '/api/v1/duels', ['description' => 'Demander un duel', 'limit_per_minute' => 30]);
    paEndpoint('GET', '/api/v1/partner/trails', ['auth' => 'api_key', 'enabled' => false]);
    paEndpoint('POST', '/api/v1/webhooks/payments/{provider}', ['auth' => 'signature']);
    paEndpoint('GET', '/api/v1/health', ['auth' => 'none']);

    $this->actingAs(paMember(), 'admin')
        ->get('/admin/api-endpoints')
        ->assertSeeInOrder(['Points d\'accès', 'Méthode', 'Chemin', 'Rôle', 'Authentification', 'Limite par min', 'État'])
        ->assertSee(['/api/v1/duels', 'Demander un duel', 'Jeton joueur', 'Clé d\'API', 'Signature', 'Aucune', '30', 'Activé', 'Désactivé', 'Activer', 'Désactiver'])
        ->assertDontSee(['Créer', 'Supprimer']);
});

it('règle le rôle et la limite d\'un point d\'accès, et refuse une limite nulle', function () {
    $this->actingAs(paMember(), 'admin');
    $endpoint = paEndpoint('GET', '/api/v1/cards');

    Livewire::test(ManageApiEndpoints::class)
        ->callAction(TestAction::make('edit')->table($endpoint), ['description' => 'Collection du joueur', 'limit_per_minute' => 0])
        ->assertHasActionErrors(['limit_per_minute']);
    Livewire::test(ManageApiEndpoints::class)
        ->callAction(TestAction::make('edit')->table($endpoint), ['description' => 'Collection du joueur', 'limit_per_minute' => 40])
        ->assertHasNoActionErrors();

    expect($endpoint->refresh())->description->toBe('Collection du joueur')->limit_per_minute->toBe(40)->method->toBe('GET')
        ->and(app(Endpoints::class)->for('GET', '/api/v1/cards'))->toBe(['enabled' => true, 'limit' => 40])
        ->and(AuditLog::where('action', 'api_endpoint_setting.updated')->count())->toBe(1);
});

it('désactive puis réactive un point d\'accès, et le jeu le voit aussitôt', function () {
    $this->actingAs(paMember(), 'admin');
    $endpoint = paEndpoint('GET', '/api/v1/cards');

    Livewire::test(ManageApiEndpoints::class)->callAction(TestAction::make('toggle')->table($endpoint))->assertNotified('Point d\'accès désactivé');
    expect(app(Endpoints::class)->for('GET', '/api/v1/cards')['enabled'])->toBeFalse();

    Livewire::test(ManageApiEndpoints::class)->callAction(TestAction::make('toggle')->table($endpoint))->assertNotified('Point d\'accès activé');
    expect(app(Endpoints::class)->for('GET', '/api/v1/cards')['enabled'])->toBeTrue()
        ->and(AuditLog::where('action', 'api_endpoint_setting.updated')->count())->toBe(2);
});

it('avertit avant de couper la confirmation de paiement, et ne propose pas de couper GET /health', function () {
    $this->actingAs(paMember(), 'admin');
    $payment = paEndpoint('POST', '/api/v1/webhooks/payments/{provider}', ['auth' => 'signature']);
    $cards = paEndpoint('GET', '/api/v1/cards');
    $health = paEndpoint('GET', '/api/v1/health', ['auth' => 'none']);

    $warning = fn (ApiEndpointSetting $endpoint): string => (string) Livewire::test(ManageApiEndpoints::class)
        ->instance()->getTable()->getAction('toggle')->record($endpoint)->getModalDescription();

    expect($warning($payment))->toContain('ne peut plus confirmer les paiements')
        ->and($warning($cards))->toContain('répondra 503')->not->toContain('paiements')
        ->and($warning(paEndpoint('GET', '/api/v1/partner/trails', ['auth' => 'api_key', 'enabled' => false])))->not->toContain('503')->not->toContain('paiements'); // rouvrir : la confirmation ordinaire, sans avertissement propre
    Livewire::test(ManageApiEndpoints::class)->assertActionHidden(TestAction::make('toggle')->table($health));

    expect($payment->refresh()->enabled)->toBeTrue(); // ouvrir la confirmation ne coupe rien
});

// --- Webhooks ---

it('affiche les colonnes des webhooks de la démo, et pourquoi un webhook est désactivé', function () {
    $sending = Webhook::factory()->create(['url' => PA_URL, 'events' => ['payment.succeeded', 'trail.purchased'], 'last_delivery_at' => now()->subMinutes(12)]);
    foreach ([now(), null] as $deliveredAt) {
        (new WebhookDelivery)->forceFill(['webhook_id' => $sending->id, 'event' => 'payment.succeeded', 'payload' => [], 'delivered_at' => $deliveredAt])->save();
    }
    Webhook::factory()->create(['url' => 'https://8.8.4.4/coupe', 'enabled' => false, 'disabled_reason' => 'failures']);
    Webhook::factory()->create(['url' => 'https://1.1.1.1/declare', 'enabled' => false, 'api_key_id' => ApiKey::factory()->create()->id]);

    $this->actingAs(paMember(), 'admin')
        ->get('/admin/webhooks')
        ->assertSeeInOrder(['Webhooks', 'Nouveau webhook', 'Adresse', 'Événements', 'Dernier envoi', 'Réussite', 'État'])
        ->assertSee([
            PA_URL, 'payment.succeeded, trail.purchased', '50 %', 'Jamais', 'Activé', 'Désactivé',
            'Après 20 échecs de suite', 'Déclaré par la clé « Clé de test », à relire', 'Tester', 'Activer', 'Désactiver',
        ])
        ->assertDontSee('whsec_');
});

it('crée un webhook activé et montre son secret une seule fois', function () {
    $this->actingAs(paMember(), 'admin');

    Livewire::test(ManageWebhooks::class)
        ->callAction('create', ['url' => PA_URL, 'events' => ['season.closed', 'reward.assigned']])
        ->assertHasNoActionErrors();

    $webhook = Webhook::sole();
    expect(preg_match('/whsec_\w{40}/', paShown(), $shown))->toBe(1)
        ->and($webhook)->url->toBe(PA_URL)->events->toBe(['season.closed', 'reward.assigned'])->enabled->toBeTrue()->api_key_id->toBeNull()
        ->and($webhook->secret)->toBe($shown[0])
        ->and(AuditLog::all()->toJson())->not->toContain($shown[0]);

    $this->get('/admin/webhooks')->assertDontSee($shown[0]);
});

it('refuse un webhook vers une adresse interne, en http, ou sans événement', function (array $overrides, string $field) {
    $this->actingAs(paMember(), 'admin');

    Livewire::test(ManageWebhooks::class)
        ->callAction('create', $overrides + ['url' => PA_URL, 'events' => ['duel.completed']])
        ->assertHasActionErrors([$field]);

    expect(Webhook::count())->toBe(0);
})->with([
    'adresse privée' => [['url' => 'https://10.0.0.5/hook'], 'url'],
    'boucle locale' => [['url' => 'https://127.0.0.1/hook'], 'url'],
    'http' => [['url' => 'http://8.8.8.8/hook'], 'url'],
    'sans événement' => [['events' => []], 'events'],
]);

it('teste un webhook : un seul envoi signé, tracé, sans reprise ni échec compté', function (int $status, string $notice) {
    Http::fake([PA_URL => Http::response('', $status)]);
    $this->actingAs(paMember(), 'admin');
    $webhook = Webhook::factory()->create(['url' => PA_URL]);

    Livewire::test(ManageWebhooks::class)->callAction(TestAction::make('test')->table($webhook))->assertNotified($notice);

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->header('X-DuelBenin-Event')[0] === 'ping' && str_starts_with($request->header('X-DuelBenin-Signature')[0], 't='));
    expect(WebhookDelivery::sole())->event->toBe('ping')->attempt->toBe(1)->status_code->toBe($status)->next_attempt_at->toBeNull()
        ->and($webhook->refresh())->consecutive_failures->toBe(0)->enabled->toBeTrue()->last_delivery_at->not->toBeNull()
        ->and(AuditLog::where('action', 'webhook.tested')->sole()->after)->toMatchArray(['url' => PA_URL, 'status_code' => $status]);
})->with([
    'réponse 200' => [200, 'Événement de test envoyé : réponse 200.'],
    'réponse 500' => [500, 'Échec du test : réponse 500.'],
]);

it('ne teste pas un webhook désactivé', function () {
    Http::fake();
    $this->actingAs(paMember(), 'admin');
    $webhook = Webhook::factory()->create(['url' => PA_URL, 'enabled' => false]);

    Livewire::test(ManageWebhooks::class)->callAction(TestAction::make('test')->table($webhook))->assertNotified('Échec du test : webhook désactivé.');

    Http::assertNothingSent();
    expect(WebhookDelivery::count())->toBe(0);
});

it('réactive un webhook coupé après ses échecs, qui repart de zéro', function () {
    $this->actingAs(paMember(), 'admin');
    $webhook = Webhook::factory()->create(['url' => PA_URL, 'enabled' => false, 'consecutive_failures' => 20, 'disabled_reason' => 'failures']);

    Livewire::test(ManageWebhooks::class)->callAction(TestAction::make('toggle')->table($webhook))->assertNotified('Webhook activé');
    expect($webhook->refresh())->enabled->toBeTrue()->consecutive_failures->toBe(0)->disabled_reason->toBeNull();

    Livewire::test(ManageWebhooks::class)->callAction(TestAction::make('toggle')->table($webhook))->assertNotified('Webhook désactivé');
    expect($webhook->refresh())->enabled->toBeFalse()->disabled_reason->toBe('manual') // coupé exprès : plus rien à décider
        ->and(AuditLog::where('action', 'webhook.updated')->count())->toBe(2);
});

it('régénère le secret d\'un webhook et le montre une seule fois', function () {
    $this->actingAs(paMember(), 'admin');
    $webhook = Webhook::factory()->create(['url' => PA_URL]);

    Livewire::test(ManageWebhooks::class)->callAction(TestAction::make('rotate')->table($webhook))->assertHasNoActionErrors();

    expect(preg_match('/whsec_\w{40}/', paShown(), $shown))->toBe(1)
        ->and($webhook->refresh()->secret)->toBe($shown[0])->not->toBe('whsec_secret_de_test')
        ->and(AuditLog::where('action', 'webhook.updated')->count())->toBe(1)
        ->and(AuditLog::all()->toJson())->not->toContain($shown[0]);
});

it('modifie et supprime un webhook, au journal', function () {
    $this->actingAs(paMember(), 'admin');
    $webhook = Webhook::factory()->create(['url' => PA_URL]);

    Livewire::test(ManageWebhooks::class)
        ->callAction(TestAction::make('edit')->table($webhook), ['url' => 'https://8.8.4.4/nouveau', 'events' => ['trail.completed']])
        ->assertHasNoActionErrors();
    expect($webhook->refresh())->url->toBe('https://8.8.4.4/nouveau')->events->toBe(['trail.completed'])->secret->toBe('whsec_secret_de_test');

    Livewire::test(ManageWebhooks::class)->callAction(TestAction::make('delete')->table($webhook));
    expect(Webhook::count())->toBe(0)
        ->and(AuditLog::where('action', 'webhook.deleted')->count())->toBe(1)
        ->and(AuditLog::all()->toJson())->not->toContain('whsec_secret_de_test');
});

// --- Journal des appels ---

it('affiche le journal des appels de la démo, en lecture seule', function () {
    $key = ApiKey::factory()->create(['prefix' => 'db_live_a41f']);
    ApiRequestLog::create(['api_key_id' => $key->id, 'method' => 'GET', 'path' => '/api/v1/partner/trails', 'status_code' => 200, 'duration_ms' => 41, 'ip' => '203.0.113.9']);
    ApiRequestLog::create(['api_key_id' => $key->id, 'method' => 'GET', 'path' => '/api/v1/partner/leaderboards/cities', 'status_code' => 403, 'duration_ms' => 7]);

    $this->actingAs(paMember(), 'admin')
        ->get('/admin/api-request-logs')
        ->assertSeeInOrder(['Journal des appels', 'Heure', 'Clé', 'Méthode', 'Chemin', 'Durée', 'Code'])
        ->assertSee(['db_live_a41f', '/api/v1/partner/trails', '41 ms', '200', '403'])
        ->assertDontSee(['Modifier', 'Supprimer', 'Créer', '203.0.113.9']);
});

// --- Revue des écrans (8 décembre 2026) ---

it('ne réactive pas un webhook dont la clé est révoquée, et ne lui envoie plus rien', function () {
    Queue::fake();
    $this->actingAs(paMember(), 'admin');
    $key = ApiKey::factory()->create();
    $webhook = Webhook::factory()->create(['api_key_id' => $key->id, 'events' => ['duel.completed'], 'enabled' => false, 'disabled_reason' => 'key_revoked']);
    $key->forceFill(['revoked_at' => now()])->save();

    Livewire::test(ManageWebhooks::class)->assertActionHidden(TestAction::make('toggle')->table($webhook));

    // Même remis en service par un autre chemin, il ne reçoit plus d'événement.
    $webhook->forceFill(['enabled' => true, 'disabled_reason' => null])->save();
    app(Webhooks::class)->dispatch('duel.completed', ['duel_id' => 'x']);

    expect(WebhookDelivery::where('webhook_id', $webhook->id)->count())->toBe(0);
});
