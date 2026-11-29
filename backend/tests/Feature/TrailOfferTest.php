<?php

use App\Jobs\SendAnalyticsEvent;
use App\Models\Duel;
use App\Models\Player;
use App\Models\Trail;
use App\Payments\FakeGateway;
use App\Services\Analytics;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\Queue;

// Lot 6, groupe F : l'offre de parcours sur l'écran de résultat (champ trail_offer de GET /duels/{id}) et les
// quatre événements de mesure. Les aides viennent des autres tests : asyncDuel(), playAll(), recording() et
// showDuel() du duel ; trailsOn(), soldTrail(), trailPlayer(), buyTrail(), settleTrail(), readTrails() et
// ownTrail(), completeStep() des parcours ; expectContract() du contrat.
// La banque de test donne aux sept premières questions les thèmes heritage (3), history (3) et public_rites (1).

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
    Queue::fake();
    config(['services.posthog.key' => 'phc_cle_de_test']);
    FakeGateway::reset();
    trailsOn();
    QuestionFactory::playableBank();
});

/** Le joueur finit un duel différé contre une partie à 50 points par question : gagné s'il répond juste. */
function offerDuel(Player $player, bool $win = true): Duel
{
    $duel = asyncDuel(array_fill(0, 7, 50));
    $duel->forceFill(['player_a_id' => $player->id])->save();
    playAll($duel, $player, $win);

    return $duel->refresh();
}

function offerOf(Player $player, Duel $duel): ?array
{
    return showDuel($player, $duel->id)->assertOk()->json('data.duel.trail_offer');
}

/** Événements de mesure des parcours mis en file : [nom, identifiant du joueur, propriétés]. */
function trailEvents(): array
{
    return Queue::pushed(SendAnalyticsEvent::class)
        ->filter(fn ($job) => str_starts_with($job->event, 'trail_'))
        ->map(fn ($job) => [$job->event, $job->distinctId, $job->properties])->values()->all();
}

it('propose le parcours du thème après une victoire, et le mesure une seule fois', function () {
    $trail = soldTrail(['theme' => 'history']);
    $player = trailPlayer();
    $duel = offerDuel($player);

    $response = showDuel($player, $duel->id)->assertOk()->assertJsonPath('data.duel.outcome', 'win');

    // Trois réponses sur le thème : pas encore de quoi parler de maîtrise.
    expect($response->json('data.duel.trail_offer'))->toBe(['trail_id' => $trail->id, 'name' => 'Parcours de test', 'theme' => 'history', 'mastery' => null]);
    expectContract($response, 'get', '/duels/{duel}');

    // Relu (écran rechargé) : la même offre, sans nouvel événement.
    expect(offerOf($player, $duel))->not->toBeNull()
        ->and(trailEvents())->toBe([['trail_offer_seen', $player->id, ['trail_id' => $trail->id, 'type' => 'self_guided']]]);
});

it('ne propose qu\'une fois par jour, et donne la maîtrise à partir de cinq réponses', function () {
    soldTrail(['theme' => 'history']);
    $player = trailPlayer();

    expect(offerOf($player, offerDuel($player)))->not->toBeNull()
        ->and(offerOf($player, offerDuel($player)))->toBeNull();

    $this->travel(1)->days();

    // Neuf réponses justes sur neuf en histoire.
    expect(offerOf($player, offerDuel($player)))->toMatchArray(['theme' => 'history', 'mastery' => 100]);
});

it('calcule la maîtrise sur les bonnes réponses du joueur dans le thème', function () {
    soldTrail(['theme' => 'history']);
    $player = trailPlayer();
    recording(player: $player, points: 0); // trois réponses fausses en histoire

    expect(offerOf($player, offerDuel($player)))->toMatchArray(['mastery' => 50]);
});

it('ne propose jamais rien après une défaite', function () {
    soldTrail(['theme' => 'history']);
    $player = trailPlayer();
    $duel = offerDuel($player, win: false);

    showDuel($player, $duel->id)->assertJsonPath('data.duel.outcome', 'lose')->assertJsonPath('data.duel.trail_offer', null);
    // La défaite n'a pas consommé l'offre du jour.
    expect(offerOf($player, offerDuel($player)))->not->toBeNull();
});

