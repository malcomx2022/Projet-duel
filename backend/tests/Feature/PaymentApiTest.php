<?php

use App\Models\Payment;
use App\Models\Player;
use App\Payments\FakeGateway;
use App\Services\Payments;
use App\Services\Settings;
use Illuminate\Testing\TestResponse;

// Lot 5, groupe B : POST /payments et GET /payments/{payment}, contre l'agrégateur simulé.

beforeEach(function () {
    $this->seed();
    FakeGateway::reset();
    purchases(true);
});

function purchases(bool $on): void
{
    app(Settings::class)->set('features', ['trails' => false, 'purchases' => $on, 'tournaments' => false, 'whatsapp_bot' => false]);
}

function payer(): Player
{
    return Player::factory()->create()->refresh();
}

function pay(Player $player, ?string $key = 'cle-1', array $body = ['product' => 'test_item']): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson('/api/v1/payments', $body, $key ? ['Idempotency-Key' => $key] : []);
}

function readPayment(Player $player, string $id): TestResponse
{
    return test()->actingAs($player, 'sanctum')->getJson("/api/v1/payments/{$id}");
}

it('ouvre un paiement au montant du catalogue, quoi que dise le client', function () {
    $player = payer();

    $response = pay($player, body: ['product' => 'test_item', 'amount' => 1, 'currency' => 'EUR'])->assertCreated();

    $response->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount', 100)
        ->assertJsonPath('data.currency', 'XOF')
        ->assertJsonPath('data.product', 'test_item');
    expect($response->json('data.checkout_url'))->toStartWith('https://')
        ->and(array_keys($response->json('data')))->toBe(['id', 'status', 'amount', 'currency', 'product', 'checkout_url', 'delivered', 'created_at']);

    $payment = Payment::sole();
    expect($payment->player_id)->toBe($player->id)
        ->and($payment->provider)->toBe('fake')
        ->and($payment->provider_reference)->toStartWith('FAKE-')
        ->and($payment->delivered_at)->toBeNull();
});

it('ne crée qu\'un paiement pour un double clic', function () {
    $player = payer();

    $first = pay($player)->assertCreated();
    $second = pay($player)->assertOk();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(Payment::count())->toBe(1)
        ->and(FakeGateway::$transactions)->toHaveCount(1);
});

it('refuse la même clé pour un autre article', function () {
    config(['payments.products.autre' => ['amount' => 500, 'currency' => 'XOF', 'production' => false]]);
    $player = payer();
    pay($player)->assertCreated();

    pay($player, body: ['product' => 'autre'])->assertStatus(409)->assertJsonPath('error.code', 'conflict');
    expect(Payment::count())->toBe(1);
});

it('laisse deux joueurs employer la même clé', function () {
    pay(payer())->assertCreated();
    pay(payer())->assertCreated();

    expect(Payment::count())->toBe(2);
});

it('exige l\'en-tête Idempotency-Key', function () {
    pay(payer(), key: null)->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['idempotency_key']]]);
});

it('refuse un article inconnu ou absent', function (array $body) {
    pay(payer(), body: $body)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['product']]]);
    expect(Payment::count())->toBe(0);
})->with([
    'inconnu' => [['product' => 'pass_or']],
    'absent' => [[]],
    'pas une chaîne' => [['product' => ['test_item']]],
]);

it('refuse l\'article d\'essai en production', function () {
    $player = payer();
    app()->detectEnvironment(fn () => 'production');

    pay($player)->assertStatus(422);
});

it('répond 503 quand les achats sont coupés dans les réglages', function () {
    purchases(false);

    pay(payer())->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled');
    expect(Payment::count())->toBe(0);
});

it('répond 502 et n\'enregistre rien quand l\'agrégateur est en panne', function () {
    FakeGateway::$down = true;

    pay(payer())->assertStatus(502)->assertJsonPath('error.code', 'payment_provider_unavailable');
    expect(Payment::count())->toBe(0);
});

