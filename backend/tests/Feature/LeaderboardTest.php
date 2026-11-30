<?php

use App\Models\Player;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\DB;

// Lot 2, tâches F1 à F3 : classements des villes et des joueurs.
// Les aides gamer(), playingDuel(), playAll() et activeSeason() sont dans les tests du duel.

beforeEach(fn () => $this->seed());

function cityBoard(Player $player, string $query = ''): array
{
    return test()->actingAs($player, 'sanctum')->getJson("/api/v1/leaderboards/cities{$query}")->assertOk()->json();
}

function playerBoard(Player $player, string $query = ''): array
{
    return test()->actingAs($player, 'sanctum')->getJson("/api/v1/leaderboards/players{$query}")->assertOk()->json();
}

function cityPoints(int $season, array $points): void
{
    foreach ($points as $city => $value) {
        DB::table('city_scores')->updateOrInsert(
            ['season_id' => $season, 'city' => $city],
            ['points' => $value, 'country' => config("duel.cities.{$city}.country"), 'kind' => config("duel.cities.{$city}.kind")],
        );
    }
}

// --- F1 : villes ---

it('classe les villes du Bénin et celles de la diaspora séparément, pour la saison active', function () {
    $season = activeSeason();
    cityPoints($season, ['Cotonou' => 300, 'Ouidah' => 500, 'Paris' => 80, 'Lagos' => 120]);
    $player = gamer(['city' => 'Ouidah']);

    expect(cityBoard($player, '?kind=home'))->toBe([
        'data' => [
            ['rank' => 1, 'city' => 'Ouidah', 'country' => 'BJ', 'points' => 500, 'mine' => true],
            ['rank' => 2, 'city' => 'Cotonou', 'country' => 'BJ', 'points' => 300, 'mine' => false],
            ['rank' => 3, 'city' => 'Abomey', 'country' => 'BJ', 'points' => 0, 'mine' => false],
            ['rank' => 4, 'city' => 'Abomey-Calavi', 'country' => 'BJ', 'points' => 0, 'mine' => false],
            ['rank' => 5, 'city' => 'Parakou', 'country' => 'BJ', 'points' => 0, 'mine' => false],
            ['rank' => 6, 'city' => 'Porto-Novo', 'country' => 'BJ', 'points' => 0, 'mine' => false],
        ],
        'meta' => ['season' => ['name' => 'Pré-saison'], 'next_cursor' => null, 'sponsor' => null],
    ])
        ->and(array_column(cityBoard($player, '?kind=diaspora')['data'], 'points', 'city'))
        ->toBe(['Lagos' => 120, 'Paris' => 80, 'Abidjan' => 0, 'Montréal' => 0]);
});

it('ouvre par défaut la ligue du joueur', function () {
    activeSeason();

    expect(array_column(cityBoard(gamer(['city' => 'Paris']))['data'], 'city'))->toContain('Paris')->not->toContain('Cotonou')
        ->and(array_column(cityBoard(gamer(['city' => 'Parakou']))['data'], 'city'))->toContain('Parakou')->not->toContain('Paris');
});

it('ne compte que les points de la saison active', function () {
    $past = DB::table('seasons')->insertGetId(['name' => 'Ancienne', 'starts_on' => '2026-01-01', 'ends_on' => '2026-02-01', 'status' => 'closed']);
    cityPoints($past, ['Cotonou' => 9000]);
    $player = gamer();

    $offSeason = cityBoard($player, '?kind=home');
    expect($offSeason['meta']['season'])->toBeNull()
        ->and(array_sum(array_column($offSeason['data'], 'points')))->toBe(0);

    cityPoints(activeSeason(), ['Cotonou' => 40]);
    expect(cityBoard($player, '?kind=home')['data'][0])->toMatchArray(['city' => 'Cotonou', 'points' => 40]);
});

it('montre les points d\'un duel dès qu\'il est fini', function () {
    QuestionFactory::playableBank();
    $duel = playingDuel(['season_id' => activeSeason()]);
    $viewer = gamer(['city' => 'Cotonou']);
    expect(cityBoard($viewer, '?kind=home')['data'][0]['points'])->toBe(0); // le classement est maintenant en cache

    playAll($duel, $duel->playerA, correct: true);  // Ouidah : 1001 / 10 = 100
    playAll($duel, $duel->playerB, correct: false);

    expect(cityBoard($viewer, '?kind=home')['data'][0])->toMatchArray(['rank' => 1, 'city' => 'Ouidah', 'points' => 100]);
});

it('refuse une ligue inconnue', function () {
    $this->actingAs(gamer(), 'sanctum')->getJson('/api/v1/leaderboards/cities?kind=monde')->assertStatus(422);
});

// --- F2 : joueurs ---

