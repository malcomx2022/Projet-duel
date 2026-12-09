<?php

use App\Enums\AdminRole;
use App\Filament\Pages\ManageSettings;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Player;
use App\Services\Settings;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

// Lot 3, groupe I : réglages du moteur dans la page Réglages, et fonctionnalités désactivables (docs/plans/lot-3.md).

beforeEach(fn () => $this->seed());

const FEATURES = ['trails', 'purchases', 'tournaments', 'whatsapp_bot'];

function fsAdmin(): AdminUser
{
    return AdminUser::factory()->role(AdminRole::Admin)->withTwoFactor()->create();
}

function fsEnable(string ...$features): void
{
    app(Settings::class)->set('features', array_fill_keys($features, true) + array_fill_keys(FEATURES, false));
}

// Les fonctionnalités n'ont pas encore de point d'accès (lots 5 à 8) : on en pose un d'essai par interrupteur,
// protégé comme le seront les vrais.
function fsRoutes(): void
{
    foreach (FEATURES as $feature) {
        Route::middleware(['api', 'auth:sanctum', "feature:{$feature}"])->get("/api/v1/essai/{$feature}", fn () => response()->json(['data' => 'ouvert']));
    }
}

// --- I1 : les réglages du moteur dans la page Réglages ---

it('affiche le bloc du moteur et charge ses treize réglages', function () {
    $this->actingAs(fsAdmin(), 'admin')
        ->get('/admin/settings')
        ->assertSeeInOrder(['Exploitation', 'Moteur du duel', 'Enregistrer les réglages'])
        ->assertSee(['Questions faciles par duel', 'Question suspendue après', 'Jokers de série']);

    Livewire::test(ManageSettings::class)->assertSchemaStateSet([
        'duel.search_seconds' => 10, 'duel.resume_seconds' => 120, 'duel.grace_ms' => 1000, 'duel.elo_k' => 32,
        'duel.elo_window' => 200, 'duel.per_hour' => 20, 'duel.min_themes' => 4, 'duel.mix' => [2, 3, 2],
        'duel.event_share' => 40, 'duel.city_divisor' => 10, 'daily.questions' => 5, 'streak.jokers_per_week' => 1,
        'reports.suspend_after' => 3,
    ]);
});

it('ne remet aucun réglage à zéro quand on enregistre sans rien changer', function () {
    $this->actingAs(fsAdmin(), 'admin');
    $before = app(Settings::class)->all();

    Livewire::test(ManageSettings::class)->call('save')->assertHasNoFormErrors()->assertNotified();

    app(Settings::class)->flush();
    expect(app(Settings::class)->all())->toEqual($before)
        ->and(array_keys($before))->toEqualCanonicalizing([...Settings::KEYS, ...Settings::ENGINE_KEYS])
        ->and(AuditLog::whereIn('action', ['setting.updated', 'setting.created'])->count())->toBe(0);
});

it('enregistre un réglage du moteur, et lui seul', function () {
    $this->actingAs(fsAdmin(), 'admin');

    Livewire::test(ManageSettings::class)
        ->fillForm(['duel.elo_k' => 24, 'reports.suspend_after' => 5, 'duel.mix' => [3, 3, 1]])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(Settings::class);
    expect($settings->get('duel.elo_k'))->toBe(24)
        ->and($settings->get('reports.suspend_after'))->toBe(5)
        ->and($settings->get('duel.mix'))->toBe([3, 3, 1])
        ->and($settings->get('duel.city_divisor'))->toBe(10)
        ->and(AuditLog::where('action', 'setting.updated')->count())->toBe(3);
});

