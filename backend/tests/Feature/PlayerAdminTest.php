<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Players\Pages\ManagePlayers;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Duel;
use App\Models\Player;
use App\Services\Leaderboards;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

// Lot 3, groupe E : module « Joueurs » de l'administration (docs/plans/lot-3.md).
// « Ses parties ne sont plus servies » est déjà couvert au lot 2 : DuelMatchTest, « la partie d'un joueur suspendu ».

function plMember(AdminRole $role = AdminRole::Support): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

function plPlayer(array $attributes = []): Player
{
    return Player::factory()->create($attributes)->refresh();
}

// Pseudos du classement du jeu, vus par un autre joueur.
function plRanking(): array
{
    return array_column(app(Leaderboards::class)->players(plPlayer(['nickname' => 'Spectateur', 'elo' => 1000]))['data'], 'nickname');
}

// --- Droits ---

it('ouvre le module au support et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(plMember($role), 'admin')->get('/admin/players')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Support, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Sales, 403],
]);

// --- E1 : liste et fiche en lecture seule ---

it('affiche les colonnes et les libellés de la démo', function () {
    plPlayer(['nickname' => 'Koffi_229', 'city' => 'Ouidah', 'elo' => 982, 'phone_verified_at' => now(), 'created_at' => '2026-12-28 10:00:00']);
    plPlayer(['nickname' => 'Adjoa.B', 'city' => 'Porto-Novo', 'status' => 'suspended']);
    plPlayer(['nickname' => 'Equipe_1', 'is_staff' => true]);

    $this->actingAs(plMember(), 'admin')
        ->get('/admin/players')
        ->assertSeeInOrder(['Joueurs', 'Pseudo', 'Ville', 'Niveau', 'Duels', 'Tél. vérifié', 'Inscrit le', 'Statut'])
        ->assertSee(['Koffi_229', 'Ouidah', '982', '28/12/2026', 'Adjoa.B', 'Porto-Novo', 'Actif', 'Suspendu', 'Compte de l\'équipe']);
});

it('compte les duels joués, pas les parties rejouées par d\'autres ni le défi du jour', function () {
    $this->actingAs(plMember(), 'admin');
    $player = plPlayer();
    $other = plPlayer();

    Duel::factory()->create(['player_a_id' => $player->id, 'state' => 'finished']);                                  // lancé par lui
    Duel::factory()->create(['player_a_id' => $other->id, 'player_b_id' => $player->id, 'state' => 'finished']);     // adversaire en direct
    Duel::factory()->create(['player_a_id' => $other->id, 'player_b_id' => $player->id, 'mode' => 'async', 'state' => 'finished']); // sa partie rejouée
    Duel::factory()->daily()->create(['player_a_id' => $player->id, 'state' => 'finished']);                         // défi du jour
    Duel::factory()->create(['player_a_id' => $player->id, 'mode' => 'tournament', 'state' => 'finished']);          // partie de tournoi
    Duel::factory()->create(['player_a_id' => $player->id, 'state' => 'playing']);                                   // pas fini

    $row = Livewire::test(ManagePlayers::class)->instance()->getTableRecords()->firstWhere('id', $player->id);

    expect((int) $row->duels_count)->toBe(2);
});

it('cherche par pseudo et filtre par statut', function () {
    $this->actingAs(plMember(), 'admin');
    $active = plPlayer(['nickname' => 'Koffi_229']);
    $suspended = plPlayer(['nickname' => 'Adjoa.B', 'status' => 'suspended']);

    Livewire::test(ManagePlayers::class)
        ->searchTable('Koffi')
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$suspended])
        ->searchTable('')
        ->filterTable('status', 'suspended')
        ->assertCanSeeTableRecords([$suspended])
        ->assertCanNotSeeTableRecords([$active]);
});

