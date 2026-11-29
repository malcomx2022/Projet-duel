<?php

use App\Models\Payment;
use App\Models\Player;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Models\TrailStep;
use App\Payments\FakeGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Lot 6, groupe C : POST /trail-purchases/{purchase}/steps/{n}/complete.
// Les aides trailsOn(), soldTrail(), trailPlayer(), buyTrail() et settleTrail() sont dans TrailApiTest,
// expectContract() dans ContractTest.

const STEP_PATH = '/trail-purchases/{purchase}/steps/{n}/complete';

beforeEach(function () {
    $this->seed();
    FakeGateway::reset();
    trailsOn();
});

/** Le joueur achète et paie le parcours : il le possède. */
function ownTrail(Player $player, Trail $trail): TrailPurchase
{
    settleTrail(buyTrail($player, $trail)->json('data.payment.id'));

    return TrailPurchase::where('beneficiary_id', $player->id)->where('trail_id', $trail->id)->sole();
}

function completeStep(Player $player, TrailPurchase $purchase, int $n, array $body): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson("/api/v1/trail-purchases/{$purchase->id}/steps/{$n}/complete", $body);
}

function cardId(string $code): int
{
    return DB::table('cards')->where('code', $code)->value('id');
}

it('valide une étape par son code QR, puis la suivante', function () {
    $player = trailPlayer();
    $purchase = ownTrail($player, soldTrail());

    $first = completeStep($player, $purchase, 1, ['code' => ' CODE-1 '])->assertOk();

    expect($first->json('data'))->toBe(['step' => 1, 'steps_done' => 1, 'completed' => false, 'card' => null, 'final_duel' => false])
        ->and($purchase->refresh())->steps_done->toBe(1)->status->toBe(TrailPurchase::ACTIVE);
    expectContract($first, 'post', STEP_PATH);

    // L'étape suivante s'ouvre : son récit devient lisible.
    test()->getJson("/api/v1/trails/{$purchase->trail_id}")
        ->assertJsonPath('data.steps.0.status', 'done')
        ->assertJsonPath('data.steps.1.status', 'current')
        ->assertJsonPath('data.steps.1.story', 'Récit de test.');
});

it('termine le parcours à la dernière étape, donne la carte et propose le duel final', function () {
    $player = trailPlayer();
    $trail = soldTrail();
    $trail->steps()->where('position', 2)->update(['card_id' => cardId('arbre')]);
    $purchase = ownTrail($player, $trail);
    completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->assertOk();

    $last = completeStep($player, $purchase, 2, ['code' => 'CODE-2'])->assertOk();

    expect($last->json('data'))->toBe([
        'step' => 2, 'steps_done' => 2, 'completed' => true,
        'card' => ['code' => 'arbre', 'icon' => 'arbre', 'name' => "Arbre de l'Oubli"], 'final_duel' => true,
    ])
        ->and($purchase->refresh())->status->toBe(TrailPurchase::COMPLETED)->completed_at->not->toBeNull()
        ->and(DB::table('player_cards')->where('player_id', $player->id)->where('card_id', cardId('arbre'))->count())->toBe(1);
    expectContract($last, 'post', STEP_PATH);

    test()->getJson('/api/v1/trails')->assertJsonPath('data.0.purchase.status', 'completed');
});

