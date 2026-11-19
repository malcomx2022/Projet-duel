<?php

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\AdminUsers\Pages\ManageAdminUsers;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Services\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Arr;
use Livewire\Livewire;

// Corrections issues de la relecture du lot 1 (19 novembre 2026).

function reviewer(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// --- Messages de validation ---

it('traduit en français chaque règle de validation de Laravel', function () {
    $rules = fn (array $lines) => array_keys(Arr::dot(Arr::except($lines, ['custom', 'attributes'])));

    $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
    $french = require lang_path('fr/validation.php');

    expect($rules($french))->toEqualCanonicalizing($rules($english));
});

it('explique au joueur, dans sa langue, pourquoi son pseudo est refusé', function (string $locale, string $message) {
    $this->withHeaders(['Accept-Language' => $locale])
        ->postJson('/api/v1/players', ['nickname' => 'ab', 'city' => 'Ouidah'])
        ->assertStatus(422)
        ->assertJsonPath('error.details.nickname.0', $message);
})->with([
    ['fr', 'Le champ pseudo doit contenir au moins 3 caractères.'],
    ['en', 'The nickname field must be at least 3 characters.'],
]);

// --- Langue de l'API ---

it('ne sert plus une langue décochée dans les réglages', function () {
    app(Settings::class)->set('locales', ['fr']);

    $this->withHeaders(['Accept-Language' => 'en'])
        ->getJson('/api/v1/me')
        ->assertStatus(401)
        ->assertJsonPath('error.message', 'Connexion requise.');
});

// --- Journal d'audit ---

it('n\'écrit rien au journal quand seul le jeton de session change', function () {
    $admin = reviewer();
    $before = AuditLog::count();

    $admin->setRememberToken('nouveau-jeton');
    $admin->save();

    expect(AuditLog::count())->toBe($before);
});

// --- Équipe et rôles ---

it('ne laisse pas un admin changer son propre rôle, mais lui laisse son nom', function () {
    $this->actingAs($admin = reviewer(), 'admin');

    Livewire::test(ManageAdminUsers::class)
        ->callAction(TestAction::make('edit')->table($admin), ['role' => 'support', 'name' => 'Nouveau nom']);

    $admin->refresh();
    expect($admin->role)->toBe(AdminRole::Admin)
        ->and($admin->name)->toBe('Nouveau nom');
});

it('nomme l\'action selon le statut, comme la démo', function (AdminStatus $status, string $shown, ?string $hidden) {
    $this->actingAs(reviewer(), 'admin');
    AdminUser::factory()->status($status)->create();

    $page = $this->get('/admin/admin-users')->assertSee($shown);

    if ($hidden) {
        $page->assertDontSee($hidden);
    }
})->with([
    'compte suspendu' => [AdminStatus::Suspended, 'Réactiver', null],
    'compte invité' => [AdminStatus::Invited, 'Activer', 'Réactiver'],
]);

it('ferme les pages d\'écriture aux rôles non admin, jusque dans leur composant', function (AdminRole $role, string $component) {
    $this->actingAs(reviewer($role), 'admin');

    Livewire::test($component)->assertForbidden();
})->with([AdminRole::Validator, AdminRole::Sales, AdminRole::Support])
    ->with(['Équipe et rôles' => [ManageAdminUsers::class], 'Réglages' => [ManageSettings::class]]);

// --- Racine du backend ---

it('mène la racine au panneau d\'administration', function () {
    $this->get('/')->assertRedirect('/admin');
});
