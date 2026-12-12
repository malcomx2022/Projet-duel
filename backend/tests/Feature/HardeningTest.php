<?php

use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Season;
use App\Services\Audit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

// Durcissement avant production (lot 4, groupe C).

const PROXY = '10.0.0.1';

function register($test, string $forwardedFor, string $from = '127.0.0.1')
{
    return $test->withServerVariables(['REMOTE_ADDR' => $from])
        ->withHeaders(['X-Forwarded-For' => $forwardedFor])
        ->postJson('/api/v1/players', ['nickname' => 'Koffi_229', 'city' => 'Ouidah']);
}

function hSeason(string $status, string $startsOn = '2026-12-28', string $endsOn = '2027-01-17', string $name = 'Vodun'): Season
{
    return Season::forceCreate(['name' => $name, 'starts_on' => $startsOn, 'ends_on' => $endsOn, 'status' => $status]);
}

// --- C3 : proxys de confiance ---

it('ignore X-Forwarded-For quand la requête ne vient pas d\'un proxy de confiance', function () {
    config(['duel.player_creation_per_hour' => 1]);

    register($this, '203.0.113.1')->assertCreated();
    // Changer l'en-tête ne donne pas une nouvelle adresse : la limite tient.
    register($this, '203.0.113.2')->assertStatus(429);
});

it('compte les limites par adresse du joueur, pas par adresse du proxy', function () {
    config(['trustedproxy.proxies' => PROXY, 'duel.player_creation_per_hour' => 1]);

    register($this, '203.0.113.1', PROXY)->assertCreated();
    register($this, '203.0.113.2', PROXY)->assertCreated(); // autre joueur derrière le même proxy
    register($this, '203.0.113.1', PROXY)->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
});

it('ne croit pas un en-tête forgé qui prétend venir de derrière le proxy', function () {
    config(['trustedproxy.proxies' => PROXY, 'duel.player_creation_per_hour' => 1]);

    // Requêtes directes (pas depuis le proxy) : l'en-tête est ignoré, les deux comptent pour la même adresse.
    register($this, '203.0.113.1', '198.51.100.9')->assertCreated();
    register($this, '203.0.113.2', '198.51.100.9')->assertStatus(429);
});

it('écrit au journal l\'adresse du membre de l\'équipe, pas celle du proxy', function () {
    config(['trustedproxy.proxies' => PROXY]);
    Route::get('/_test/audit', fn () => Audit::record('test.ip')->ip);

    $this->actingAs(AdminUser::factory()->create(), 'admin')
        ->withServerVariables(['REMOTE_ADDR' => PROXY])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
        ->get('/_test/audit')
        ->assertOk()
        ->assertSee('203.0.113.7');

    expect(AuditLog::where('action', 'test.ip')->value('ip'))->toBe('203.0.113.7');
});

// --- C4 : limite de débit générale sur les routes du jeu ---

it('répond 429 rate_limited au-delà de la limite générale, pour ce joueur seulement', function () {
    config(['duel.requests_per_minute' => 3]);
    $token = Player::factory()->create()->createToken('game')->plainTextToken;
    $other = Player::factory()->create()->createToken('game')->plainTextToken;

    foreach (range(1, 3) as $i) {
        $this->withToken($token)->getJson('/api/v1/cards')->assertOk();
    }

    $this->withToken($token)->getJson('/api/v1/cards')
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('Retry-After');

    // La limite est par joueur : un autre joueur, même adresse, n'est pas gêné.
    $this->app['auth']->forgetGuards();
    $this->withToken($other)->getJson('/api/v1/cards')->assertOk();
});