it('refuse un visiteur sans jeton et un joueur suspendu', function () {
    $this->postJson('/api/v1/payments', ['product' => 'test_item'], ['Idempotency-Key' => 'k'])->assertStatus(401);

    $suspended = payer();
    $suspended->forceFill(['status' => 'suspended'])->save();
    pay($suspended)->assertStatus(403);
});

it('montre au payeur son paiement, et le relit chez l\'agrégateur', function () {
    $player = payer();
    $id = pay($player)->json('data.id');
    FakeGateway::settle(Payment::sole()->provider_reference, Payment::SUCCEEDED);

    readPayment($player, $id)->assertOk()
        ->assertJsonPath('data.status', 'succeeded')
        ->assertJsonPath('data.checkout_url', null);

    $payment = Payment::sole();
    expect($payment->paid_at)->not->toBeNull()
        ->and($payment->delivered_at)->not->toBeNull()
        ->and($payment->method)->toBe('MTN MoMo');
});

it('cache le paiement d\'un autre joueur, et un paiement qui n\'existe pas', function () {
    $id = pay(payer())->json('data.id');

    readPayment(payer(), $id)->assertStatus(404);
    readPayment(payer(), '01ARZ3NDEKTSV4RRFFQ69G5FAV')->assertStatus(404);
});

it('reste lisible quand les achats sont coupés après coup', function () {
    $player = payer();
    $id = pay($player)->json('data.id');
    purchases(false);

    readPayment($player, $id)->assertOk();
});

it('ne relit pas l\'agrégateur plus d\'une fois toutes les dix secondes', function () {
    $this->freezeTime();
    $player = payer();
    $id = pay($player)->json('data.id');

    readPayment($player, $id)->assertJsonPath('data.status', 'pending'); // première lecture chez l'agrégateur
    FakeGateway::settle(Payment::sole()->provider_reference, Payment::SUCCEEDED);

    readPayment($player, $id)->assertJsonPath('data.status', 'pending');
    $this->travel(Payments::RECHECK_SECONDS + 1)->seconds();
    readPayment($player, $id)->assertJsonPath('data.status', 'succeeded');
});

it('montre le paiement tel qu\'il est quand l\'agrégateur est en panne', function () {
    $player = payer();
    $id = pay($player)->json('data.id');
    FakeGateway::$down = true;

    readPayment($player, $id)->assertOk()->assertJsonPath('data.status', 'pending');
});

it('applique les statuts de l\'agrégateur sans jamais faire redescendre un paiement', function () {
    $player = payer();
    pay($player);
    $payment = Payment::sole();
    $payments = app(Payments::class);
    $settle = function (string $status) use ($payments, &$payment): Payment {
        FakeGateway::settle($payment->provider_reference, $status);

        return $payment = $payments->sync($payment);
    };

    // Expiré ou refusé, puis payé quand même : l'argent encaissé prime.
    expect($settle(Payment::FAILED))->status->toBe(Payment::FAILED)->failure_reason->toBe('fake_failed')->delivered_at->toBeNull();
    expect($settle(Payment::SUCCEEDED))->status->toBe(Payment::SUCCEEDED)->failure_reason->toBeNull()->delivered_at->not->toBeNull();

    // Réussi : ni « échoué » ni « en attente » ne le font redescendre.
    expect($settle(Payment::FAILED)->status)->toBe(Payment::SUCCEEDED);
    expect($settle(Payment::PENDING)->status)->toBe(Payment::SUCCEEDED);

    // Remboursé : ce qui a été livré est retiré, et rien ne le ramène à « réussi ».
    expect($settle(Payment::REFUNDED))->status->toBe(Payment::REFUNDED)->delivered_at->toBeNull()->refunded_at->not->toBeNull();
    expect($settle(Payment::SUCCEEDED)->status)->toBe(Payment::REFUNDED);
});

it('ne livre qu\'une fois quand le même statut est relu', function () {
    $this->freezeTime();
    pay(payer());
    $payment = Payment::sole();
    FakeGateway::settle($payment->provider_reference, Payment::SUCCEEDED);

    $first = app(Payments::class)->sync($payment)->delivered_at;
    $this->travel(5)->minutes();

    expect(app(Payments::class)->sync($payment)->delivered_at->equalTo($first))->toBeTrue();
});
