<?php

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Filament\Resources\AdminUsers\Pages\ManageAdminUsers;
use App\Models\AdminUser;
use App\Models\Player;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

// Membre de l'équipe dont la double authentification est déjà activée.
function member(AdminRole $role = AdminRole::Admin, AdminStatus $status = AdminStatus::Active): AdminUser
{
    return AdminUser::factory()->role($role)->status($status)->withTwoFactor()->create();
}

// --- C4 : panneau /admin, garde admin ---

it('renvoie un visiteur vers la page de connexion', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('affiche la page de connexion', function () {
    $this->get('/admin/login')->assertOk();
});

it('connecte un membre actif avec le bon mot de passe', function () {
    $admin = AdminUser::factory()->create();

    Livewire::test(Login::class)
        ->fillForm(['email' => $admin->email, 'password' => 'mot-de-passe-de-test'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($admin, 'admin');
});

it('refuse un mauvais mot de passe', function () {
    $admin = AdminUser::factory()->create();

    Livewire::test(Login::class)
        ->fillForm(['email' => $admin->email, 'password' => 'faux'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest('admin');
});

it('ne laisse pas entrer un joueur', function () {
    $this->actingAs(Player::factory()->create(), 'sanctum')
        ->get('/admin')
        ->assertRedirect('/admin/login');
});

// --- C5 : rôles et compte suspendu ---

it('ouvre le panneau à chaque rôle actif', function (AdminRole $role) {
    $this->actingAs(member($role), 'admin')->get('/admin')->assertOk();
})->with(AdminRole::cases());

it('refuse un compte qui n\'est pas actif, même session ouverte', function (AdminStatus $status) {
    $this->actingAs(member(status: $status), 'admin')->get('/admin')->assertForbidden();
})->with([AdminStatus::Invited, AdminStatus::Suspended]);

it('refuse la connexion d\'un compte suspendu', function () {
    $admin = AdminUser::factory()->status(AdminStatus::Suspended)->create();

    Livewire::test(Login::class)
        ->fillForm(['email' => $admin->email, 'password' => 'mot-de-passe-de-test'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest('admin');
});

// --- C6 : double authentification obligatoire ---

it('renvoie un compte sans second facteur vers l\'activation', function () {
    $this->actingAs(AdminUser::factory()->create(), 'admin')
        ->get('/admin')
        ->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
});

it('n\'ouvre la session qu\'avec le bon code du second facteur', function () {
    $admin = member();
    $provider = Arr::first(Filament::getPanel('admin')->getMultiFactorAuthenticationProviders());
    $code = "data.multiFactor.{$provider->getId()}.code";

    $login = Livewire::test(Login::class)
        ->fillForm(['email' => $admin->email, 'password' => 'mot-de-passe-de-test'])
        ->call('authenticate')
        ->assertHasNoFormErrors(); // le mot de passe est bon…
    $this->assertGuest('admin'); // …mais seul, il ne suffit pas

    $valid = $provider->getCurrentCode($admin);
    $wrong = $valid === '000000' ? '111111' : '000000';

    $login->set($code, $wrong)->call('authenticate');
    $this->assertGuest('admin');

    $login->set($code, $valid)->call('authenticate');
    $this->assertAuthenticatedAs($admin, 'admin');
});

// --- C7 : Équipe et rôles ---

it('réserve Équipe et rôles au rôle admin', function (AdminRole $role, int $status) {
    $this->actingAs(member($role), 'admin')->get('/admin/admin-users')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Sales, 403],
    [AdminRole::Support, 403],
]);

it('affiche les colonnes et les libellés de la démo', function () {
    $this->actingAs(member(), 'admin')
        ->get('/admin/admin-users')
        ->assertSeeInOrder(['Équipe et rôles', 'Inviter un membre', 'Nom', 'Rôle', 'Adresse', 'Statut'])
        ->assertSee(['Administrateur', 'Actif']);
});

it('invite un membre au statut Invité, qui ne peut pas encore entrer', function () {
    $this->actingAs(member(), 'admin');

    Livewire::test(ManageAdminUsers::class)
        ->callAction('create', ['name' => 'Valideur exemple', 'role' => 'validator', 'email' => 'valideur@example.test'])
        ->assertHasNoActionErrors();

    $invited = AdminUser::where('email', 'valideur@example.test')->sole();
    expect($invited->role)->toBe(AdminRole::Validator)
        ->and($invited->status)->toBe(AdminStatus::Invited)
        ->and($invited->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

it('refuse une invitation invalide', function (array $overrides, string $field) {
    $admin = member();
    $admin->update(['email' => 'pris@example.test']);
    $this->actingAs($admin, 'admin');

    Livewire::test(ManageAdminUsers::class)
        ->callAction('create', $overrides + ['name' => 'Nom', 'role' => 'sales', 'email' => 'nouveau@example.test'])
        ->assertHasActionErrors([$field]);

    expect(AdminUser::count())->toBe(1);
})->with([
    'adresse déjà prise' => [['email' => 'pris@example.test'], 'email'],
    'adresse mal formée' => [['email' => 'pas-une-adresse'], 'email'],
    'rôle inconnu' => [['role' => 'superadmin'], 'role'],
    'nom absent' => [['name' => ''], 'name'],
]);

it('active un invité avec un mot de passe provisoire', function () {
    $this->actingAs(member(), 'admin');
    $invited = AdminUser::factory()->status(AdminStatus::Invited)->create();

    Livewire::test(ManageAdminUsers::class)
        ->callAction(TestAction::make('activate')->table($invited))
        ->assertNotified();

    $invited->refresh();
    expect($invited->status)->toBe(AdminStatus::Active)
        ->and(Hash::check('mot-de-passe-de-test', $invited->password))->toBeFalse();
});

it('réactive un compte suspendu sans toucher à son mot de passe', function () {
    $this->actingAs(member(), 'admin');
    $suspended = AdminUser::factory()->status(AdminStatus::Suspended)->create();

    Livewire::test(ManageAdminUsers::class)->callAction(TestAction::make('activate')->table($suspended));

    $suspended->refresh();
    expect($suspended->status)->toBe(AdminStatus::Active)
        ->and(Hash::check('mot-de-passe-de-test', $suspended->password))->toBeTrue();
});

it('suspend un membre, qui perd aussitôt l\'accès', function () {
    $this->actingAs(member(), 'admin');
    $colleague = member(AdminRole::Support);

    Livewire::test(ManageAdminUsers::class)->callAction(TestAction::make('suspend')->table($colleague));

    expect($colleague->refresh()->status)->toBe(AdminStatus::Suspended);
    $this->actingAs($colleague, 'admin')->get('/admin')->assertForbidden();
});

it('ne propose pas de se suspendre soi-même ni de supprimer un compte', function () {
    $this->actingAs($admin = member(), 'admin');

    Livewire::test(ManageAdminUsers::class)
        ->assertActionHidden(TestAction::make('suspend')->table($admin))
        ->assertActionHidden(TestAction::make('activate')->table($admin))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($admin));
});

it('modifie le rôle d\'un membre', function () {
    $this->actingAs(member(), 'admin');
    $colleague = member(AdminRole::Support);

    Livewire::test(ManageAdminUsers::class)
        ->callAction(TestAction::make('edit')->table($colleague), ['role' => 'sales'])
        ->assertHasNoActionErrors();

    expect($colleague->refresh()->role)->toBe(AdminRole::Sales);
});
