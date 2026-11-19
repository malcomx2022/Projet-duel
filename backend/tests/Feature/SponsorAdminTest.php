<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Season;
use App\Models\Sponsor;
use App\Services\Sponsors;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

// Lot 3, groupe G : module « Sponsors » de l'administration (docs/plans/lot-3.md).

function spMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

function spSponsor(string $status = 'prospect', array $attributes = []): Sponsor
{
    return Sponsor::create($attributes + ['name' => 'Sponsor exemple A', 'tier' => 'gold', 'amount' => 750000, 'status' => $status])->refresh();
}

function spData(array $overrides = []): array
{
    return $overrides + ['name' => 'Sponsor exemple B', 'sector' => 'Hôtellerie', 'tier' => 'silver', 'amount' => 300000, 'season_id' => null, 'contact' => 'contact-b@example.com'];
}

// --- Droits ---

it('ouvre le module au commercial et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(spMember($role), 'admin')->get('/admin/sponsors')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

// --- G1 : liste et formulaire ---

it('affiche les colonnes et les libellés de la démo', function () {
    $season = Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17']);
    spSponsor('signed', ['sector' => 'Télécoms', 'season_id' => $season->id]);
    spSponsor('paid', ['name' => 'Sponsor exemple B', 'tier' => 'silver', 'amount' => 300000]);
    spSponsor('prospect', ['name' => 'Sponsor exemple D', 'tier' => 'bronze', 'amount' => 100000]);

    $this->actingAs(spMember(), 'admin')
        ->get('/admin/sponsors')
        ->assertSeeInOrder(['Sponsors', 'Nouveau sponsor', 'Sponsor', 'Secteur', 'Formule', 'Montant', 'Saison', 'Statut'])
        ->assertSee([
            'Sponsor exemple A', 'Télécoms', 'Or', 'Argent', 'Bronze', '750 000 FCFA', '300 000 FCFA', 'Vodun',
            'Prospect', 'Signé', 'Payé', 'Marquer signé', 'Marquer payé',
        ]);
});

it('crée un sponsor au statut Prospect, montant entier en XOF', function () {
    $this->actingAs(spMember(), 'admin');
    $season = Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17']);

    Livewire::test(ManageSponsors::class)->callAction('create', spData(['season_id' => $season->id]))->assertHasNoActionErrors();

    expect(Sponsor::sole()->refresh()->only(['name', 'sector', 'tier', 'amount', 'currency', 'season_id', 'contact', 'status']))->toBe([
        'name' => 'Sponsor exemple B', 'sector' => 'Hôtellerie', 'tier' => 'silver', 'amount' => 300000, 'currency' => 'XOF',
        'season_id' => $season->id, 'contact' => 'contact-b@example.com', 'status' => 'prospect',
    ]);
});

it('refuse un sponsor invalide', function (array $overrides, string $field) {
    $this->actingAs(spMember(), 'admin');

    Livewire::test(ManageSponsors::class)->callAction('create', spData($overrides))->assertHasActionErrors([$field]);

    expect(Sponsor::count())->toBe(0);
})->with([
    'nom absent' => [['name' => ''], 'name'],
    'formule inconnue' => [['tier' => 'platine'], 'tier'],
    'formule absente' => [['tier' => null], 'tier'],
    'montant négatif' => [['amount' => -1], 'amount'],
    'montant à décimales' => [['amount' => '1500.50'], 'amount'],
    'montant absent' => [['amount' => null], 'amount'],
    'saison inconnue' => [['season_id' => 999], 'season_id'],
]);

it('modifie un sponsor sans toucher à son statut', function () {
    $this->actingAs(spMember(), 'admin');
    $sponsor = spSponsor('signed');

    Livewire::test(ManageSponsors::class)
        ->callAction(TestAction::make('edit')->table($sponsor), ['amount' => 800000, 'tier' => 'gold'])
        ->assertHasNoActionErrors();

    expect($sponsor->refresh()->amount)->toBe(800000)->and($sponsor->status)->toBe('signed');
});

// --- Statuts ---

it('marque un prospect signé, puis payé, et le trace', function () {
    $this->actingAs($member = spMember(), 'admin');
    $sponsor = spSponsor();

    Livewire::test(ManageSponsors::class)->callAction(TestAction::make('sign')->table($sponsor))->assertNotified('Sponsor marqué signé');
    expect($sponsor->refresh()->status)->toBe('signed');

    Livewire::test(ManageSponsors::class)->callAction(TestAction::make('pay')->table($sponsor))->assertNotified('Sponsor marqué payé');
    expect($sponsor->refresh()->status)->toBe('paid');

    $logs = AuditLog::where('action', 'sponsor.updated')->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs[1]->actor_id)->toBe((string) $member->id)
        ->and($logs[1]->before)->toBe(['status' => 'signed'])
        ->and($logs[1]->after)->toEqual(['name' => 'Sponsor exemple A', 'status' => 'paid']);
});

it('ne propose que l\'action du statut, et jamais de suppression', function (string $status, array $visible) {
    $this->actingAs(spMember(), 'admin');
    $sponsor = spSponsor($status);
    $page = Livewire::test(ManageSponsors::class);

    foreach (['sign', 'pay'] as $action) {
        in_array($action, $visible, true)
            ? $page->assertActionVisible(TestAction::make($action)->table($sponsor))
            : $page->assertActionHidden(TestAction::make($action)->table($sponsor));
    }

    $page->assertActionVisible(TestAction::make('edit')->table($sponsor))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($sponsor));
})->with([
    'Prospect' => ['prospect', ['sign']],
    'Signé' => ['signed', ['pay']],
    'Payé' => ['paid', []],
]);

// --- Corrections de la relecture ---

it('n\'écrit jamais le contact d\'un sponsor en clair au journal', function () {
    $this->actingAs(spMember(), 'admin');

    Livewire::test(ManageSponsors::class)->callAction('create', spData())->assertHasNoActionErrors();
    $sponsor = Sponsor::sole();
    Livewire::test(ManageSponsors::class)->callAction(TestAction::make('edit')->table($sponsor), ['contact' => 'autre@example.com']);

    $logs = AuditLog::where('subject_type', 'sponsor')->get();
    expect($sponsor->refresh()->contact)->toBe('autre@example.com')
        ->and($logs)->toHaveCount(2)
        ->and($logs->pluck('after.contact')->all())->toBe(['***', '***']) // le journal note que le contact a changé
        ->and($logs->toJson())->not->toContain('example.com');
});

it('refuse une étape quand le sponsor a changé de statut entre-temps', function (string $status, string $step) {
    $sponsor = spSponsor($status);

    expect(fn () => app(Sponsors::class)->{$step}($sponsor))->toThrow(DomainException::class);
    expect($sponsor->refresh()->status)->toBe($status);
})->with([
    'signer un sponsor déjà signé' => ['signed', 'sign'],
    'signer un sponsor payé' => ['paid', 'sign'],
    'encaisser un prospect' => ['prospect', 'markPaid'],
    'encaisser deux fois' => ['paid', 'markPaid'],
]);

it('filtre par statut', function () {
    $this->actingAs(spMember(), 'admin');
    $prospect = spSponsor();
    $paid = spSponsor('paid', ['name' => 'Sponsor exemple B']);

    Livewire::test(ManageSponsors::class)
        ->filterTable('status', 'paid')
        ->assertCanSeeTableRecords([$paid])
        ->assertCanNotSeeTableRecords([$prospect]);
});
