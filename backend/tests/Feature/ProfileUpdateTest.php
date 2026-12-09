<?php

use App\Models\Player;
use App\Services\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Lot 2, tâche F7 : PATCH /me, changer de ville ou de langue.

beforeEach(fn () => $this->seed());

function updateMe(Player $player, array $body): TestResponse
{
    return test()->actingAs($player, 'sanctum')->patchJson('/api/v1/me', $body);
}

it('change la ville du joueur, et son pays avec elle', function () {
    $player = gamer(['city' => 'Ouidah']);

    $response = updateMe($player, ['city' => 'Paris'])->assertOk();

    expect($response->json('data.player'))->toMatchArray(['id' => $player->id, 'city' => 'Paris', 'country' => 'FR'])
        ->and(array_keys($response->json('data')))->toBe(['player', 'cards_count', 'season', 'features', 'notifications']) // même forme que GET /me
        ->and($player->refresh()->only(['city', 'country']))->toBe(['city' => 'Paris', 'country' => 'FR']);
});

it('ne propose que le français au lancement, et la migration le règle sans toucher un choix de l\'équipe', function () {
    // Données de départ : français seul (revue du 9 décembre).
    expect(app(Settings::class)->get('locales'))->toBe(['fr']);
    updateMe(gamer(), ['locale' => 'en'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['locale']]]);

    $migration = require database_path('migrations/2026_12_09_000001_launch_in_french_only.php');
    $locales = fn () => json_decode(DB::table('settings')->where('key', 'locales')->value('value'), true);

    // Une base remplie avant la revue : l'anglais coché par défaut est retiré.
    DB::table('settings')->where('key', 'locales')->update(['value' => json_encode(['fr', 'en'])]);
    $migration->up();
    expect($locales())->toBe(['fr']);

    // Un réglage changé par l'équipe n'est pas touché.
    DB::table('settings')->where('key', 'locales')->update(['value' => json_encode(['en', 'fr'])]);
    $migration->up();
    expect($locales())->toBe(['en', 'fr']);
});

it('change la langue du joueur, une fois l\'anglais coché dans Réglages', function () {
    app(Settings::class)->set('locales', ['fr', 'en']);
    $player = gamer();

    updateMe($player, ['locale' => 'en'])->assertOk()->assertJsonPath('data.player.locale', 'en');

    expect($player->refresh()->only(['locale', 'city']))->toBe(['locale' => 'en', 'city' => 'Ouidah']);
});

it('refuse une ville hors liste ou une langue non active', function (array $body, string $field) {
    app(Settings::class)->set('locales', ['fr']);
    $player = gamer();

    updateMe($player, $body)->assertStatus(422)->assertJsonStructure(['error' => ['details' => [$field]]]);

    expect($player->refresh()->only(['city', 'locale']))->toBe(['city' => 'Ouidah', 'locale' => 'fr']);
})->with([
    'ville inconnue' => [['city' => 'Atlantide'], 'city'],
    'ville vide' => [['city' => ''], 'city'],
    'langue décochée dans les réglages' => [['locale' => 'en'], 'locale'],
    'langue inconnue' => [['locale' => 'de'], 'locale'],
]);

it('ne laisse rien changer d\'autre que la ville et la langue', function () {
    $player = gamer(['nickname' => 'Koffi_229']);

    updateMe($player, [
        'city' => 'Cotonou', 'elo' => 3000, 'nickname' => 'Tricheur', 'is_staff' => true,
        'status' => 'active', 'streak_days' => 99, 'country' => 'US', 'phone_verified_at' => now()->toIso8601String(),
    ])->assertOk();

    expect($player->refresh()->only(['city', 'country', 'elo', 'nickname', 'is_staff', 'streak_days', 'phone_verified_at']))->toBe([
        'city' => 'Cotonou', 'country' => 'BJ', 'elo' => 1200, 'nickname' => 'Koffi_229', 'is_staff' => false,
        'streak_days' => 0, 'phone_verified_at' => null,
    ]);
});

it('refuse un visiteur et un joueur suspendu', function () {
    $this->patchJson('/api/v1/me', ['city' => 'Paris'])->assertStatus(401);

    updateMe(gamer(['status' => 'suspended']), ['city' => 'Paris'])->assertStatus(403);
});
