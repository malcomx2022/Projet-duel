<?php

use App\Enums\AdminRole;
use App\Filament\Pages\SystemStatus;
use App\Filament\Widgets\RevenueStats;
use App\Models\AdminUser;
use App\Models\Payment;
use App\Models\Season;
use App\Payments\FakeGateway;
use App\Services\Dashboard;
use App\Services\SystemHealth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

// Lot 5, groupe E : la ligne « Agrégateur de paiement » d'« État du système » et les paiements dans les revenus.

beforeEach(function () {
    $this->seed();
    FakeGateway::reset();
});

function ppRow(): array
{
    return collect(app(SystemHealth::class)->rows())->firstWhere('key', 'payments');
}

function ppFedapay(string $secretKey = 'sk_sandbox_test', string $webhookSecret = 'wh_sandbox_test'): void
{
    config(['payments.driver' => 'fedapay', 'payments.fedapay.secret_key' => $secretKey, 'payments.fedapay.webhook_secret' => $webhookSecret]);
}

/** Un paiement dans l'état voulu, réglé à l'instant donné (heure de Cotonou). */
function ppPaid(int $amount, string $paidAt, string $status = Payment::SUCCEEDED): Payment
{
    $payment = Payment::factory()->create(['amount' => $amount]);
    $payment->forceFill(['status' => $status, 'paid_at' => Carbon::parse($paidAt, config('duel.timezone'))->utc(), 'delivered_at' => $status === Payment::SUCCEEDED ? now() : null])->save();

    return $payment;
}

// --- État du système ---

it('dit que l\'agrégateur est simulé tant que FedaPay n\'est pas branché', function () {
    expect(ppRow())->toMatchArray([
        'service' => 'Agrégateur de paiement',
        'state' => 'off',
        'measure' => 'Agrégateur simulé : aucun paiement réel sur ce serveur',
    ]);
});

it('signale FedaPay branché sans ses clés', function (string $secretKey, string $webhookSecret) {
    ppFedapay($secretKey, $webhookSecret);

    expect(ppRow())->toMatchArray(['state' => 'down', 'measure' => "Clés de FedaPay absentes de l'environnement du serveur"]);
})->with([
    'sans clé secrète' => ['', 'wh_sandbox_test'],
    'sans secret de webhook' => ['sk_sandbox_test', ''],
]);

it('montre le mode et l\'absence de webhook reçu', function () {
    ppFedapay();

    expect(ppRow())->toMatchArray(['state' => 'ok', 'measure' => 'FedaPay · mode test · aucun webhook reçu']);
});

it('montre la date du dernier webhook bien signé, pas celle d\'un webhook refusé', function () {
    $send = function (?string $signature = null) {
        [$payload, $valid] = FakeGateway::webhook('FAKE-INCONNUE');

        return $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_FAKE_SIGNATURE' => $signature ?? $valid,
        ], $payload);
    };

    $send('0000')->assertStatus(400);
    expect(Cache::get('payments:last_webhook_at'))->toBeNull();

    $this->travelTo(Carbon::parse('2026-12-28 14:05', config('duel.timezone')));
    $send()->assertOk();
    ppFedapay();

    expect(ppRow()['measure'])->toBe('FedaPay · mode test · dernier webhook reçu le 28/12/2026 14:05');
});

it('affiche la ligne dans « État du système »', function () {
    $this->actingAs(AdminUser::factory()->role(AdminRole::Admin)->withTwoFactor()->create(), 'admin');

    Livewire::test(SystemStatus::class)->assertSee(['Agrégateur de paiement', 'Agrégateur simulé']);
});

// --- Revenus ---

it('additionne les paiements réussis de la saison en cours, et eux seuls', function () {
    Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'status' => 'active']);
    ppPaid(500, '2026-12-28 00:00');                        // première minute de la saison
    ppPaid(2000, '2027-01-17 23:30');                       // dernier soir de la saison, à Cotonou
    ppPaid(300, '2026-12-27 23:59');                        // la veille
    ppPaid(300, '2027-01-18 00:00');                        // le lendemain
    ppPaid(700, '2027-01-02 12:00', Payment::REFUNDED);     // remboursé : ne compte plus
    ppPaid(900, '2027-01-02 12:00', Payment::PENDING);
    ppPaid(900, '2027-01-02 12:00', Payment::FAILED);

    ppPaid(1500, '2027-01-05 12:00')->forceFill(['product' => 'trail:1'])->save(); // un parcours : compté à part
    ppPaid(700, '2027-01-05 12:00')->forceFill(['product' => 'trail:1', 'delivered_at' => null])->save(); // à rembourser : pas un revenu

    expect(app(Dashboard::class)->revenue())->toBe(['season' => 'Vodun', 'sponsors' => 0, 'trails' => 1500, 'game' => 2500, 'merchants' => 0, 'total' => 4000]);

    $this->actingAs(AdminUser::factory()->role(AdminRole::Sales)->withTwoFactor()->create(), 'admin');
    Livewire::test(RevenueStats::class)->assertSee(['Total de la saison', '4 000 FCFA', 'Parcours vendus', '1 500 FCFA', 'Achats dans le jeu', '2 500 FCFA']);
});
