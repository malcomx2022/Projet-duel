<?php

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Filament\Auth\EditProfile;
use App\Filament\Resources\AdminUsers\Pages\ManageAdminUsers;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Sponsor;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

// Lot 3, groupe A : socle de l'administration de base (docs/plans/lot-3.md).

function testSeason(): Season
{
    return Season::forceCreate(['name' => 'Test', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-31']);
}

// Membre actif, second facteur activé, mot de passe encore provisoire.
function newcomer(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->temporaryPassword()->create();
}

// --- A1 : migrations ---

it('ajoute la table et les colonnes du lot 3', function () {
    expect(Schema::hasColumns('season_standings', ['season_id', 'player_id', 'rank', 'elo', 'city']))->toBeTrue()
        ->and(Schema::hasColumn('admin_users', 'password_changed_at'))->toBeTrue()
        ->and(Schema::hasColumn('question_reports', 'handled_at'))->toBeTrue();
});

it('indexe les clés étrangères relevées à la relecture du lot 2', function (string $table, string $column) {
    expect(collect(Schema::getIndexes($table))->contains(fn (array $index) => $index['columns'] === [$column]))->toBeTrue();
})->with([
    ['duel_questions', 'question_id'],
    ['duel_answers', 'player_id'],
]);

it('ne classe pas deux fois un joueur dans la même saison', function () {
    $row = ['season_id' => testSeason()->id, 'player_id' => Player::factory()->create()->id, 'rank' => 1, 'elo' => 1300, 'city' => 'Ouidah'];
    DB::table('season_standings')->insert($row);

    expect(fn () => DB::table('season_standings')->insert($row))->toThrow(QueryException::class);
});

// --- A2 : mot de passe provisoire ---

it('renvoie un membre au mot de passe provisoire vers son profil', function (string $path) {
    $this->actingAs(newcomer(), 'admin')
        ->get($path)
        ->assertRedirect(Filament::getPanel('admin')->getProfileUrl());
})->with(['/admin', '/admin/admin-users', '/admin/audit-logs', '/admin/settings']);

it('le renvoie quel que soit son rôle', function (AdminRole $role) {
    $this->actingAs(newcomer($role), 'admin')
        ->get('/admin')
        ->assertRedirect(Filament::getPanel('admin')->getProfileUrl());
})->with(AdminRole::cases());

it('lui laisse ouvrir son profil pour changer de mot de passe', function () {
    $this->actingAs(newcomer(), 'admin')
        ->get(Filament::getPanel('admin')->getProfileUrl())
        ->assertOk();
});

it('ouvre le panneau une fois le mot de passe changé par le membre lui-même', function () {
    $this->actingAs($member = newcomer(), 'admin');

    $member->update(['password' => 'un-nouveau-mot-de-passe']);

    expect($member->refresh()->password_changed_at)->not->toBeNull();
    $this->get('/admin')->assertOk();
});

it('ne lève pas l\'obligation quand le membre ne change que son nom', function () {
    $this->actingAs($member = newcomer(), 'admin');

    $member->update(['name' => 'Autre nom']);

    expect($member->refresh()->password_changed_at)->toBeNull();
});

it('garde provisoire le mot de passe attribué à l\'activation', function () {
    $this->actingAs(AdminUser::factory()->withTwoFactor()->create(), 'admin');
    $invited = AdminUser::factory()->status(AdminStatus::Invited)->create();

    Livewire::test(ManageAdminUsers::class)->callAction(TestAction::make('activate')->table($invited));

    expect($invited->refresh()->status)->toBe(AdminStatus::Active)
        ->and($invited->password_changed_at)->toBeNull();
});

it('ne demande rien au compte créé par la commande, qui a choisi son mot de passe', function () {
    $this->artisan('admin:create', ['email' => 'chef@example.test'])
        ->expectsQuestion('Mot de passe (12 caractères au moins)', 'un-mot-de-passe-long')
        ->expectsQuestion('Confirmer le mot de passe', 'un-mot-de-passe-long')
        ->assertSuccessful();

    expect(AdminUser::sole()->password_changed_at)->not->toBeNull();
});

it('refuse de reprendre le mot de passe provisoire comme nouveau mot de passe', function () {
    // Sinon l'obligation se lèverait sans rien changer, et l'administrateur qui a activé le compte connaîtrait toujours le mot de passe.
    $this->actingAs($member = newcomer(), 'admin');
    $same = ['password' => 'mot-de-passe-de-test', 'passwordConfirmation' => 'mot-de-passe-de-test', 'currentPassword' => 'mot-de-passe-de-test'];

    Livewire::test(EditProfile::class)->fillForm($same)->call('save')->assertHasFormErrors(['password']);
    expect($member->refresh()->password_changed_at)->toBeNull();

    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'un-autre-mot-de-passe', 'passwordConfirmation' => 'un-autre-mot-de-passe', 'currentPassword' => 'mot-de-passe-de-test'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($member->refresh()->password_changed_at)->not->toBeNull();
});

it('laisse ouverte l\'activation du second facteur à un membre tout juste activé', function () {
    // Il n'a ni mot de passe définitif ni second facteur : il doit pouvoir activer le second.
    $this->actingAs(AdminUser::factory()->temporaryPassword()->create(), 'admin')
        ->get(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl())
        ->assertOk();
});

it('ferme les modules du lot à un membre au mot de passe provisoire', function () {
    $this->actingAs(newcomer(), 'admin');

    foreach (['questions', 'reports', 'seasons', 'players', 'duels', 'sponsors', 'rewards', 'payments'] as $module) {
        $this->get("/admin/{$module}")->assertRedirect(Filament::getPanel('admin')->getProfileUrl());
    }
});

// --- A3 : matrice des droits (docs/plans/lot-3.md, « Droits par rôle ») ---

$matrix = [
    'dashboard' => ['admin', 'validator', 'sales', 'support'],
    'questions' => ['admin', 'validator'],
    'reports' => ['admin', 'validator', 'support'],
    'seasons' => ['admin', 'sales'],
    'players' => ['admin', 'support'],
    'duels' => ['admin', 'support'],
    'sponsors' => ['admin', 'sales'],
    'rewards' => ['admin', 'sales'],
    'payments' => ['admin', 'sales', 'support'],
    'settings' => ['admin'],
];

it('ouvre chaque module aux seuls rôles prévus', function (string $module, AdminRole $role) use ($matrix) {
    expect($role->allows($module))->toBe(in_array($role->value, $matrix[$module], true));
})->with(array_keys($matrix))->with(AdminRole::cases());

// --- A4 : audit des modèles du lot ---

it('trace la création, la modification et la suppression', function (Closure $make, string $type, array $change) {
    $model = $make();
    $model->forceFill($change)->save();
    $model->delete();

    foreach (['created', 'updated', 'deleted'] as $event) {
        expect(AuditLog::where('action', "{$type}.{$event}")->where('subject_id', (string) $model->getKey())->count())
            ->toBe(1, "{$type}.{$event}");
    }
})->with([
    'question' => [fn () => Question::factory()->create(), 'question', ['source' => 'Autre source']],
    'texte de question' => [fn () => QuestionTranslation::factory()->create(), 'question_translation', ['prompt' => 'Autre énoncé ?']],
    'saison' => [fn () => testSeason(), 'season', ['status' => 'scheduled']],
    'sponsor' => [fn () => Sponsor::create(['name' => 'Marque', 'tier' => 'gold']), 'sponsor', ['status' => 'signed']],
    'lot' => [fn () => Reward::create(['label' => 'Téléphone', 'season_id' => testSeason()->id]), 'reward', ['status' => 'assigned']],
]);

it('nomme la ligne modifiée dans le journal', function () {
    // refresh : le statut « prospect » est une valeur par défaut de la base, absente du modèle juste créé
    $sponsor = Sponsor::create(['name' => 'Marque', 'tier' => 'gold'])->refresh();
    $sponsor->update(['status' => 'paid']);

    $log = AuditLog::where('action', 'sponsor.updated')->sole();
    expect($log->before)->toBe(['status' => 'prospect'])
        ->and($log->after)->toBe(['name' => 'Marque', 'status' => 'paid']);
});