it('ne laisse rien modifier d\'un joueur : ni création, ni modification, ni suppression', function (AdminRole $role) {
    $this->actingAs($member = plMember($role), 'admin');
    $player = plPlayer();

    Livewire::test(ManagePlayers::class)
        ->assertActionExists(TestAction::make('view')->table($player))
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($player))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($player));

    expect($member->can('update', $player))->toBeFalse()
        ->and($member->can('create', Player::class))->toBeFalse()
        ->and($member->can('delete', $player))->toBeFalse();
})->with([AdminRole::Support, AdminRole::Admin]);

// --- E2 : Suspendre, Réactiver ---

it('suspend un joueur : déconnecté, hors classement, tracé', function () {
    $this->actingAs($member = plMember(), 'admin');
    $player = plPlayer(['nickname' => 'Koffi_229', 'elo' => 1482]);
    $token = $player->createToken('jeu')->plainTextToken;
    expect(plRanking())->toContain('Koffi_229'); // met le classement en cache

    Livewire::test(ManagePlayers::class)
        ->callAction(TestAction::make('suspend')->table($player))
        ->assertNotified('Joueur suspendu');

    $log = AuditLog::where('action', 'player.suspended')->sole();
    expect($player->refresh()->status)->toBe('suspended')
        ->and($player->tokens()->count())->toBe(0)
        ->and(plRanking())->not->toContain('Koffi_229')
        ->and($log->actor_id)->toBe((string) $member->id)
        ->and($log->subject_id)->toBe($player->id)
        ->and($log->before)->toBe(['status' => 'active'])
        ->and($log->after)->toEqual(['nickname' => 'Koffi_229', 'status' => 'suspended']); // jsonb range les clés à sa façon

    auth()->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

it('réactive un joueur, qui revient au classement sans retrouver ses jetons', function () {
    $this->actingAs(plMember(), 'admin');
    $player = plPlayer(['nickname' => 'Adjoa.B', 'status' => 'suspended']);

    Livewire::test(ManagePlayers::class)
        ->callAction(TestAction::make('reactivate')->table($player))
        ->assertNotified('Joueur réactivé');

    expect($player->refresh()->status)->toBe('active')
        ->and($player->tokens()->count())->toBe(0)
        ->and(plRanking())->toContain('Adjoa.B')
        ->and(AuditLog::where('action', 'player.active')->sole()->before)->toBe(['status' => 'suspended']);
});

it('ne propose que l\'action du statut', function () {
    $this->actingAs(plMember(), 'admin');
    $active = plPlayer();
    $suspended = plPlayer(['status' => 'suspended']);

    Livewire::test(ManagePlayers::class)
        ->assertActionVisible(TestAction::make('suspend')->table($active))
        ->assertActionHidden(TestAction::make('reactivate')->table($active))
        ->assertActionHidden(TestAction::make('suspend')->table($suspended))
        ->assertActionVisible(TestAction::make('reactivate')->table($suspended));
});

// --- E3 : compte de l'équipe ---

it('marque puis démarque un compte de l\'équipe, comme la commande players:staff', function () {
    $this->actingAs(plMember(AdminRole::Admin), 'admin');
    $player = plPlayer(['nickname' => 'Equipe_1', 'elo' => 1400]);
    expect(plRanking())->toContain('Equipe_1');

    Livewire::test(ManagePlayers::class)->callAction(TestAction::make('staff')->table($player))->assertNotified();
    expect($player->refresh()->is_staff)->toBeTrue()
        ->and(plRanking())->not->toContain('Equipe_1');

    Livewire::test(ManagePlayers::class)->callAction(TestAction::make('staff')->table($player));
    expect($player->refresh()->is_staff)->toBeFalse()
        ->and(plRanking())->toContain('Equipe_1')
        ->and(AuditLog::where('action', 'player.staff_changed')->where('subject_id', $player->id)->count())->toBe(2);
});

it('réserve la marque d\'équipe à l\'administrateur', function () {
    $this->actingAs(plMember(AdminRole::Support), 'admin');
    $player = plPlayer();

    Livewire::test(ManagePlayers::class)->assertActionHidden(TestAction::make('staff')->table($player));
});
