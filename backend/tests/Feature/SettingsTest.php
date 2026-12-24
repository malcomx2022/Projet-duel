<?php

use App\Enums\AdminRole;
use App\Filament\Pages\ManageSettings;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Settings;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(fn () => $this->seed());

function settingsAdmin(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// --- D3 : service Settings ---

it('lit les réglages de départ, avec une valeur de repli pour une clé absente', function () {
    $settings = app(Settings::class);

    expect($settings->get('duel.questions'))->toBe(7)
        ->and($settings->get('locales'))->toBe(['fr'])
        ->and($settings->get('maintenance'))->toBeFalse()
        ->and($settings->get('features'))->toMatchArray(['trails' => false])
        ->and($settings->get('inconnu', 'repli'))->toBe('repli')
        ->and(array_keys($settings->all()))->toEqualCanonicalizing([...Settings::KEYS, ...Settings::ENGINE_KEYS]);
});

it('relit une valeur modifiée : le cache est vidé à l\'écriture', function () {
    $settings = app(Settings::class);
    expect($settings->get('duel.seconds'))->toBe(8); // met en cache

    $settings->set('duel.seconds', 10);

    expect($settings->get('duel.seconds'))->toBe(10)
        ->and(Setting::where('key', 'duel.seconds')->sole()->value)->toBe(10);
});

it('sert les lectures depuis le cache, sans requête', function () {
    $settings = app(Settings::class);
    $settings->all();

    DB::enableQueryLog();
    $settings->get('duel.points');
    $settings->get('features');

    expect(DB::getQueryLog())->toBeEmpty();
});

it('écrit la modification au journal avec la clé, l\'avant, l\'après et l\'auteur', function () {
    $this->actingAs($admin = settingsAdmin(), 'admin');

    app(Settings::class)->set('duel.seconds', 10);

    $log = AuditLog::where('action', 'setting.updated')->sole();
    expect($log->actor_id)->toBe((string) $admin->id)
        ->and($log->before)->toBe(['value' => 8])
        ->and($log->after)->toEqual(['key' => 'duel.seconds', 'value' => 10]) // updated_by n'y figure pas
        ->and(Setting::where('key', 'duel.seconds')->value('updated_by'))->toBe($admin->id);
});

it('n\'écrit rien au journal quand la valeur ne change pas', function () {
    app(Settings::class)->set('duel.seconds', 8);
    app(Settings::class)->set('locales', ['fr']);

    expect(AuditLog::where('action', 'setting.updated')->count())->toBe(0);
});

it('crée un réglage absent', function () {
    app(Settings::class)->set('nouveau.reglage', ['a' => 1]);

    expect(app(Settings::class)->get('nouveau.reglage'))->toBe(['a' => 1])
        ->and(AuditLog::where('action', 'setting.created')->count())->toBe(1);
});

// --- D3 : page Réglages ---

it('réserve la page Réglages au rôle admin', function (AdminRole $role, int $status) {
    $this->actingAs(settingsAdmin($role), 'admin')->get('/admin/settings')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Sales, 403],
    [AdminRole::Support, 403],
]);

it('affiche les cinq blocs et les libellés de la démo', function () {
    $this->actingAs(settingsAdmin(), 'admin')
        ->get('/admin/settings')
        ->assertSeeInOrder(['Réglages', 'Duel', 'Qualité et anti-triche', 'Langues', 'Fonctionnalités', 'Exploitation', 'Enregistrer les réglages'])
        ->assertSee(['Questions par duel', 'Temps par question', 'Robot de défi WhatsApp', 'Mode maintenance']);
});

it('charge les valeurs en base dans le formulaire', function () {
    $this->actingAs(settingsAdmin(), 'admin');

    Livewire::test(ManageSettings::class)->assertSchemaStateSet([
        'duel.questions' => 7,
        'duel.seconds' => 8,
        'quality.rate_high' => 95,
        'locales' => ['fr'],
        'features.trails' => false,
        'maintenance' => false,
    ]);
});

it('enregistre les réglages modifiés, et seulement ceux-là au journal', function () {
    $this->actingAs($admin = settingsAdmin(), 'admin');

    Livewire::test(ManageSettings::class)
        ->fillForm(['duel.seconds' => 10, 'maintenance' => true, 'features.tournaments' => true, 'locales' => ['fr', 'en']])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $settings = app(Settings::class);
    expect($settings->get('duel.seconds'))->toBe(10)
        ->and($settings->get('maintenance'))->toBeTrue()
        ->and($settings->get('features'))->toEqual(['trails' => false, 'purchases' => false, 'tournaments' => true, 'endowed_tournaments' => false, 'whatsapp_bot' => false])
        ->and($settings->get('locales'))->toBe(['fr', 'en'])
        ->and($settings->get('duel.questions'))->toBe(7)
        ->and(AuditLog::where('action', 'setting.updated')->where('actor_id', (string) $admin->id)->count())->toBe(4);
});

it('n\'écrase pas, depuis un onglet ancien, ce qu\'un collègue a changé entre-temps', function () {
    $this->actingAs(settingsAdmin(), 'admin');
    $rules = app(Settings::class)->get('legal.rules');

    $stale = Livewire::test(ManageSettings::class);

    // Le collègue : maintenance, une fonctionnalité, la durée des questions, le règlement en anglais.
    Livewire::test(ManageSettings::class)
        ->fillForm(['maintenance' => true, 'features.trails' => true, 'duel.seconds' => 12, 'legal.rules.en' => 'Rules'])
        ->call('save')->assertHasNoFormErrors();

    $stale->fillForm(['features.tournaments' => true, 'duel.points' => 110])->call('save')->assertHasNoFormErrors()
        // La page montre maintenant les valeurs du collègue, et un second enregistrement les garde.
        ->assertSchemaStateSet(['maintenance' => true, 'duel.seconds' => 12])
        ->fillForm(['duel.seconds' => 9])->call('save')->assertHasNoFormErrors();

    $settings = app(Settings::class);
    expect($settings->get('maintenance'))->toBeTrue()
        ->and($settings->get('features'))->toMatchArray(['trails' => true, 'tournaments' => true])
        ->and($settings->get('duel.points'))->toBe(110)
        ->and($settings->get('duel.seconds'))->toBe(9) // modifié ici en dernier
        ->and($settings->get('legal.rules'))->toEqual(['fr' => trim($rules['fr']), 'en' => 'Rules']);
});

it('refuse des réglages incohérents', function (array $data, string $field) {
    $this->actingAs(settingsAdmin(), 'admin');

    Livewire::test(ManageSettings::class)
        ->fillForm($data)
        ->call('save')
        ->assertHasFormErrors([$field]);

    expect(AuditLog::where('action', 'setting.updated')->count())->toBe(0);
})->with([
    'aucune question' => [['duel.questions' => 0], 'duel.questions'],
    'temps vide' => [['duel.seconds' => null], 'duel.seconds'],
    'seuil haut sous le seuil bas' => [['quality.rate_high' => 5], 'quality.rate_high'],
    'pourcentage au-delà de 100' => [['quality.rate_high' => 120], 'quality.rate_high'],
    'aucune langue' => [['locales' => []], 'locales'],
]);

it('n\'accepte à l\'inscription que les langues actives', function () {
    app(Settings::class)->set('locales', ['fr']);

    $this->postJson('/api/v1/players', ['nickname' => 'Koffi_229', 'city' => 'Ouidah', 'locale' => 'en'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
});
