<?php

use App\Models\Payment;
use App\Models\Player;
use App\Payments\FakeGateway;
use App\Services\Payments;
use App\Services\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Testing\TestResponse;

// Lot 5, groupe C : POST /webhooks/payments/{provider} et la tâche payments:expire, contre l'agrégateur simulé.

beforeEach(function () {
    $this->seed();
    FakeGateway::reset();
});

/** Un paiement ouvert chez l'agrégateur simulé, en attente. */
function openPayment(): Payment
{
    return app(Payments::class)->start(Player::factory()->create()->refresh(), 'test_item', 'cle-'.fake()->uuid())[0];
}

/** Envoie le webhook de cette transaction, avec son corps exact ; la signature peut être remplacée. */
function hook(string $reference, string|false|null $signature = false, string $provider = 'fake'): TestResponse
{
    [$payload, $valid] = FakeGateway::webhook($reference);
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    if ($signature !== null) {
        $server['HTTP_X_FAKE_SIGNATURE'] = $signature === false ? $valid : $signature;
    }

    return test()->call('POST', "/api/v1/webhooks/payments/{$provider}", [], [], [], $server, $payload);
}

it('livre sur un webhook reçu avant le retour du client', function () {
    $payment = openPayment();
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);

    hook($payment->provider_reference)->assertOk()->assertJsonPath('data.received', true);

    expect($payment->refresh())
        ->status->toBe(Payment::SUCCEEDED)
        ->delivered_at->not->toBeNull()
        ->paid_at->not->toBeNull();
});

it('refuse un webhook sans signature ou mal signé, et ne change rien', function (?string $signature) {
    $payment = openPayment();
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);

    hook($payment->provider_reference, $signature)->assertStatus(400)->assertJsonPath('error.code', 'http_error');

    expect($payment->refresh()->status)->toBe(Payment::PENDING);
})->with(['sans signature' => [null], 'mal signé' => ['0000']]);

it('répond 404 pour un agrégateur qui n\'est pas le nôtre', function () {
    $payment = openPayment();

    hook($payment->provider_reference, provider: 'kkiapay')->assertStatus(404);
});

it('ne croit pas le webhook sur parole : seul compte ce que dit l\'agrégateur', function () {
    $payment = openPayment(); // toujours en attente chez l'agrégateur

    hook($payment->provider_reference)->assertOk();

    expect($payment->refresh())->status->toBe(Payment::PENDING)->delivered_at->toBeNull();
});

it('ne livre qu\'une fois un webhook rejoué', function () {
    $this->freezeTime();
    $payment = openPayment();
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);

    hook($payment->provider_reference)->assertOk();
    $delivered = $payment->refresh()->delivered_at;
    $this->travel(3)->minutes();
    hook($payment->provider_reference)->assertOk();
    hook($payment->provider_reference)->assertOk();

    expect($payment->refresh()->delivered_at->equalTo($delivered))->toBeTrue();
});

it('répond 200 sans rien faire pour une transaction inconnue', function () {
    hook('FAKE-INCONNUE')->assertOk();

    expect(Payment::count())->toBe(0);
});

it('répond 502 quand l\'agrégateur ne peut pas être relu, pour qu\'il renvoie le webhook', function () {
    $payment = openPayment();
    FakeGateway::$down = true;

    hook($payment->provider_reference)->assertStatus(502);

    expect($payment->refresh()->status)->toBe(Payment::PENDING);
});

it('reçoit les webhooks même quand les achats sont coupés', function () {
    $payment = openPayment();
    app(Settings::class)->set('features', ['trails' => false, 'purchases' => false, 'tournaments' => false, 'whatsapp_bot' => false]);
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);

    hook($payment->provider_reference)->assertOk();

    expect($payment->refresh()->status)->toBe(Payment::SUCCEEDED);
});

it('abandonne un paiement en attente depuis trop longtemps, pas les autres', function () {
    $old = openPayment();
    $this->travel(31)->minutes();
    $recent = openPayment();

    $this->artisan('payments:expire')->assertSuccessful();

    expect($old->refresh())->status->toBe(Payment::FAILED)->failure_reason->toBe('expired')
        ->and($recent->refresh()->status)->toBe(Payment::PENDING);
});

it('livre un paiement abandonné que l\'agrégateur approuve ensuite', function () {
    $payment = openPayment();
    $this->travel(31)->minutes();
    $this->artisan('payments:expire');
    expect($payment->refresh()->status)->toBe(Payment::FAILED);

    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);
    hook($payment->provider_reference)->assertOk();

    expect($payment->refresh())
        ->status->toBe(Payment::SUCCEEDED)
        ->failure_reason->toBeNull()
        ->delivered_at->not->toBeNull();
});

it('relit l\'agrégateur avant d\'abandonner : un paiement réglé entre-temps est livré', function () {
    $payment = openPayment();
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);
    $this->travel(31)->minutes();

    $this->artisan('payments:expire');

    expect($payment->refresh()->status)->toBe(Payment::SUCCEEDED);
});

it('laisse en attente ce qu\'il n\'a pas pu relire', function () {
    $payment = openPayment();
    $this->travel(31)->minutes();
    FakeGateway::$down = true;

    $this->artisan('payments:expire')->assertSuccessful();

    expect($payment->refresh()->status)->toBe(Payment::PENDING);
});

it('suit le délai des réglages', function () {
    app(Settings::class)->set('payments.pending_minutes', 60);
    $payment = openPayment();
    $this->travel(31)->minutes();

    $this->artisan('payments:expire');
    expect($payment->refresh()->status)->toBe(Payment::PENDING);

    $this->travel(30)->minutes();
    $this->artisan('payments:expire');
    expect($payment->refresh()->status)->toBe(Payment::FAILED);
});

it('planifie la tâche d\'expiration', function () {
    $commands = collect(app(Schedule::class)->events())->pluck('command')->implode(' ');

    expect($commands)->toContain('payments:expire');
});

it('répond 200 quand l\'agrégateur ne connaît plus la transaction, pour ne pas faire désactiver le webhook', function () {
    $payment = openPayment();
    unset(FakeGateway::$transactions[$payment->provider_reference]); // supprimée chez l'agrégateur

    hook($payment->provider_reference)->assertOk();

    expect($payment->refresh()->status)->toBe(Payment::PENDING);
});

it('classe en échec un paiement en attente que l\'agrégateur ne connaît plus', function () {
    $payment = openPayment();
    unset(FakeGateway::$transactions[$payment->provider_reference]);
    $this->travel(31)->minutes();

    $this->artisan('payments:expire')->assertSuccessful();

    expect($payment->refresh())->status->toBe(Payment::FAILED)->failure_reason->toBe('not_found');
});
