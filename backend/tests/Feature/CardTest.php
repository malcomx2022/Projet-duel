<?php

use App\Models\Duel;
use App\Models\Player;
use App\Services\Cards;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;

// Lot 2, tâches F4 et F5 : cartes gagnées et carnet.

beforeEach(function () {
    $this->seed();
    $this->freezeTime();
});

function cardBook(Player $player): array
{
    return test()->actingAs($player, 'sanctum')->getJson('/api/v1/cards')->assertOk()->json('data');
}

function ownedCodes(Player $player): array
{
    return DB::table('player_cards')->join('cards', 'cards.id', '=', 'player_cards.card_id')
        ->where('player_id', $player->id)->orderBy('cards.id')->pluck('cards.code')->all();
}

// --- F5 : GET /cards ---

it('montre les quatorze cartes au joueur qui n\'en a aucune', function () {
    $book = cardBook(gamer());

    expect($book)->toHaveCount(14)
        ->and($book[0])->toBe(['code' => 'cauri', 'icon' => 'cauri', 'name' => 'Cauri', 'exclusive' => false, 'owned' => false, 'earned_at' => null])
        ->and(array_column(array_filter($book, fn ($card) => $card['exclusive']), 'code'))->toBe(['arbre', 'ananas', 'arbre_retour', 'recade'])
        ->and(array_filter(array_column($book, 'owned')))->toBe([]);
});

it('nomme les cartes dans la langue du joueur', function () {
    expect(array_column(cardBook(gamer(['locale' => 'en'])), 'name', 'code'))
        ->toMatchArray(['cauri' => 'Cowrie', 'porte' => 'Door of No Return'])
        ->and(array_column(cardBook(gamer()), 'name', 'code'))
        ->toMatchArray(['porte' => 'Porte du Non-Retour']);
});

// --- F4 : attribution ---

it('donne une carte au vainqueur d\'un duel, et rien au vaincu', function () {
    QuestionFactory::playableBank();
    $duel = playingDuel();
    [$a, $b] = [$duel->playerA, $duel->playerB];
    playAll($duel, $a, correct: true);
    playAll($duel, $b, correct: false);

    $card = showDuel($a, $duel->id)->json('data.duel.card');
    $won = DB::table('player_cards')->sole();

    expect($card)->toHaveKeys(['code', 'icon', 'name'])
        ->and(ownedCodes($a))->toBe([$card['code']])
        ->and($won->duel_id)->toBe($duel->id)
        ->and(showDuel($b, $duel->id)->json('data.duel.card'))->toBeNull()
        ->and(ownedCodes($b))->toBe([]);

    $inBook = collect(cardBook($a))->firstWhere('code', $card['code']);
    expect($inBook)->toMatchArray(['owned' => true, 'exclusive' => false, 'earned_at' => now()->utc()->toIso8601ZuluString()])
        ->and($this->actingAs($a, 'sanctum')->getJson('/api/v1/me')->json('data.cards_count'))->toBe(1);
});

it('donne une carte pour une victoire en différé, pas pour une défaite ni une égalité', function (array $recorded, bool $expected) {
    QuestionFactory::playableBank();
    $duel = asyncDuel($recorded);

    playAll($duel, $duel->playerA); // 1001 points

    expect(ownedCodes($duel->playerA) !== [])->toBe($expected)
        ->and(ownedCodes($duel->playerB))->toBe([]); // l'auteur de la partie enregistrée ne gagne rien
})->with([
    'victoire' => [array_fill(0, 7, 100), true],
    'défaite' => [array_fill(0, 7, 150), false],
    'égalité' => [array_fill(0, 7, 143), false],
]);

it('ne donne pas de carte pour une partie jouée seul, ni pour le défi du jour', function () {
    QuestionFactory::playableBank();
    $solo = playingDuel(['mode' => 'async', 'player_b_id' => null]);
    $daily = playingDuel([], Duel::factory()->daily(), count: 5);

    playAll($solo, $solo->playerA);
    playAll($daily, $daily->playerA, count: 5);

    expect(DB::table('player_cards')->count())->toBe(0);
});

it('ne donne jamais deux fois la même carte, ni une carte exclusive, et s\'arrête quand il les a toutes', function () {
    $player = gamer();

    foreach (range(1, 14) as $seed) { // dix cartes à gagner, quatorze victoires
        app(Cards::class)->award(Duel::factory()->create(['player_a_id' => $player->id, 'seed' => $seed * 7919]), $player);
    }

    expect(ownedCodes($player))->toBe(['cauri', 'pirogue', 'porte', 'raphia', 'requin', 'tata', 'tambour', 'masque', 'bouclier', 'calebasse']);
});

it('choisit la carte d\'après la graine du duel', function () {
    [$first, $second, $other] = [gamer(), gamer(), gamer()];
    $award = fn (Player $player, int $seed) => app(Cards::class)->award(Duel::factory()->create(['player_a_id' => $player->id, 'seed' => $seed]), $player);

    $award($first, 1003);
    $award($second, 1003);
    $award($other, 1004);

    expect(ownedCodes($second))->toBe(ownedCodes($first))
        ->and(ownedCodes($other))->not->toBe(ownedCodes($first));
});

it('exige un jeton pour lire le carnet', function () {
    $this->getJson('/api/v1/cards')->assertStatus(401);
});
