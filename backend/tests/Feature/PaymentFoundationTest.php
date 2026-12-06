<?php

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Player;
use App\Payments\Catalog;
use App\Payments\FakeGateway;
use App\Payments\GatewayUnavailable;
use App\Payments\InvalidWebhookSignature;
use App\Payments\PaymentGateway;
use App\Services\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

// Lot 5, groupe A : la table, le catalogue et l'agrégateur simulé sur lesquels les groupes B à E s'appuient.

beforeEach(fn () => FakeGateway::reset());

it('crée la table des paiements et son réglage', function () {
    expect(Schema::hasTable('payments'))->toBeTrue()
        ->and(app(Settings::class)->get('payments.pending_minutes'))->toBe(30);

    $payment = Payment::factory()->create()->refresh();
    expect($payment->status)->toBe(Payment::PENDING)
        ->and($payment->currency)->toBe('XOF')
        ->and(strlen($payment->id))->toBe(26);
});

it('refuse deux paiements du même joueur avec la même clé d\'idempotence', function () {
    $first = Payment::factory()->create();

    expect(fn () => Payment::factory()->create(['player_id' => $first->player_id, 'idempotency_key' => $first->idempotency_key]))
        ->toThrow(QueryException::class);
});

it('accepte la même clé d\'idempotence chez deux joueurs', function () {
    $first = Payment::factory()->create();
    Payment::factory()->create(['idempotency_key' => $first->idempotency_key]);

    expect(Payment::count())->toBe(2);
});

it('refuse deux paiements pour la même transaction de l\'agrégateur', function () {
    Payment::factory()->create()->forceFill(['provider_reference' => 'TX-1'])->save();

    expect(fn () => Payment::factory()->create()->forceFill(['provider_reference' => 'TX-1'])->save())
        ->toThrow(QueryException::class);
});

it('garde le paiement quand le joueur est supprimé', function () {
    $payment = Payment::factory()->create();
    Player::find($payment->player_id)->delete(); // suppression douce

    expect($payment->refresh()->player)->not->toBeNull();
});

it('écrit au journal la création et le changement de statut, pas une simple revérification', function () {
    $payment = Payment::factory()->create();
    $payment->forceFill(['last_checked_at' => now()])->save();
    $payment->forceFill(['status' => Payment::SUCCEEDED])->save();

    expect(AuditLog::where('subject_type', 'payment')->pluck('action')->all())
        ->toBe(['payment.created', 'payment.updated']);
});

it('lit le catalogue et ferme l\'article d\'essai en production', function () {
    expect(Catalog::find('test_item'))->toMatchArray(['amount' => 100, 'currency' => 'XOF'])
        ->and(Catalog::find('inconnu'))->toBeNull();

    app()->detectEnvironment(fn () => 'production');
    expect(Catalog::find('test_item'))->toBeNull();
});

it('refuse l\'agrégateur simulé en production, à l\'appel et non à la construction', function () {
    app()->detectEnvironment(fn () => 'production');
    $gateway = app(PaymentGateway::class); // se construit : la fin d'un duel en a besoin (ReviewFixesPaymentsTest)

    expect(fn () => $gateway->create(Payment::factory()->create()))->toThrow(LogicException::class)
        ->and(fn () => $gateway->fetch('FAKE-1'))->toThrow(LogicException::class);
});

it('simule une transaction : ouverte, puis réglée', function () {
    $gateway = app(PaymentGateway::class);
    $opened = $gateway->create(Payment::factory()->create());

    expect($gateway->name())->toBe('fake')
        ->and($opened->status)->toBe(Payment::PENDING)
        ->and($opened->checkoutUrl)->toStartWith('https://')
        ->and($gateway->fetch($opened->reference)->status)->toBe(Payment::PENDING);

    FakeGateway::settle($opened->reference, Payment::SUCCEEDED);
    expect($gateway->fetch($opened->reference))
        ->status->toBe(Payment::SUCCEEDED)
        ->method->toBe('MTN MoMo');
});

it('simule la panne de l\'agrégateur', function () {
    FakeGateway::$down = true;

    expect(fn () => app(PaymentGateway::class)->create(Payment::factory()->create()))->toThrow(GatewayUnavailable::class);
});

it('n\'accepte un webhook simulé que bien signé', function () {
    $gateway = app(PaymentGateway::class);
    [$payload, $signature] = FakeGateway::webhook('FAKE-1');

    expect($gateway->webhookReference($payload, $signature))->toBe('FAKE-1')
        ->and(fn () => $gateway->webhookReference($payload, null))->toThrow(InvalidWebhookSignature::class)
        ->and(fn () => $gateway->webhookReference($payload.' ', $signature))->toThrow(InvalidWebhookSignature::class);
});