it('ne donne pas deux fois une carte que le joueur a déjà', function () {
    $player = trailPlayer();
    $trail = soldTrail();
    $trail->steps()->where('position', 1)->update(['card_id' => cardId('arbre')]);
    DB::table('player_cards')->insert(['player_id' => $player->id, 'card_id' => cardId('arbre'), 'earned_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

    completeStep($player, ownTrail($player, $trail), 1, ['code' => 'CODE-1'])->assertOk()->assertJsonPath('data.card', null);

    expect(DB::table('player_cards')->where('player_id', $player->id)->count())->toBe(1);
});

it('impose l\'ordre des étapes', function () {
    $player = trailPlayer();
    $purchase = ownTrail($player, soldTrail());

    $response = completeStep($player, $purchase, 2, ['code' => 'CODE-2'])->assertStatus(409)->assertJsonPath('error.code', 'conflict');

    expectContract($response, 'post', STEP_PATH);
    expect($purchase->refresh()->steps_done)->toBe(0);
});

it('refuse une étape déjà validée, même rejouée aussitôt', function () {
    $player = trailPlayer();
    $trail = soldTrail();
    $trail->steps()->where('position', 1)->update(['card_id' => cardId('arbre')]);
    $purchase = ownTrail($player, $trail);

    completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->assertOk();
    completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->assertStatus(409);

    expect($purchase->refresh()->steps_done)->toBe(1)
        ->and(DB::table('player_cards')->where('player_id', $player->id)->count())->toBe(1);
});

it('refuse un mauvais code sans rien avancer ni rien révéler', function (array $body) {
    $player = trailPlayer();
    $purchase = ownTrail($player, soldTrail());

    $response = completeStep($player, $purchase, 1, $body)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

    expect($response->json('error.details'))->toBe(['code' => [__('errors.step_wrong')]])
        ->and($response->getContent())->not->toContain('CODE-1')
        ->and($purchase->refresh()->steps_done)->toBe(0);
    expectContract($response, 'post', STEP_PATH);
})->with([
    'mauvais code' => [['code' => 'CODE-9']],
    'autre casse' => [['code' => 'code-1']],
    'code de l\'étape suivante' => [['code' => 'CODE-2']],
    'rien' => [[]],
    'la réponse au lieu du code' => [['answer' => 'réponse']],
]);

it('valide un parcours à distance par la réponse, sans casse, sans accents, sans espaces en trop', function (string $answer) {
    $player = trailPlayer();
    $trail = soldTrail(['type' => 'remote']);
    $trail->steps()->where('position', 1)->update(['answer' => 'La Porte du Non-Retour']);

    completeStep($player, ownTrail($player, $trail), 1, ['answer' => $answer])->assertOk()->assertJsonPath('data.steps_done', 1);
})->with(['La Porte du Non-Retour', '  la   porte du non-retour ', 'LA PORTE DU NON-RETOUR', 'là pôrte du non-rétour']);

it('refuse une mauvaise réponse, et le code QR sur un parcours à distance', function (array $body) {
    $player = trailPlayer();
    $purchase = ownTrail($player, soldTrail(['type' => 'remote']));

    $response = completeStep($player, $purchase, 1, $body)->assertStatus(422);

    expect($response->json('error.details'))->toHaveKey('answer')
        ->and($purchase->refresh()->steps_done)->toBe(0);
})->with([
    'mauvaise réponse' => [['answer' => 'autre chose']],
    'le code au lieu de la réponse' => [['code' => 'CODE-1']],
]);

it('ne valide jamais une étape dont le secret n\'est pas saisi', function () {
    $player = trailPlayer();
    $trail = soldTrail();
    $trail->steps()->where('position', 1)->update(['qr_code' => null]);

    completeStep($player, ownTrail($player, $trail), 1, ['code' => ''])->assertStatus(422);
    completeStep($player, TrailPurchase::sole(), 1, [])->assertStatus(422);
});

it('répond 404 à qui n\'est pas le bénéficiaire, même à celui qui a payé', function () {
    $trail = soldTrail();
    $friend = trailPlayer(['nickname' => 'Koffi_229']);
    $buyer = trailPlayer();
    settleTrail(buyTrail($buyer, $trail, ['beneficiary' => 'Koffi_229'])->json('data.payment.id'));
    $purchase = TrailPurchase::sole();

    $response = completeStep($buyer, $purchase, 1, ['code' => 'CODE-1'])->assertStatus(404);
    expectContract($response, 'post', STEP_PATH);
    completeStep(trailPlayer(), $purchase, 1, ['code' => 'CODE-1'])->assertStatus(404);

    completeStep($friend, $purchase, 1, ['code' => 'CODE-1'])->assertOk();
});

it('refuse un achat non payé ou retiré', function (string $case) {
    $player = trailPlayer();
    $paymentId = buyTrail($player, soldTrail())->json('data.payment.id');
    if ($case === 'retiré') {
        settleTrail($paymentId);
        settleTrail($paymentId, Payment::REFUNDED);
    }

    completeStep($player, TrailPurchase::sole(), 1, ['code' => 'CODE-1'])->assertStatus(409);

    expect(TrailPurchase::sole()->steps_done)->toBe(0);
})->with(['non payé', 'retiré']);

it('ferme la validation quand les parcours sont coupés', function () {
    $player = trailPlayer();
    $purchase = ownTrail($player, soldTrail());
    trailsOn(trails: false);

    $response = completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->assertStatus(503);

    expectContract($response, 'post', STEP_PATH);
});

it('limite à dix essais par minute et par achat', function () {
    $player = trailPlayer();
    $trail = soldTrail();
    $purchase = ownTrail($player, $trail);

    foreach (range(1, 10) as $try) {
        completeStep($player, $purchase, 1, ['code' => "ESSAI-{$try}"])->assertStatus(422);
    }
    $blocked = completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->assertStatus(429);
    expectContract($blocked, 'post', STEP_PATH);

    expect($purchase->refresh()->steps_done)->toBe(0);

    $this->travel(61)->seconds();
    completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->assertOk();
});

it('garde le code QR et la réponse hors de toute réponse', function () {
    $player = trailPlayer();
    $purchase = ownTrail($player, soldTrail());

    $body = completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->getContent();

    expect($body)->not->toContain('CODE-2')->not->toContain('qr_code')->not->toContain('réponse');
    expect(TrailStep::count())->toBe(2);
});

it('retire un parcours terminé au remboursement, sans reprendre la carte gagnée', function () {
    $player = trailPlayer();
    $trail = soldTrail();
    $trail->steps()->where('position', 2)->update(['card_id' => cardId('arbre')]);
    $purchase = ownTrail($player, $trail);
    completeStep($player, $purchase, 1, ['code' => 'CODE-1'])->assertOk();
    completeStep($player, $purchase, 2, ['code' => 'CODE-2'])->assertOk();

    settleTrail($purchase->payment_id, Payment::REFUNDED);

    expect($purchase->refresh())->status->toBe(TrailPurchase::REVOKED)->creator_amount->toBe(0)
        ->and(DB::table('player_cards')->where('player_id', $player->id)->where('card_id', cardId('arbre'))->count())->toBe(1);
    test()->getJson('/api/v1/trails')->assertJsonPath('data.0.purchase', null);
});

it('répond 404 pour un numéro d\'étape démesuré', function () {
    $player = trailPlayer();
    $purchase = ownTrail($player, soldTrail());

    test()->actingAs($player, 'sanctum')
        ->postJson("/api/v1/trail-purchases/{$purchase->id}/steps/99999999999999999999/complete", ['code' => 'CODE-1'])
        ->assertStatus(404);
});
