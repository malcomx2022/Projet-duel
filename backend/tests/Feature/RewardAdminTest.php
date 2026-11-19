<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Rewards\Pages\ManageRewards;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Sponsor;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Lot 3, groupe H : module « Lots » de l'administration (docs/plans/lot-3.md).
// La vérification du téléphone arrive au lot 4 : ici, les joueurs de test sont créés déjà vérifiés.

function rwMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

function rwSeason(string $status = 'active', string $name = 'Vodun', string $from = '2026-12-28', string $to = '2027-01-17'): Season
{
    return Season::forceCreate(['name' => $name, 'starts_on' => $from, 'ends_on' => $to, 'status' => $status])->refresh();
}

function rwReward(?Season $season = null, array $attributes = []): Reward
{
    return Reward::create($attributes + ['label' => 'Nuit d\'hôtel à Ouidah pour deux', 'season_id' => ($season ?? rwSeason())->id, 'condition' => '1er'])->refresh();
}

// Joueur actif au téléphone vérifié, sauf mention contraire.
function rwPlayer(string $nickname, int $elo, array $attributes = []): Player
{
    static $number = 0;

    return Player::factory()->create($attributes + [
        'nickname' => $nickname, 'elo' => $elo, 'phone' => '+2290100000'.str_pad((string) ++$number, 2, '0', STR_PAD_LEFT), 'phone_verified_at' => now(),
    ])->refresh();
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
    rwReward($season, ['label' => 'Parcours Ouidah offert', 'condition' => 'Tournoi du samedi', 'winner_id' => rwPlayer('Adjoa.B', 1455)->id, 'status' => 'assigned']);
    rwReward($season, ['label' => 'Repas pour deux', 'condition' => 'Défi du jour', 'winner_id' => rwPlayer('Mahugnon', 1300)->id, 'status' => 'delivered']);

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
    $season = rwSeason();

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

it('ne propose que les actions du statut, et jamais de suppression', function (string $status, array $visible) {
    $this->actingAs(rwMember(), 'admin');
    $reward = rwReward(attributes: ['status' => $status]);
    $page = Livewire::test(ManageRewards::class);

    foreach (['edit', 'assign', 'deliver'] as $action) {
        in_array($action, $visible, true)
            ? $page->assertActionVisible(TestAction::make($action)->table($reward))
            : $page->assertActionHidden(TestAction::make($action)->table($reward));
    }

    $page->assertActionDoesNotExist(TestAction::make('delete')->table($reward));
})->with([
    'À attribuer' => ['to_assign', ['edit', 'assign']],
    'Attribué' => ['assigned', ['deliver']],
    'Remis' => ['delivered', []],
]);

it('marque remis un lot attribué', function () {
    $this->actingAs(rwMember(), 'admin');
    $reward = rwReward(attributes: ['winner_id' => rwPlayer('Koffi_229', 1482)->id, 'status' => 'assigned']);

    Livewire::test(ManageRewards::class)->callAction(TestAction::make('deliver')->table($reward))->assertNotified('Lot marqué remis');

    expect($reward->refresh()->status)->toBe('delivered');
});

// --- H2 : « Attribuer au 1er » ---

it('attribue le lot au joueur actif le mieux classé dont le téléphone est vérifié', function () {
    $this->actingAs($member = rwMember(), 'admin');
    $reward = rwReward();
    rwPlayer('Sans_Tel', 1900, ['phone' => null, 'phone_verified_at' => null]);
    rwPlayer('Non_Verifie', 1850, ['phone_verified_at' => null]);
    rwPlayer('Suspendu', 1800, ['status' => 'suspended']);
    rwPlayer('Equipe_1', 1750, ['is_staff' => true]);
    rwPlayer('Parti', 1700)->delete();
    $first = rwPlayer('Koffi_229', 1482);
    rwPlayer('Adjoa.B', 1455);

    rwAssign($reward)->assertNotified('Lot attribué à Koffi_229, premier joueur au téléphone vérifié.');

    $log = AuditLog::where('action', 'reward.updated')->sole();
    expect($reward->refresh()->winner_id)->toBe($first->id)
        ->and($reward->status)->toBe('assigned')
        ->and($log->actor_id)->toBe((string) $member->id)
        ->and($log->after)->toMatchArray(['winner_id' => $first->id, 'status' => 'assigned']);
});

it('ne donne qu\'un lot par numéro et par saison', function () {
    $this->actingAs(rwMember(), 'admin');
    $season = rwSeason();
    $first = rwPlayer('Koffi_229', 1482);
    $sameNumber = rwPlayer('Koffi_bis', 1470, ['phone' => $first->phone]); // second compte, même téléphone
    $third = rwPlayer('Adjoa.B', 1455);

    rwAssign($one = rwReward($season));
    rwAssign($two = rwReward($season, ['label' => 'Crédit téléphonique']));

    expect($one->refresh()->winner_id)->toBe($first->id)
        ->and($two->refresh()->winner_id)->toBe($third->id)
        ->and(Reward::where('winner_id', $sameNumber->id)->exists())->toBeFalse();
});

it('laisse le même numéro gagner dans une autre saison', function () {
    $this->actingAs(rwMember(), 'admin');
    $first = rwPlayer('Koffi_229', 1482);
    rwPlayer('Adjoa.B', 1455);
    rwReward(rwSeason('closed', 'Automne', '2026-10-01', '2026-10-31'), ['winner_id' => $first->id, 'status' => 'delivered']);

    rwAssign($reward = rwReward());

    expect($reward->refresh()->winner_id)->toBe($first->id);
});

it('n\'attribue rien quand aucun joueur n\'est éligible', function () {
    $this->actingAs(rwMember(), 'admin');
    $reward = rwReward();
    rwPlayer('Non_Verifie', 1850, ['phone_verified_at' => null]);

    rwAssign($reward)->assertNotified('Aucun joueur actif au téléphone vérifié.');

    expect($reward->refresh()->winner_id)->toBeNull()
        ->and($reward->status)->toBe('to_assign')
        ->and(AuditLog::where('action', 'reward.updated')->count())->toBe(0);
});

it('suit le classement figé quand la saison est close', function () {
    $this->actingAs(rwMember(), 'admin');
    $season = rwSeason('closed');
    // Après la clôture, tous les niveaux valent 1200 : seul le classement figé dit qui était devant.
    $second = rwPlayer('Adjoa.B', 1200);
    $champion = rwPlayer('Koffi_229', 1200);
    $unverified = rwPlayer('Non_Verifie', 1200, ['phone_verified_at' => null]);
    rwPlayer('Arrive_Apres', 1900); // inscrit après la clôture : absent du classement figé

    foreach ([[$unverified, 1, 1600], [$champion, 2, 1482], [$second, 3, 1455]] as [$player, $rank, $elo]) {
        DB::table('season_standings')->insert([
            'season_id' => $season->id, 'player_id' => $player->id, 'rank' => $rank, 'elo' => $elo, 'city' => 'Ouidah', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    rwAssign($reward = rwReward($season));

    expect($reward->refresh()->winner_id)->toBe($champion->id);
});

it('ne laisse plus modifier un lot attribué', function () {
    $member = rwMember();
    $reward = rwReward(attributes: ['status' => 'assigned']);

    expect($member->can('update', $reward))->toBeFalse()
        ->and($member->can('assign', $reward))->toBeFalse();
});
