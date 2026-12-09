<?php

use App\Models\AdminUser;
use App\Models\Player;
use Illuminate\Support\Facades\DB;

function newPlayer(array $overrides = []): array
{
    return $overrides + ['nickname' => 'Koffi_229', 'city' => 'Ouidah', 'locale' => 'fr', 'device_hash' => 'abc123'];
}

// --- C1 : POST /api/v1/players ---

it('crée un joueur invité au format du contrat, avec un jeton utilisable', function () {
    $response = $this->postJson('/api/v1/players', newPlayer())->assertCreated();

    $player = $response->json('data.player');
    expect(array_keys($player))->toBe(['id', 'nickname', 'city', 'country', 'locale', 'elo', 'streak_days', 'phone_verified'])
        ->and($player)->toMatchArray([
            'nickname' => 'Koffi_229', 'city' => 'Ouidah', 'country' => 'BJ', 'locale' => 'fr',
            'elo' => 1200, 'streak_days' => 0, 'phone_verified' => false,
        ])
        ->and(strlen($player['id']))->toBe(26);

    $this->withToken($response->json('data.token'))
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.player.id', $player['id']);
});

it('accepte les pseudos de 3 à 20 caractères', function (string $nickname) {
    $this->postJson('/api/v1/players', newPlayer(['nickname' => $nickname]))->assertCreated();
})->with(['3 caractères' => 'Abi', '20 caractères' => str_repeat('a', 20), 'accents et espace' => 'Sèna la Reine']);

it('refuse une saisie invalide avec le code validation_failed', function (array $overrides, string $field) {
    $this->postJson('/api/v1/players', newPlayer($overrides))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['code', 'message', 'details' => [$field]]]);

    expect(Player::count())->toBe(0);
})->with([
    'pseudo de 2 caractères' => [['nickname' => 'ab'], 'nickname'],
    'pseudo de 21 caractères' => [['nickname' => str_repeat('a', 21)], 'nickname'],
    'pseudo absent' => [['nickname' => null], 'nickname'],
    'pseudo avec balisage' => [['nickname' => '<b>Koffi</b>'], 'nickname'],
    'ville hors liste' => [['city' => 'Atlantide'], 'city'],
    'langue non livrée' => [['locale' => 'de'], 'locale'],
]);

it('déduit le pays de la ville, y compris pour la diaspora', function (string $city, string $country) {
    $this->postJson('/api/v1/players', newPlayer(['city' => $city]))
        ->assertCreated()
        ->assertJsonPath('data.player.country', $country);
})->with([['Cotonou', 'BJ'], ['Paris', 'FR'], ['Montréal', 'CA'], ['Lagos', 'NG']]);

it('laisse deux joueurs prendre le même pseudo', function () {
    $this->postJson('/api/v1/players', newPlayer())->assertCreated();
    $this->postJson('/api/v1/players', newPlayer())->assertCreated();

    expect(Player::where('nickname', 'Koffi_229')->count())->toBe(2);
});

it('ne laisse pas le client choisir son niveau ni son statut', function () {
    $this->postJson('/api/v1/players', newPlayer(['elo' => 3000, 'status' => 'suspended', 'country' => 'FR']))
        ->assertCreated()
        ->assertJsonPath('data.player.elo', 1200)
        ->assertJsonPath('data.player.country', 'BJ');

    expect(Player::sole()->status)->toBe('active');
});

// --- C2 : GET /api/v1/me ---

it('renvoie le profil, le nombre de cartes et la saison', function () {
    $this->seed();
    $player = Player::factory()->create();
    DB::table('player_cards')->insert([
        'player_id' => $player->id, 'card_id' => DB::table('cards')->value('id'), 'earned_at' => now(),
    ]);

    $this->withToken($player->createToken('game')->plainTextToken)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertExactJson(['data' => [
            'player' => [
                'id' => $player->id, 'nickname' => $player->nickname, 'city' => 'Ouidah', 'country' => 'BJ',
                'locale' => 'fr', 'elo' => 1200, 'streak_days' => 0, 'phone_verified' => false,
            ],
            'cards_count' => 1,
            'season' => ['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'sponsor' => null],
            'features' => [], // toutes coupées au départ (lot 3)
            'notifications' => ['opt_in' => false, 'push_key' => null], // aucun accord par défaut, aucune clé VAPID (lot 8)
        ]]);
});

it('répond 401 unauthenticated sans jeton valide', function (?string $token) {
    $request = $token ? $this->withToken($token) : $this;

    $request->getJson('/api/v1/me')
        ->assertStatus(401)
        ->assertExactJson(['error' => ['code' => 'unauthenticated', 'message' => 'Connexion requise.', 'details' => null]]);
})->with(['sans jeton' => null, 'jeton inventé' => '1|nimportequoi']);

it('répond 401 en JSON même si le client ne demande pas du JSON', function () {
    $this->get('/api/v1/me')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('répond 422 en JSON même si le client ne demande pas du JSON', function () {
    $this->post('/api/v1/players', ['nickname' => 'ab'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
});

it('refuse le jeton d\'un joueur supprimé', function () {
    $player = Player::factory()->create();
    $token = $player->createToken('game')->plainTextToken;
    $player->delete();

    $this->withToken($token)->getJson('/api/v1/me')->assertStatus(401);
});

it('n\'ouvre pas l\'API du jeu à un membre de l\'équipe connecté au panneau', function () {
    $this->actingAs(AdminUser::factory()->create(), 'admin')
        ->getJson('/api/v1/me')
        ->assertStatus(401);
});

// --- C3 : limite de création par adresse IP ---

it('laisse s\'inscrire plus de trente joueurs par heure derrière la même adresse d\'opérateur mobile', function () {
    foreach (range(1, 31) as $n) {
        $this->postJson('/api/v1/players', newPlayer())->assertCreated();
    }

    expect(config('duel.player_creation_per_hour'))->toBeGreaterThanOrEqual(300);
});

it('répond 429 rate_limited au-delà de la limite, pour cette adresse seulement', function () {
    config(['duel.player_creation_per_hour' => 2]);

    $this->postJson('/api/v1/players', newPlayer())->assertCreated();
    $this->postJson('/api/v1/players', newPlayer())->assertCreated();

    $this->postJson('/api/v1/players', newPlayer())
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('Retry-After');

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->postJson('/api/v1/players', newPlayer())
        ->assertCreated();

    expect(Player::count())->toBe(3);
});

// --- Format d'erreur ---

it('répond 404 not_found en JSON sur une route inconnue de l\'API', function () {
    $this->get('/api/v1/inconnue')
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});