it('classe les joueurs par niveau, sans les comptes de l\'équipe ni les joueurs suspendus', function () {
    $third = gamer(['nickname' => 'Troisieme', 'elo' => 1100, 'city' => 'Paris']);
    gamer(['nickname' => 'Premiere', 'elo' => 1500]);
    gamer(['nickname' => 'Deuxieme', 'elo' => 1300]);
    gamer(['nickname' => 'Equipe', 'elo' => 1900, 'is_staff' => true]);
    gamer(['nickname' => 'Suspendu', 'elo' => 1800, 'status' => 'suspended']);

    $board = playerBoard($third);

    expect($board['data'])->toBe([
        ['rank' => 1, 'nickname' => 'Premiere', 'city' => 'Ouidah', 'elo' => 1500, 'me' => false],
        ['rank' => 2, 'nickname' => 'Deuxieme', 'city' => 'Ouidah', 'elo' => 1300, 'me' => false],
        ['rank' => 3, 'nickname' => 'Troisieme', 'city' => 'Paris', 'elo' => 1100, 'me' => true],
    ])
        ->and($board['meta'])->toMatchArray(['me' => ['rank' => 3, 'elo' => 1100], 'next_cursor' => null]);
});

it('pagine par curseur, vingt joueurs par page', function () {
    foreach (range(1, 25) as $i) {
        gamer(['elo' => 2000 - $i]); // 1999, 1998, …, 1975
    }
    $viewer = Player::where('elo', 1975)->sole();

    $first = playerBoard($viewer);
    $second = playerBoard($viewer, '?cursor='.$first['meta']['next_cursor']);

    expect($first['data'])->toHaveCount(20)
        ->and(array_column($first['data'], 'rank'))->toBe(range(1, 20))
        ->and($first['meta']['next_cursor'])->toBeString()
        ->and(array_column($second['data'], 'rank'))->toBe(range(21, 25))
        ->and(array_column($second['data'], 'elo'))->toBe([1979, 1978, 1977, 1976, 1975])
        ->and($second['data'][4]['me'])->toBeTrue()
        ->and($second['meta'])->toMatchArray(['me' => ['rank' => 25, 'elo' => 1975], 'next_cursor' => null]);
});

it('départage deux joueurs de même niveau toujours dans le même ordre', function () {
    $older = gamer(['elo' => 1200]);
    $newer = gamer(['elo' => 1200]);

    expect(playerBoard($older)['meta']['me']['rank'])->toBe(1)
        ->and(playerBoard($newer)['meta']['me']['rank'])->toBe(2);
});

it('ne donne pas de rang à un compte de l\'équipe', function () {
    expect(playerBoard(gamer(['is_staff' => true]))['meta']['me'])->toBeNull();
});

it('refuse un curseur illisible', function () {
    $this->actingAs(gamer(), 'sanctum')->getJson('/api/v1/leaderboards/players?cursor=nimporte-quoi')->assertStatus(422);
});

// --- F3 : cache en lecture, base comme source ---

it('recalcule les classements depuis la base à la demande', function () {
    $season = activeSeason();
    cityPoints($season, ['Cotonou' => 100]);
    $a = gamer(['nickname' => 'Avant', 'elo' => 1300]);
    $b = gamer(['nickname' => 'Apres', 'elo' => 1250]);
    cityBoard($a, '?kind=home');
    playerBoard($a);

    // La base change sans passer par le jeu (correction à la main, restauration d'une sauvegarde…)
    cityPoints($season, ['Cotonou' => 100, 'Parakou' => 700]);
    $b->forceFill(['elo' => 1600])->save();
    expect(cityBoard($a, '?kind=home')['data'][0]['city'])->toBe('Cotonou')   // encore l'ancien classement
        ->and(playerBoard($a)['data'][0]['nickname'])->toBe('Avant');

    $this->artisan('leaderboards:rebuild')->assertSuccessful();

    expect(cityBoard($a, '?kind=home')['data'][0])->toMatchArray(['city' => 'Parakou', 'points' => 700])
        ->and(playerBoard($a)['data'][0]['nickname'])->toBe('Apres');
});

it('rafraîchit de lui-même le classement des joueurs après trente secondes', function () {
    $a = gamer(['nickname' => 'Avant', 'elo' => 1300]);
    $b = gamer(['nickname' => 'Apres', 'elo' => 1250]);
    playerBoard($a);
    $b->forceFill(['elo' => 1600])->save();

    // Le rang du joueur connecté, lui, est toujours calculé à neuf.
    expect(playerBoard($a)['data'][0]['nickname'])->toBe('Avant')
        ->and(playerBoard($a)['meta']['me']['rank'])->toBe(2);

    $this->travel(31)->seconds();

    expect(playerBoard($a)['data'][0]['nickname'])->toBe('Apres');
});
