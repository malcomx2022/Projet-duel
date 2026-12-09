<?php

use App\Enums\AdminRole;
use App\Filament\Resources\AuditLogs\Pages\ManageAuditLogs;
use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Filament\Resources\Rewards\Pages\ManageRewards;
use App\Filament\Resources\Trails\Pages\ManageTrails;
use App\Models\AdminUser;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Trail;
use App\Services\ApiKeys;
use App\Services\Coupons;
use App\Services\Players;
use App\Services\Rewards;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

// Revue des écrans du 8 décembre 2026 : les défauts mineurs de l'administration corrigés. Les aides cpCoupon et
// mcMerchant sont dans CouponTest et MerchantTest.

function srAdmin(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

it('range le menu dans l\'ordre de la démo, sans égalité de rang', function () {
    $this->actingAs(srAdmin(), 'admin')->get('/admin')->assertOk()->assertSeeInOrder([
        'Tableau de bord', 'Rapports sponsors', 'Journal',
        'Questions', 'Import en lot', 'Traductions', 'Saisons', 'Tournois', 'Signalements',
        'Joueurs', 'Duels et anti-triche', 'Ligues', 'Notifications',
        'Sponsors', 'Commerçants et QR', 'Coupons', 'Lots', 'Parcours', 'Paiements',
        "Clés d'API", "Points d'accès", 'Webhooks', 'Intégrations', 'Journal des appels', 'État du système', 'Équipe et rôles', 'Réglages',
    ]);
});

it('n\'offre ni Suspendre ni Réactiver sur un coupon expiré', function () {
    $this->actingAs(srAdmin(AdminRole::Sales), 'admin');
    $expired = cpCoupon(['code' => 'VIEUX', 'expires_on' => now()->subDay()->toDateString()]);
    $active = cpCoupon(['code' => 'ACTIF']);

    Livewire::test(ManageCoupons::class)
        ->assertActionHidden(TestAction::make('suspend')->table($expired))
        ->assertActionHidden(TestAction::make('reactivate')->table($expired))
        ->assertActionVisible(TestAction::make('suspend')->table($active))
        ->assertActionHidden(TestAction::make('reactivate')->table($active));
});

it('refuse de suspendre un coupon qui a changé de statut entre-temps', function () {
    $coupon = cpCoupon();
    $coupon->forceFill(['status' => 'suspended'])->saveQuietly(); // un autre membre vient d'agir

    expect(fn () => app(Coupons::class)->move($coupon->fresh()->forceFill(['status' => 'active']), 'active', 'suspended'))
        ->toThrow(DomainException::class, 'Ce coupon a changé de statut entre-temps : rechargez la page.')
        ->and($coupon->refresh()->status)->toBe('suspended');
});

it('cherche dans le journal sur le libellé affiché et sur l\'auteur', function () {
    $author = srAdmin();
    $this->actingAs($author, 'admin');
    $author->update(['name' => 'Afiavi Membre']); // tracé : « admin_user.updated », par Afiavi Membre
    $byAuthor = AuditLog::where('action', 'admin_user.updated')->sole();
    $other = AuditLog::create(['actor_type' => 'system', 'action' => 'backup.requested']);

    Livewire::test(ManageAuditLogs::class)
        ->searchTable('Afiavi')->assertCanSeeTableRecords([$byAuthor])->assertCanNotSeeTableRecords([$other])
        ->searchTable(mb_strtolower(__('admin.audit.actions.admin_user.updated')))->assertCanSeeTableRecords([$byAuthor])->assertCanNotSeeTableRecords([$other]);
});

it('écrit le détail du journal en français', function () {
    expect((new AuditLog(['before' => ['status' => 'scheduled'], 'after' => ['status' => 'active']]))->summary())
        ->toBe('statut : programmé → actif');
});

it('garde le gagnant d\'un lot qui a supprimé son compte, sans plus pouvoir le marquer remis', function () {
    $season = Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'status' => 'closed']);
    $winner = Player::factory()->create(['nickname' => 'Gagnante']);
    $reward = Reward::create(['label' => 'Lot', 'season_id' => $season->id, 'winner_id' => $winner->id, 'status' => 'assigned']);
    app(Players::class)->deleteAccount($winner);

    $this->actingAs(srAdmin(AdminRole::Sales), 'admin');
    Livewire::test(ManageRewards::class)
        ->assertTableColumnStateSet('winner.nickname', Players::DELETED_NICKNAME, $reward)
        ->assertActionHidden(TestAction::make('deliver')->table($reward));

    // Reprendre le lot reste possible, pour l'administrateur seul (RewardPolicy::unassign).
    $this->actingAs(srAdmin(), 'admin');
    Livewire::test(ManageRewards::class)->assertActionVisible(TestAction::make('unassign')->table($reward));

    expect(fn () => app(Rewards::class)->deliver($reward))
        ->toThrow(DomainException::class, __('admin.rewards.winner_deleted'))
        ->and($reward->refresh()->status)->toBe('assigned');
});

it('remet « Dernier usage » à zéro quand on régénère une clé', function () {
    $key = ApiKey::factory()->create();
    $key->forceFill(['last_used_at' => now()])->save();

    app(ApiKeys::class)->regenerate($key);

    expect($key->refresh()->last_used_at)->toBeNull();
});

it('cherche un parcours par son nom', function () {
    $this->actingAs(srAdmin(AdminRole::Sales), 'admin');
    $found = Trail::factory()->create();
    $found->translations()->where('locale', 'fr')->update(['name' => 'Route des esclaves']);
    $other = Trail::factory()->create();

    Livewire::test(ManageTrails::class)->searchTable('esclaves')
        ->assertCanSeeTableRecords([$found])->assertCanNotSeeTableRecords([$other]);
});
