<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Payments\Pages\ManagePayments;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Player;
use App\Payments\FakeGateway;
use App\Services\Payments;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

// Lot 5, groupe D : module « Paiements » de l'administration, par rôle et par statut.

beforeEach(function () {
    $this->seed();
    FakeGateway::reset();
});

function pmMember(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

/** Un paiement ouvert chez l'agrégateur simulé, amené au statut voulu par le chemin normal. */
function pmPayment(string $status = Payment::PENDING, string $nickname = 'Koffi_229'): Payment
{
    $payments = app(Payments::class);
    $payment = $payments->start(Player::factory()->create(['nickname' => $nickname])->refresh(), 'test_item', 'cle-'.fake()->uuid())[0];

    if ($status !== Payment::PENDING) {
        FakeGateway::settle($payment->provider_reference, $status);
        $payment = $payments->sync($payment);
    }

    return $payment;
}

function pmPage(AdminRole $role = AdminRole::Admin)
{
    test()->actingAs(pmMember($role), 'admin');

    return Livewire::test(ManagePayments::class);
}

// --- Droits ---

it('ouvre le module à l\'administrateur, au commercial et au support', function (AdminRole $role, int $status) {
    $this->actingAs(pmMember($role), 'admin')->get('/admin/payments')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Support, 200],
    [AdminRole::Validator, 403],
]);

it('montre les colonnes de la démo', function () {
    $payment = pmPayment(Payment::SUCCEEDED);

    pmPage()->assertCanSeeTableRecords([$payment])
        ->assertSee('Koffi_229')
        ->assertSee('100 FCFA')
        ->assertSee('MTN MoMo')
        ->assertSee($payment->provider_reference)
        ->assertSee('Réussi');
});

it('ne laisse créer, modifier ni supprimer un paiement', function () {
    $payment = pmPayment();

    pmPage()->assertActionDoesNotExist(TestAction::make('edit')->table($payment))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($payment))
        ->assertActionDoesNotExist('create');
});

it('offre chaque geste au bon rôle et au bon statut', function (AdminRole $role, array $expected) {
    $payments = [
        Payment::PENDING => pmPayment(Payment::PENDING, 'Attente'),
        Payment::SUCCEEDED => pmPayment(Payment::SUCCEEDED, 'Reussi'),
        Payment::FAILED => pmPayment(Payment::FAILED, 'Echoue'),
        Payment::REFUNDED => pmPayment(Payment::REFUNDED, 'Rembourse'),
    ];
    $page = pmPage($role);

    foreach (['verify', 'requestRefund', 'refund'] as $action) {
        foreach ($payments as $status => $payment) {
            in_array($status, $expected[$action] ?? [], true)
                ? $page->assertActionVisible(TestAction::make($action)->table($payment))
                : $page->assertActionHidden(TestAction::make($action)->table($payment));
        }
    }
})->with([
    'administrateur' => [AdminRole::Admin, [
        'verify' => [Payment::PENDING, Payment::FAILED], 'requestRefund' => [Payment::SUCCEEDED], 'refund' => [Payment::SUCCEEDED],
    ]],
    'support' => [AdminRole::Support, [
        'verify' => [Payment::PENDING, Payment::FAILED], 'requestRefund' => [Payment::SUCCEEDED],
    ]],
    'commercial : lecture seule' => [AdminRole::Sales, []],
]);

it('refuse le remboursement à tout autre rôle que l\'administrateur', function (AdminRole $role, bool $allowed) {
    expect(pmMember($role)->can('refund', pmPayment(Payment::SUCCEEDED)))->toBe($allowed);
})->with([
    [AdminRole::Admin, true],
    [AdminRole::Support, false],
    [AdminRole::Sales, false],
    [AdminRole::Validator, false],
]);

// --- Vérifier ---

it('vérifie un paiement en attente auprès de l\'agrégateur, et le livre s\'il est réglé', function () {
    $payment = pmPayment();
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);

    pmPage(AdminRole::Support)->callAction(TestAction::make('verify')->table($payment))->assertNotified('Vérifié auprès de l\'agrégateur : Réussi');

    expect($payment->refresh())->status->toBe(Payment::SUCCEEDED)->delivered_at->not->toBeNull();
});

it('retrouve un paiement abandonné que l\'agrégateur a fini par encaisser', function () {
    $payment = pmPayment(Payment::FAILED);
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);

    pmPage()->callAction(TestAction::make('verify')->table($payment));

    expect($payment->refresh()->status)->toBe(Payment::SUCCEEDED);
});