it('ne propose rien tant que le duel n\'est pas fini', function () {
    soldTrail(['theme' => 'history']);
    $player = trailPlayer();
    $duel = asyncDuel(array_fill(0, 7, 50));
    $duel->forceFill(['player_a_id' => $player->id])->save();

    expect(offerOf($player, $duel))->toBeNull()->and(trailEvents())->toBe([]);
});

it('ne propose pas ce qui ne s\'offre pas', function (Closure $arrange) {
    $player = trailPlayer();
    $arrange($player);

    expect(offerOf($player, offerDuel($player)))->toBeNull()
        ->and(trailEvents())->toBe([])
        ->and($player->refresh()->trail_offer_shown_on)->toBeNull();
})->with([
    'parcours déjà possédé' => [function (Player $player) {
        $trail = soldTrail(['theme' => 'history']);
        ownTrail($player, $trail);
        Queue::fake(); // on ne garde que ce qui suit
    }],
    'aucune question du thème dans le duel' => [fn () => soldTrail(['theme' => 'geography'])],
    'parcours sans thème' => [fn () => soldTrail()],
    'parcours en brouillon' => [fn () => Trail::factory()->create(['theme' => 'history'])],
    'parcours qui ne se vend pas' => [fn () => soldTrail(['theme' => 'history', 'type' => 'guided'])],
    'parcours coupés' => [function () {
        soldTrail(['theme' => 'history']);
        trailsOn(trails: false);
    }],
    'achats coupés' => [function () {
        soldTrail(['theme' => 'history']);
        trailsOn(purchases: false);
    }],
]);

it('mesure l\'ouverture de l\'offre, et rien quand le parcours est lu autrement', function () {
    $trail = soldTrail(['theme' => 'history', 'type' => 'remote']);
    $player = trailPlayer();

    readTrails($player, "/{$trail->id}")->assertOk();
    expect(trailEvents())->toBe([]);

    expectContract(readTrails($player, "/{$trail->id}?source=offer")->assertOk(), 'get', '/trails/{trail}');
    expect(trailEvents())->toBe([['trail_offer_opened', $player->id, ['trail_id' => $trail->id, 'type' => 'remote']]]);
});

it('mesure l\'achat une fois le paiement réussi, cadeau ou non, puis la fin du parcours', function () {
    $trail = soldTrail();
    $friend = trailPlayer(['nickname' => 'Koffi_229']);
    $buyer = trailPlayer();

    $paymentId = buyTrail($buyer, $trail, ['beneficiary' => 'Koffi_229'])->json('data.payment.id');
    expect(trailEvents())->toBe([]); // rien tant que rien n'est payé

    settleTrail($paymentId);
    settleTrail($paymentId); // relu : pas de second événement
    $purchase = $trail->purchases()->sole();
    completeStep($friend, $purchase, 1, ['code' => 'CODE-1'])->assertOk();
    completeStep($friend, $purchase, 2, ['code' => 'CODE-2'])->assertOk();

    $properties = ['trail_id' => $trail->id, 'type' => 'self_guided', 'gift' => true];
    expect(trailEvents())->toBe([
        ['trail_purchased', $buyer->id, $properties],
        ['trail_completed', $friend->id, $properties],
    ]);
});

it('ne laisse partir aucune donnée personnelle dans les événements des parcours', function () {
    foreach (['trail_offer_seen', 'trail_offer_opened', 'trail_purchased', 'trail_completed'] as $event) {
        expect(array_diff(Analytics::EVENTS[$event], ['trail_id', 'type', 'gift']))->toBe([]);
    }
});

it('ne propose rien pour un ancien duel relu, et ne consomme pas l\'offre du jour', function () {
    soldTrail(['theme' => 'history']);
    $player = trailPlayer();
    $old = offerDuel($player);
    $this->travel(1)->days();

    expect(offerOf($player, $old))->toBeNull()
        ->and($player->refresh()->trail_offer_shown_on)->toBeNull()
        ->and(offerOf($player, offerDuel($player)))->not->toBeNull();
});
