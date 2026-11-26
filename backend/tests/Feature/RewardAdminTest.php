<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Rewards\Pages\ManageRewards;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Sponsor;
use App\Services\Rewards;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Lot 3, groupe H : module « Lots » de l'administration (docs/plans/lot-3.md).
// La vérification du téléphone arrive au lot 4 : ici, les joueurs de test sont créés déjà vérifiés.
// Un lot ne s'attribue que sur une saison close, d'après son classement figé (correction de la relecture).

function rwMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

function rwSeason(string $status = 'closed', string $name = 'Vodun', string $from = '2026-12-28', string $to = '2027-01-17'): Season
{
    return Season::forceCreate(['name' => $name, 'starts_on' => $from, 'ends_on' => $to, 'status' => $status])->refresh();
}

function rwReward(?Season $season = null, array $attributes = []): Reward
{
    return Reward::create($attributes + ['label' => 'Nuit d\'hôtel à Ouidah pour deux', 'season_id' => ($season ?? rwSeason())->id, 'condition' => '1er'])->refresh();
}

// Joueur actif au téléphone vérifié, sauf mention contraire. Son niveau vaut 1200 : la saison est close.
function rwPlayer(string $nickname, array $attributes = []): Player
{
    static $number = 0;

    return Player::factory()->create($attributes + [
        'nickname' => $nickname, 'phone' => '+2290100000'.str_pad((string) ++$number, 2, '0', STR_PAD_LEFT), 'phone_verified_at' => now(),
    ])->refresh();
}