it('couvre toutes les routes du jeu qui demandent un jeton', function () {
    $game = collect(Route::getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/') && in_array('auth:sanctum', $route->gatherMiddleware(), true))
        ->reject(fn ($route) => $route->uri() === 'api/v1/broadcasting/auth');

    expect($game)->not->toBeEmpty();
    $game->each(fn ($route) => expect(in_array('throttle:game', $route->gatherMiddleware(), true))->toBeTrue("{$route->uri()} n'a pas la limite générale"));
});

it('ne limite pas le contrôle de santé', function () {
    config(['duel.requests_per_minute' => 1]);

    foreach (range(1, 3) as $i) {
        $this->getJson('/api/v1/health')->assertOk();
    }
});

// --- C5 : corrections retenues après la revue de sécurité ---
// Les aides pvPlayer(), pvRequest(), pvConfirm(), pvCode() et PV_PHONE sont dans PhoneVerificationTest.php.

it('déconnecte les anciens appareils quand un joueur retrouve son compte (S2)', function () {
    $this->seed();
    Queue::fake();
    $owner = pvPlayer(['phone' => PV_PHONE, 'phone_verified_at' => now()]);
    $lost = $owner->createToken('game')->plainTextToken; // le téléphone perdu ou volé
    $guest = pvPlayer();

    pvRequest($guest);
    $new = pvConfirm($guest, pvCode())->assertOk()->assertJsonPath('data.recovered', true)->json('data.token');

    $this->app['auth']->forgetGuards();
    $this->withToken($lost)->getJson('/api/v1/me')->assertStatus(401);

    $this->app['auth']->forgetGuards();
    $this->withToken($new)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.player.id', $owner->id);

    expect($owner->tokens()->count())->toBe(1);
});

it('refuse une demande de code tant que les plafonds sont en cours de comptage, sans rien envoyer (S4)', function () {
    $this->seed();
    Queue::fake();
    $player = pvPlayer();

    // Une autre demande tient le verrou : celle-ci ne passe pas le contrôle en même temps qu'elle.
    $held = Cache::lock('sms:plafonds', 30);
    expect($held->get())->toBeTrue();

    pvRequest($player)->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
    Queue::assertNothingPushed();

    // Verrou rendu : la demande passe, et le refus précédent n'a compté dans aucun plafond.
    $held->release();
    foreach (range(1, 3) as $i) {
        pvRequest($player)->assertStatus(202);
    }
    pvRequest($player)->assertStatus(429); // plafond de 3 codes par numéro et par jour
});

it('rend le verrou des plafonds après chaque demande, acceptée ou refusée', function () {
    $this->seed();
    Queue::fake();

    pvRequest(pvPlayer())->assertStatus(202);
    pvRequest(pvPlayer(), 'bonjour')->assertStatus(422);

    expect(Cache::lock('sms:plafonds', 1)->get())->toBeTrue();
});

// --- C6 : activation automatique de la saison ---

it('active la saison programmée à minuit, heure de Cotonou, et l\'écrit au journal', function () {
    $season = hSeason('scheduled');

    // 27 décembre 23 h 30 à Cotonou : pas encore.
    $this->travelTo(Carbon::parse('2026-12-27 23:30', 'Africa/Porto-Novo'));
    $this->artisan('seasons:activate-due')->assertSuccessful();
    expect($season->refresh()->status)->toBe('scheduled');

    // 28 décembre 00 h 00 à Cotonou, encore le 27 en UTC.
    $this->travelTo(Carbon::parse('2026-12-28 00:00', 'Africa/Porto-Novo'));
    $this->artisan('seasons:activate-due')->expectsOutputToContain('activée')->assertSuccessful();
    expect($season->refresh()->status)->toBe('active');

    $log = AuditLog::where('action', 'season.updated')->where('subject_id', (string) $season->id)->sole();
    expect($log->actor_type)->toBe('console')
        ->and($log->before)->toEqual(['status' => 'scheduled'])
        ->and($log->after)->toEqual(['name' => 'Vodun', 'status' => 'active']);
});

it('rattrape une saison commencée si le serveur était arrêté à minuit', function () {
    $season = hSeason('scheduled');

    $this->travelTo(Carbon::parse('2026-12-30 09:00', 'Africa/Porto-Novo'));
    $this->artisan('seasons:activate-due');

    expect($season->refresh()->status)->toBe('active');
});

it('ne fait rien si une autre saison est encore active, et le dit à l\'équipe', function () {
    Log::spy();
    $running = hSeason('active', '2026-11-01', '2026-12-27', 'Précédente');
    $season = hSeason('scheduled');

    $this->travelTo(Carbon::parse('2026-12-28 00:00', 'Africa/Porto-Novo'));
    $this->artisan('seasons:activate-due')->assertSuccessful();

    expect($season->refresh()->status)->toBe('scheduled')
        ->and($running->refresh()->status)->toBe('active')
        ->and(AuditLog::where('action', 'season.updated')->count())->toBe(0);
    // Niveau erreur : le canal « team » le transmet sur Telegram et Discord.
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message) => str_contains($message, '« Vodun » non activée'));

    // Le passage suivant (15 minutes plus tard) ne le redit qu'au journal du serveur ; le lendemain, l'équipe est relancée.
    $this->travel(15)->minutes();
    $this->artisan('seasons:activate-due')->assertSuccessful();
    Log::shouldHaveReceived('error')->once();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, '« Vodun » non activée'));

    $this->travelTo(Carbon::parse('2026-12-29 00:00', 'Africa/Porto-Novo'));
    $this->artisan('seasons:activate-due')->assertSuccessful();
    Log::shouldHaveReceived('error')->twice();
});

it('n\'active ni un brouillon, ni une saison dont la période est passée', function () {
    $draft = hSeason('draft');
    $past = hSeason('scheduled', '2026-10-01', '2026-10-31', 'Passée');

    $this->travelTo(Carbon::parse('2026-12-28 12:00', 'Africa/Porto-Novo'));
    $this->artisan('seasons:activate-due')->assertSuccessful();

    expect($draft->refresh()->status)->toBe('draft')->and($past->refresh()->status)->toBe('scheduled');
});

it('se relance sans effet une fois la saison active', function () {
    $season = hSeason('scheduled');
    $this->travelTo(Carbon::parse('2026-12-28 00:00', 'Africa/Porto-Novo'));

    $this->artisan('seasons:activate-due');
    $this->artisan('seasons:activate-due')->assertSuccessful();

    expect($season->refresh()->status)->toBe('active')
        ->and(AuditLog::where('action', 'season.updated')->count())->toBe(1);
});

it('planifie l\'activation toutes les quinze minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'seasons:activate-due'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('*/15 * * * *');
});
