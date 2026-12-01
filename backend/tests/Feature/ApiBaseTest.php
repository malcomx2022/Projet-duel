<?php

use App\Models\Player;
use App\Services\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

// Routes d'essai : le lot 1 n'a encore aucun point d'accès qui réponde 403, 409 ou 500.
function errorRoutes(): void
{
    Route::get('/api/v1/_test/abort/{status}', fn (int $status) => abort($status));
    Route::get('/api/v1/_test/crash', fn () => throw new RuntimeException('secret interne'));
}

// --- E1, E2 : JSON uniquement, format d'erreur ---

it('donne à chaque erreur le code stable du projet, au format du projet', function (int $status, string $code) {
    errorRoutes();

    // Le client de test de Symfony envoie « en-us » par défaut : on le vide pour tester le repli.
    $response = $this->withHeaders(['Accept-Language' => ''])
        ->get("/api/v1/_test/abort/{$status}")->assertStatus($status);

    expect($response->json())->toBe(['error' => [
        'code' => $code, 'message' => __("errors.{$code}", locale: 'fr'), 'details' => null,
    ]]);
})->with([[403, 'forbidden'], [404, 'not_found'], [409, 'conflict'], [429, 'rate_limited'], [418, 'http_error']]);

it('répond 405 method_not_allowed sur une méthode non prévue', function () {
    $this->post('/api/v1/me')->assertStatus(405)->assertJsonPath('error.code', 'method_not_allowed');
});

it('répond 500 server_error sans rien dire de l\'erreur interne', function () {
    errorRoutes();
    config(['app.debug' => false]);

    $response = $this->get('/api/v1/_test/crash')->assertStatus(500)->assertJsonPath('error.code', 'server_error');

    expect($response->getContent())->not->toContain('secret interne');
});

// --- E3 : langue ---

it('choisit la langue du message d\'après Accept-Language, avec repli sur le français', function (string $header, string $locale) {
    $this->withHeaders(['Accept-Language' => $header])
        ->getJson('/api/v1/me')
        ->assertStatus(401)
        ->assertJsonPath('error.message', __('errors.unauthenticated', locale: $locale));
})->with([
    'en-tête vide' => ['', 'fr'],
    'français' => ['fr', 'fr'],
    'anglais' => ['en', 'en'],
    'anglais régional' => ['en-US,en;q=0.9', 'en'],
    'préférence pondérée' => ['de;q=0.9,en;q=0.8,fr;q=0.1', 'en'],
    'langue non livrée' => ['de', 'fr'],
]);

it('traduit aussi l\'erreur d\'une route inconnue', function () {
    $this->withHeaders(['Accept-Language' => 'en'])
        ->get('/api/v1/inconnue')
        ->assertStatus(404)
        ->assertJsonPath('error.message', 'Resource not found.');
});

// --- E4 : maintenance ---

it('ferme l\'API en maintenance, sauf le point de santé', function () {
    $token = Player::factory()->create()->createToken('test')->plainTextToken;
    app(Settings::class)->set('maintenance', true);

    $this->withToken($token)->getJson('/api/v1/me')
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'maintenance');
    $this->postJson('/api/v1/players', ['nickname' => 'Koffi_229', 'city' => 'Ouidah'])->assertStatus(503);
    expect(Player::count())->toBe(1);

    $this->getJson('/api/v1/health')->assertOk();
    // Le lien de désabonnement d'un SMS déjà parti aboutit toujours.
    $this->postJson('/api/v1/notifications/unsubscribe', ['token' => 'inconnu.faux'])->assertNoContent();
    $this->get('/admin/login')->assertOk(); // l'équipe garde la main pour rouvrir le jeu
});

it('rouvre l\'API dès que la maintenance est levée', function () {
    $token = Player::factory()->create()->createToken('test')->plainTextToken;
    $settings = app(Settings::class);

    $settings->set('maintenance', true);
    $this->withToken($token)->getJson('/api/v1/me')->assertStatus(503);

    $settings->set('maintenance', false);
    $this->withToken($token)->getJson('/api/v1/me')->assertOk();
});

// --- E5 : santé ---

it('répond 200 avec l\'état de chaque service', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson(['data' => ['database' => 'ok', 'cache' => 'ok', 'queue' => 'ok']]);
});

it('répond 503 et nomme le service en panne', function () {
    Cache::shouldReceive('put')->andThrow(new RuntimeException('cache injoignable'));

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertExactJson(['data' => ['database' => 'ok', 'cache' => 'down', 'queue' => 'ok']]);
});

// --- E6 : contrat ---

it('décrit dans openapi.yaml exactement les routes de l\'API', function () {
    $spec = Yaml::parseFile(base_path('openapi.yaml'));

    $documented = collect($spec['paths'])
        ->flatMap(fn (array $operations, string $path) => collect($operations)->keys()
            ->map(fn (string $method) => strtoupper($method).' /api/v1'.$path));

    $real = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn ($route) => collect($route->methods())->reject(fn ($m) => $m === 'HEAD')
            ->map(fn (string $method) => $method.' /'.$route->uri()));

    expect($spec['openapi'])->toStartWith('3.')
        ->and($documented->sort()->values()->all())->toBe($real->sort()->values()->all());
});