// Classement figé de la saison : les joueurs dans l'ordre, du premier au dernier.
function rwStandings(Season $season, Player ...$players): void
{
    foreach ($players as $index => $player) {
        DB::table('season_standings')->insert([
            'season_id' => $season->id, 'player_id' => $player->id, 'rank' => $index + 1, 'elo' => 1600 - 10 * $index, 'city' => 'Ouidah',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

function rwAssign(Reward $reward)
{
    return Livewire::test(ManageRewards::class)->callAction(TestAction::make('assign')->table($reward));
}

// --- Droits ---

it('ouvre le module au commercial et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(rwMember($role), 'admin')->get('/admin/rewards')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

// --- H1 : liste, formulaire, Marquer remis ---

it('affiche les colonnes et les libellés de la démo', function () {
    $season = rwSeason();
    $sponsor = Sponsor::create(['name' => 'Sponsor exemple B', 'tier' => 'silver']);
    rwReward($season, ['sponsor_id' => $sponsor->id]);
    rwReward($season, ['label' => 'Parcours Ouidah offert', 'condition' => 'Tournoi du samedi', 'winner_id' => rwPlayer('Adjoa.B')->id, 'status' => 'assigned']);
    rwReward($season, ['label' => 'Repas pour deux', 'condition' => 'Défi du jour', 'winner_id' => rwPlayer('Mahugnon')->id, 'status' => 'delivered']);

    $this->actingAs(rwMember(), 'admin')
        ->get('/admin/rewards')
        ->assertSeeInOrder(['Lots', 'Nouveau lot', 'Lot', 'Saison', 'Offert par', 'Condition', 'Gagnant', 'Statut'])
        ->assertSee([
            'Vodun', 'Sponsor exemple B', 'Duel Bénin', '1er', 'Tournoi du samedi', 'Adjoa.B', 'Mahugnon',
            'À attribuer', 'Attribué', 'Remis', 'Attribuer au 1er', 'Marquer remis',
        ]);
});

it('crée un lot au statut À attribuer', function () {
    $this->actingAs(rwMember(), 'admin');
    $season = rwSeason('active');

    Livewire::test(ManageRewards::class)
        ->callAction('create', ['label' => 'Crédit téléphonique 10 000 FCFA', 'season_id' => $season->id, 'sponsor_id' => null, 'condition' => '2e au 5e'])
        ->assertHasNoActionErrors();

    expect(Reward::sole()->refresh()->only(['label', 'season_id', 'sponsor_id', 'condition', 'winner_id', 'status']))->toBe([
        'label' => 'Crédit téléphonique 10 000 FCFA', 'season_id' => $season->id, 'sponsor_id' => null, 'condition' => '2e au 5e',
        'winner_id' => null, 'status' => 'to_assign',
    ]);
});

it('refuse un lot invalide', function (array $overrides, string $field) {
    $this->actingAs(rwMember(), 'admin');
    $season = rwSeason();

    Livewire::test(ManageRewards::class)
        ->callAction('create', $overrides + ['label' => 'Lot', 'season_id' => $season->id, 'sponsor_id' => null, 'condition' => null])
        ->assertHasActionErrors([$field]);

    expect(Reward::count())->toBe(0);
})->with([
    'libellé absent' => [['label' => ''], 'label'],
    'saison absente' => [['season_id' => null], 'season_id'],
    'saison inconnue' => [['season_id' => 999], 'season_id'],
    'sponsor inconnu' => [['sponsor_id' => 999], 'sponsor_id'],
]);

it('ne propose que les actions du statut et du rôle, et jamais de suppression', function (AdminRole $role, string $status, array $visible) {
    $this->actingAs(rwMember($role), 'admin');
    $reward = rwReward(attributes: ['status' => $status]);
    $page = Livewire::test(ManageRewards::class);

    foreach (['edit', 'assign', 'deliver', 'unassign'] as $action) {
        in_array($action, $visible, true)
            ? $page->assertActionVisible(TestAction::make($action)->table($reward))
            : $page->assertActionHidden(TestAction::make($action)->table($reward));
    }

    $page->assertActionDoesNotExist(TestAction::make('delete')->table($reward));
})->with([
    'commercial, À attribuer' => [AdminRole::Sales, 'to_assign', ['edit', 'assign']],
    'commercial, Attribué' => [AdminRole::Sales, 'assigned', ['deliver']],
    'commercial, Remis' => [AdminRole::Sales, 'delivered', []],
    // Reprendre un lot à son gagnant : l'administrateur seul, tant que le lot n'est pas remis
    'administrateur, Attribué' => [AdminRole::Admin, 'assigned', ['deliver', 'unassign']],
    'administrateur, Remis' => [AdminRole::Admin, 'delivered', []],
]);

it('marque remis un lot attribué, et le trace', function () {
    $this->actingAs($member = rwMember(), 'admin');
    $reward = rwReward(attributes: ['winner_id' => rwPlayer('Koffi_229')->id, 'status' => 'assigned']);

    Livewire::test(ManageRewards::class)->callAction(TestAction::make('deliver')->table($reward))->assertNotified('Lot marqué remis');

    $log = AuditLog::where('action', 'reward.updated')->sole();
    expect($reward->refresh()->status)->toBe('delivered')
        ->and($log->actor_id)->toBe((string) $member->id)
        ->and($log->before)->toBe(['status' => 'assigned']);
});

// --- H2 : « Attribuer au 1er » ---

it('attribue le lot au mieux placé du classement figé dont le téléphone est vérifié', function () {
    $this->actingAs($member = rwMember(), 'admin');
    $season = rwSeason();
    $reward = rwReward($season);
    rwStandings(
        $season,
        rwPlayer('Sans_Tel', ['phone' => null, 'phone_verified_at' => null]),
        rwPlayer('Non_Verifie', ['phone_verified_at' => null]),
        rwPlayer('Suspendu', ['status' => 'suspended']),
        rwPlayer('Equipe_1', ['is_staff' => true]),
        $gone = rwPlayer('Parti'),
        $first = rwPlayer('Koffi_229'),
        rwPlayer('Adjoa.B'),
    );
    $gone->delete();
    rwPlayer('Arrive_Apres', ['elo' => 1900]); // inscrit après la clôture : absent du classement figé

    rwAssign($reward)->assertNotified('Lot attribué à Koffi_229, premier joueur au téléphone vérifié.');

    $log = AuditLog::where('action', 'reward.assigned')->sole();
    expect($reward->refresh()->winner_id)->toBe($first->id)
        ->and($reward->status)->toBe('assigned')
        ->and($log->actor_id)->toBe((string) $member->id)
        // Le journal dit pourquoi ce joueur : son rang et son niveau au classement figé.
        ->and($log->after)->toEqual([
            'label' => $reward->label, 'status' => 'assigned', 'winner_id' => $first->id, 'nickname' => 'Koffi_229', 'rank' => 6, 'elo' => 1550,
        ])
        ->and(AuditLog::where('action', 'reward.updated')->count())->toBe(0); // une seule ligne, pas deux
});

it('n\'attribue pas un lot tant que sa saison n\'est pas close', function (string $status) {
    $this->actingAs(rwMember(), 'admin');
    $season = rwSeason($status);
    $reward = rwReward($season);
    rwStandings($season, rwPlayer('Koffi_229'));

    rwAssign($reward)->assertNotified("Ce lot s'attribuera une fois sa saison close, d'après le classement figé.");

    expect($reward->refresh()->winner_id)->toBeNull()->and($reward->status)->toBe('to_assign');
})->with(['draft', 'scheduled', 'active']);

it('ne donne qu\'un lot par numéro et par saison', function () {
    $this->actingAs(rwMember(), 'admin');
    $season = rwSeason();
    // Depuis le lot 4, un numéro vérifié appartient à un seul compte (index unique) : deux comptes ne peuvent plus
    // partager un numéro vérifié. Reste le cas du même joueur, qui ne gagne pas deux lots dans la saison.
    $first = rwPlayer('Koffi_229');
    $second = rwPlayer('Adjoa.B');
    rwStandings($season, $first, $second);

    rwAssign($one = rwReward($season));
    rwAssign($two = rwReward($season, ['label' => 'Crédit téléphonique']));

    expect($one->refresh()->winner_id)->toBe($first->id)
        ->and($two->refresh()->winner_id)->toBe($second->id)
        ->and(Reward::where('winner_id', $first->id)->count())->toBe(1);
});

it('laisse le même numéro gagner dans une autre saison', function () {
    $this->actingAs(rwMember(), 'admin');
    $first = rwPlayer('Koffi_229');
    rwReward(rwSeason(name: 'Automne', from: '2026-10-01', to: '2026-10-31'), ['winner_id' => $first->id, 'status' => 'delivered']);
    $season = rwSeason();
    rwStandings($season, $first, rwPlayer('Adjoa.B'));

    rwAssign($reward = rwReward($season));

    expect($reward->refresh()->winner_id)->toBe($first->id);
});

it('n\'attribue rien quand aucun joueur n\'est éligible', function () {
    $this->actingAs(rwMember(), 'admin');
    $season = rwSeason();
    $reward = rwReward($season);
    rwStandings($season, rwPlayer('Non_Verifie', ['phone_verified_at' => null]));

    rwAssign($reward)->assertNotified('Aucun joueur actif au téléphone vérifié.');

    expect($reward->refresh()->winner_id)->toBeNull()
        ->and($reward->status)->toBe('to_assign')
        ->and(AuditLog::where('action', 'reward.assigned')->count())->toBe(0);
});

it('reprend un lot à son gagnant, qui peut alors être réattribué', function () {
    $this->actingAs($admin = rwMember(AdminRole::Admin), 'admin');
    $season = rwSeason();
    rwStandings($season, $cheater = rwPlayer('Turbo_Quiz'), $next = rwPlayer('Koffi_229'));
    rwAssign($reward = rwReward($season));
    expect($reward->refresh()->winner_id)->toBe($cheater->id);

    // Le premier est convaincu de triche après coup : suspendu, son lot repris, puis réattribué.
    $cheater->forceFill(['status' => 'suspended'])->save();
    Livewire::test(ManageRewards::class)->callAction(TestAction::make('unassign')->table($reward))->assertNotified('Attribution retirée');

    $log = AuditLog::where('action', 'reward.unassigned')->sole();
    expect($reward->refresh()->winner_id)->toBeNull()
        ->and($reward->status)->toBe('to_assign')
        ->and($log->actor_id)->toBe((string) $admin->id)
        ->and($log->before)->toEqual(['status' => 'assigned', 'winner_id' => $cheater->id]);

    rwAssign($reward);
    expect($reward->refresh()->winner_id)->toBe($next->id);
});

it('refuse une étape quand le lot a changé de statut entre-temps', function (string $status, string $step) {
    $reward = rwReward(attributes: ['status' => $status]);

    expect(fn () => app(Rewards::class)->{$step}($reward))->toThrow(DomainException::class);
    expect($reward->refresh()->status)->toBe($status);
})->with([
    'attribuer un lot déjà attribué' => ['assigned', 'assignToFirst'],
    'remettre un lot non attribué' => ['to_assign', 'deliver'],
    'remettre un lot déjà remis' => ['delivered', 'deliver'],
    'reprendre un lot déjà remis' => ['delivered', 'unassign'],
]);

it('ne laisse plus modifier un lot attribué', function () {
    $member = rwMember();
    $reward = rwReward(attributes: ['status' => 'assigned']);

    expect($member->can('update', $reward))->toBeFalse()
        ->and($member->can('assign', $reward))->toBeFalse();
});