it('refuse un réglage du moteur incohérent', function (array $data, string $field) {
    $this->actingAs(fsAdmin(), 'admin');

    Livewire::test(ManageSettings::class)->fillForm($data)->call('save')->assertHasFormErrors([$field]);

    expect(AuditLog::where('action', 'setting.updated')->count())->toBe(0);
})->with([
    'diviseur nul' => [['duel.city_divisor' => 0], 'duel.city_divisor'],
    'répartition qui ne fait pas sept questions' => [['duel.mix' => [2, 2, 2]], 'duel.mix.2'],
    'plus de thèmes exigés qu\'il n\'en existe' => [['duel.min_themes' => 8], 'duel.min_themes'],
    'part d\'événement au-delà de 100 %' => [['duel.event_share' => 120], 'duel.event_share'],
    'seuil de signalements nul' => [['reports.suspend_after' => 0], 'reports.suspend_after'],
    'valeur vide' => [['duel.elo_k' => null], 'duel.elo_k'],
]);

// --- I2 : fonctionnalités désactivables ---

it('ferme les points d\'accès d\'une fonctionnalité désactivée, et eux seuls', function (string $feature) {
    fsRoutes();
    fsEnable(...array_diff(FEATURES, [$feature])); // toutes actives sauf celle-ci
    $this->actingAs(Player::factory()->create(), 'sanctum');

    $this->getJson("/api/v1/essai/{$feature}")
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'endpoint_disabled')
        ->assertJsonPath('error.message', "Cette fonctionnalité n'est pas disponible pour le moment.")
        ->assertJsonPath('error.details.feature', $feature);

    foreach (array_diff(FEATURES, [$feature]) as $other) {
        $this->getJson("/api/v1/essai/{$other}")->assertOk();
    }

    // Le reste du jeu n'est pas touché, et la fonctionnalité a disparu du profil.
    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.features', array_values(array_diff(FEATURES, [$feature])));
})->with(FEATURES);

it('rouvre les points d\'accès dès que la fonctionnalité est activée', function (string $feature) {
    fsRoutes();
    $this->actingAs(Player::factory()->create(), 'sanctum');

    $this->getJson("/api/v1/essai/{$feature}")->assertStatus(503); // tout est coupé au départ
    $this->getJson('/api/v1/me')->assertJsonPath('data.features', []);

    fsEnable($feature);

    $this->getJson("/api/v1/essai/{$feature}")->assertOk();
    $this->getJson('/api/v1/me')->assertJsonPath('data.features', [$feature]);
})->with(FEATURES);

it('répond dans la langue du client et garde le code de maintenance distinct', function () {
    app(Settings::class)->set('locales', ['fr', 'en']); // français seul au départ : l'anglais se coche dans Réglages
    fsRoutes();
    $this->actingAs(Player::factory()->create(), 'sanctum');

    $this->withHeaders(['Accept-Language' => 'en'])->getJson('/api/v1/essai/trails')
        ->assertStatus(503)
        ->assertJsonPath('error.message', 'This feature is not available at the moment.');

    app(Settings::class)->set('maintenance', true);
    $this->getJson('/api/v1/essai/trails')->assertStatus(503)->assertJsonPath('error.code', 'maintenance');
});

it('ferme une fonctionnalité inconnue des réglages plutôt que de l\'ouvrir par oubli', function () {
    Route::middleware(['api', 'auth:sanctum', 'feature:inconnue'])->get('/api/v1/essai/inconnue', fn () => response()->json(['data' => 'ouvert']));

    $this->actingAs(Player::factory()->create(), 'sanctum')
        ->getJson('/api/v1/essai/inconnue')
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'endpoint_disabled');
});

it('active une fonctionnalité depuis la page Réglages', function () {
    fsRoutes();
    $this->actingAs(fsAdmin(), 'admin');

    Livewire::test(ManageSettings::class)->fillForm(['features.tournaments' => true])->call('save')->assertHasNoFormErrors();

    $this->actingAs(Player::factory()->create(), 'sanctum');
    $this->getJson('/api/v1/essai/tournaments')->assertOk();
    $this->getJson('/api/v1/essai/trails')->assertStatus(503);
    $this->getJson('/api/v1/me')->assertJsonPath('data.features', ['tournaments']);
});
