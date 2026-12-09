<?php

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Filament\Resources\AdminUsers\Pages\ManageAdminUsers;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\AuditLogs\Pages\ManageAuditLogs;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Services\Audit;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

function teamMember(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// --- D1 : service Audit et trait Auditable ---

it('écrit acteur, action, avant, après et adresse IP', function () {
    $this->actingAs($admin = teamMember(), 'admin');

    $log = Audit::record('season.scheduled', $admin, ['status' => 'draft'], ['status' => 'scheduled'])->refresh();

    expect($log->actor_type)->toBe('admin_user')
        ->and($log->actor_id)->toBe((string) $admin->id)
        ->and($log->action)->toBe('season.scheduled')
        ->and($log->subject_type)->toBe('admin_user')
        ->and($log->subject_id)->toBe((string) $admin->id)
        ->and($log->before)->toBe(['status' => 'draft'])
        ->and($log->after)->toBe(['status' => 'scheduled'])
        ->and($log->ip)->toBe('127.0.0.1')
        ->and($log->created_at)->not->toBeNull();
});

it('note « console » comme acteur quand aucun membre n\'est connecté', function () {
    expect(Audit::record('test.done')->actor_type)->toBe('console')
        ->and(AuditLog::sole()->actor_id)->toBeNull();
});

it('trace la création d\'un modèle sans jamais écrire le mot de passe', function () {
    $member = AdminUser::factory()->create(['email' => 'nouveau@example.test']);

    $log = AuditLog::where('action', 'admin_user.created')->sole();
    expect($log->subject_id)->toBe((string) $member->id)
        ->and($log->before)->toBeNull()
        ->and($log->after)->toMatchArray(['email' => 'nouveau@example.test', 'role' => 'admin', 'status' => 'active', 'password' => '***'])
        ->and(json_encode($log->after))->not->toContain('mot-de-passe-de-test');
});

it('trace une modification avec les seules valeurs changées, avant et après', function () {
    $member = AdminUser::factory()->create(['email' => 'membre@example.test']);
    $this->actingAs($admin = teamMember(), 'admin');

    $member->update(['role' => AdminRole::Sales]);

    $log = AuditLog::where('action', 'admin_user.updated')->sole();
    expect($log->actor_id)->toBe((string) $admin->id)
        ->and($log->before)->toBe(['role' => 'admin'])
        // toEqual : PostgreSQL ne garde pas l'ordre des clés d'un JSON
        ->and($log->after)->toEqual(['email' => 'membre@example.test', 'role' => 'sales']);
});

it('n\'écrit rien quand rien ne change', function () {
    $member = AdminUser::factory()->create();

    $member->update(['role' => AdminRole::Admin]);
    $member->touch();

    expect(AuditLog::where('action', 'admin_user.updated')->count())->toBe(0);
});

it('masque le secret du second facteur et le mot de passe dans une modification', function () {
    $member = AdminUser::factory()->create();

    $member->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $member->update(['password' => 'un-autre-mot-de-passe']);

    $logs = AuditLog::where('action', 'admin_user.updated')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs[0]->after['app_authentication_secret'])->toBe('***')
        ->and($logs[1]->after['password'])->toBe('***')
        ->and($logs->toJson())->not->toContain('JBSWY3DPEHPK3PXP')->not->toContain('un-autre-mot-de-passe');
});

it('trace les actions du module Équipe et rôles avec leur auteur', function () {
    $this->actingAs($admin = teamMember(), 'admin');
    $colleague = teamMember(AdminRole::Support);

    Livewire::test(ManageAdminUsers::class)
        ->callAction('create', ['name' => 'Invité', 'role' => 'validator', 'email' => 'invite@example.test'])
        ->callAction(TestAction::make('suspend')->table($colleague));

    $created = AuditLog::where('action', 'admin_user.created')->latest('id')->first();
    $suspended = AuditLog::where('action', 'admin_user.updated')->latest('id')->first();

    expect($created->actor_id)->toBe((string) $admin->id)
        ->and($created->after)->toMatchArray(['email' => 'invite@example.test', 'status' => 'invited'])
        ->and($suspended->actor_id)->toBe((string) $admin->id)
        ->and($suspended->subject_id)->toBe((string) $colleague->id)
        ->and($suspended->before)->toBe(['status' => 'active'])
        ->and($suspended->after['status'])->toBe('suspended');
});

// --- D2 : page Journal en lecture seule ---

it('réserve le Journal au rôle admin', function (AdminRole $role, int $status) {
    $this->actingAs(teamMember($role), 'admin')->get('/admin/audit-logs')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Sales, 403],
    [AdminRole::Support, 403],
]);

it('liste le journal de la plus récente à la plus ancienne, avec l\'auteur', function () {
    $this->actingAs($admin = teamMember(), 'admin');
    $admin->update(['name' => 'Gislain']);
    Audit::record('premiere.action');
    auth('admin')->logout();
    Audit::record('seconde.action');

    $this->actingAs($admin, 'admin')
        ->get('/admin/audit-logs')
        ->assertOk()
        ->assertSeeInOrder(['Journal', 'Date', 'Auteur', 'Action'])
        ->assertSeeInOrder(['seconde.action', 'premiere.action'])
        ->assertSee(['Gislain', 'Système', "Membre de l'équipe modifié"]);
});

it('n\'offre aucune action de création, de modification ni de suppression', function () {
    $this->actingAs($admin = teamMember(), 'admin');
    $log = Audit::record('test.done');

    expect(AuditLogResource::canCreate())->toBeFalse()
        ->and(AuditLogResource::canEdit($log))->toBeFalse()
        ->and(AuditLogResource::canDelete($log))->toBeFalse()
        ->and(collect(Route::getRoutes())->map->uri()->filter(fn ($uri) => str_starts_with($uri, 'admin/audit-logs'))->values()->all())
        ->toBe(['admin/audit-logs']);

    Livewire::test(ManageAuditLogs::class)
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($log))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($log));
});

it('résume une ligne du journal en clair', function () {
    $updated = new AuditLog(['before' => ['value' => 8], 'after' => ['key' => 'duel.seconds', 'value' => 10]]);
    $created = new AuditLog(['after' => ['email' => 'a@example.test', 'maintenance' => false]]);

    expect($updated->summary())->toBe('réglage : duel.seconds · valeur : 8 → 10')
        ->and($created->summary())->toBe('adresse électronique : a@example.test · maintenance : non');
});

it('garde le statut du compte dans le résumé d\'une suspension', function () {
    $member = AdminUser::factory()->create(['email' => 'membre@example.test']);
    $member->update(['status' => AdminStatus::Suspended]);

    expect(AuditLog::where('action', 'admin_user.updated')->sole()->summary())
        ->toBe('adresse électronique : membre@example.test · statut : actif → suspendu');
});