it('le dit quand l\'agrégateur ne répond pas, sans rien changer', function () {
    $payment = pmPayment();
    FakeGateway::$down = true;

    pmPage()->callAction(TestAction::make('verify')->table($payment))->assertNotified('L\'agrégateur de paiement ne répond pas. Réessayez dans un moment.');

    expect($payment->refresh()->status)->toBe(Payment::PENDING);
});

// --- Proposer un remboursement ---

it('enregistre la proposition de remboursement du support, avec son motif, au journal', function () {
    $payment = pmPayment(Payment::SUCCEEDED);
    $support = pmMember(AdminRole::Support);
    $this->actingAs($support, 'admin');

    Livewire::test(ManagePayments::class)
        ->callAction(TestAction::make('requestRefund')->table($payment), ['reason' => 'Payé deux fois par erreur'])
        ->assertHasNoFormErrors()
        ->assertNotified('Remboursement proposé');

    expect($payment->refresh())
        ->status->toBe(Payment::SUCCEEDED)
        ->refund_reason->toBe('Payé deux fois par erreur')
        ->refund_requested_by->toBe($support->id)
        ->delivered_at->not->toBeNull()
        ->and(AuditLog::where('subject_type', 'payment')->where('subject_id', $payment->id)
            ->where('actor_type', 'admin_user')->where('actor_id', $support->id)->exists())->toBeTrue();

    Livewire::test(ManagePayments::class)->assertSee('Payé deux fois par erreur');
});

it('exige un motif pour proposer un remboursement', function () {
    $payment = pmPayment(Payment::SUCCEEDED);

    pmPage(AdminRole::Support)
        ->callAction(TestAction::make('requestRefund')->table($payment), ['reason' => ''])
        ->assertHasFormErrors(['reason']);

    expect($payment->refresh()->refund_requested_at)->toBeNull();
});

// --- Rembourser ---

it('refuse d\'enregistrer un remboursement que l\'agrégateur ne confirme pas', function () {
    $payment = pmPayment(Payment::SUCCEEDED); // toujours « réussi » chez l'agrégateur

    pmPage()->callAction(TestAction::make('refund')->table($payment))
        ->assertNotified('L\'agrégateur ne confirme pas ce remboursement. Faites-le d\'abord dans son tableau de bord.');

    expect($payment->refresh())->status->toBe(Payment::SUCCEEDED)->delivered_at->not->toBeNull()->refunded_by->toBeNull();
});

it('enregistre le remboursement confirmé, retire ce qui a été livré et l\'écrit au journal', function () {
    $payment = pmPayment(Payment::SUCCEEDED);
    FakeGateway::settle($payment->provider_reference, Payment::REFUNDED); // fait dans le tableau de bord de l'agrégateur
    $admin = pmMember();
    $this->actingAs($admin, 'admin');

    Livewire::test(ManagePayments::class)->callAction(TestAction::make('refund')->table($payment))->assertNotified('Remboursement enregistré');

    expect($payment->refresh())
        ->status->toBe(Payment::REFUNDED)
        ->delivered_at->toBeNull()
        ->refunded_at->not->toBeNull()
        ->refunded_by->toBe($admin->id);

    $entry = AuditLog::where('subject_type', 'payment')->where('subject_id', $payment->id)->where('actor_id', $admin->id)->get();
    expect($entry->pluck('after')->contains(fn (array $after) => ($after['status'] ?? null) === Payment::REFUNDED))->toBeTrue();
});

it('ne rembourse pas quand l\'agrégateur est en panne', function () {
    $payment = pmPayment(Payment::SUCCEEDED);
    FakeGateway::$down = true;

    pmPage()->callAction(TestAction::make('refund')->table($payment))->assertNotified('L\'agrégateur de paiement ne répond pas. Réessayez dans un moment.');

    expect($payment->refresh()->status)->toBe(Payment::SUCCEEDED);
});

it('filtre par statut', function () {
    $pending = pmPayment(Payment::PENDING, 'Attente');
    $failed = pmPayment(Payment::FAILED, 'Echoue');

    pmPage()->filterTable('status', Payment::FAILED)
        ->assertCanSeeTableRecords([$failed])
        ->assertCanNotSeeTableRecords([$pending]);
});
