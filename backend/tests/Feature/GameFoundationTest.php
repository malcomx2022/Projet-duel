<?php

use App\Models\AuditLog;
use App\Models\Player;
use App\Services\Settings;
use Database\Factories\QuestionFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Lot 2, groupe A : schéma du moteur, banque de test, garde « joueur actif », comptes de l'équipe.

function engineDuel(array $overrides = []): string
{
    $id = (string) Str::ulid();
    DB::table('duels')->insert($overrides + [
        'id' => $id, 'mode' => 'live', 'player_a_id' => Player::factory()->create()->id, 'seed' => 42,
    ]);

    return $id;
}

function engineDailyChallenge(string $day = '2026-12-28'): int
{
    return DB::table('daily_challenges')->insertGetId(['played_on' => $day, 'question_ids' => '[1,2,3,4,5]']);
}

// --- A1 : migration d'ajout ---

it('ne garde qu\'un défi par jour et par pays', function () {
    engineDailyChallenge();

    expect(fn () => engineDailyChallenge())->toThrow(QueryException::class);
});

it('ne laisse qu\'une tentative du défi du jour par joueur', function () {
    $challenge = engineDailyChallenge();
    $player = Player::factory()->create()->id;
    engineDuel(['mode' => 'daily', 'daily_challenge_id' => $challenge, 'player_a_id' => $player]);

    expect(fn () => engineDuel(['mode' => 'daily', 'daily_challenge_id' => $challenge, 'player_a_id' => $player]))
        ->toThrow(QueryException::class);
});

it('laisse un joueur enchaîner les duels ordinaires', function () {
    $player = Player::factory()->create()->id;
    engineDuel(['player_a_id' => $player]);
    engineDuel(['player_a_id' => $player]);

    expect(DB::table('duels')->count())->toBe(2);
});

it('horodate l\'envoi d\'une question avant toute réponse', function () {
    $player = Player::factory()->create()->id;
    DB::table('duel_answers')->insert(['duel_id' => engineDuel(['player_a_id' => $player]), 'player_id' => $player, 'position' => 1]);

    $row = DB::table('duel_answers')->sole();
    expect($row->served_at)->not->toBeNull()
        ->and($row->answered_at)->toBeNull()
        ->and($row->elapsed_ms)->toBeNull();
});

it('refuse deux questions de même référence, mais accepte les questions sans référence', function () {
    $question = fn (?string $ref) => QuestionFactory::new()->create(['ref' => $ref]);

    $question(null);
    $question(null);
    $question('vodun-001');

    expect(fn () => $question('vodun-001'))->toThrow(QueryException::class);
});

it('pose les réglages du moteur sans toucher à ceux de la page Réglages', function () {
    $this->seed();
    $settings = app(Settings::class);

    expect(array_keys($settings->all()))->toEqualCanonicalizing([...Settings::KEYS, ...Settings::ENGINE_KEYS])
        ->and($settings->get('duel.search_seconds'))->toBe(10)
        ->and($settings->get('duel.resume_seconds'))->toBe(120)
        ->and($settings->get('duel.mix'))->toBe([2, 3, 2])
        ->and($settings->get('duel.elo_k'))->toBe(32)
        ->and($settings->get('daily.questions'))->toBe(5)
        ->and($settings->get('reports.suspend_after'))->toBe(3);
});

it('rend visibles les réglages ajoutés par le seeder, même cache déjà chargé', function () {
    $settings = app(Settings::class);
    DB::table('settings')->insert(['key' => 'duel.questions', 'value' => '7']);
    // Le cache est chargé, comme sur un serveur déjà en service, et il ne connaît pas encore ce réglage du seeder.
    // (La table n'est pas vide au départ : la migration du lot 3 y crée trois réglages.)
    expect($settings->all())->toHaveKey('duel.questions')->not->toHaveKey('duel.elo_k');

    $this->seed();

    expect($settings->get('duel.elo_k'))->toBe(32);
});

// --- A2 : banque de test ---

it('fabrique une banque jouable : chaque thème, chaque difficulté, deux langues', function () {
    $bank = QuestionFactory::playableBank()->load('translations');

    expect($bank)->toHaveCount(21)
        ->and($bank->pluck('theme')->unique()->values()->all())->toEqualCanonicalizing(config('duel.themes'))
        ->and($bank->countBy('difficulty')->all())->toBe([1 => 7, 2 => 7, 3 => 7])
        ->and($bank->pluck('status')->unique()->all())->toBe(['published']);

    $bank->each(function ($question) {
        expect($question->translations->pluck('locale')->all())->toEqualCanonicalizing(['fr', 'en'])
            ->and($question->translations->first()->answers)->toHaveCount(4);
    });
});

it('a un libellé français pour chaque thème', function () {
    expect(array_keys(__('admin.themes', locale: 'fr')))->toEqualCanonicalizing(config('duel.themes'));
});

// --- A3 : joueur suspendu ---

it('ferme le jeu à un joueur suspendu, sans toucher au point de santé', function () {
    // Le jeton a été émis quand le compte était actif ; la suspension est arrivée après.
    $player = Player::factory()->create();
    $token = $player->createToken('jeu')->plainTextToken;
    $player->forceFill(['status' => 'suspended'])->save();

    $this->withToken($token)->getJson('/api/v1/me')
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
    $this->getJson('/api/v1/health')->assertOk();
});

// --- A6 : comptes de l'équipe ---

it('marque puis démarque un compte de l\'équipe, avec une ligne au journal à chaque changement', function () {
    $player = Player::factory()->create(['nickname' => 'Equipe_01'])->refresh();
    expect($player->is_staff)->toBeFalse();

    $this->artisan('players:staff', ['player' => 'Equipe_01'])->assertSuccessful();
    expect($player->refresh()->is_staff)->toBeTrue();

    $this->artisan('players:staff', ['player' => 'Equipe_01'])->assertSuccessful(); // déjà marqué : rien de plus au journal
    $this->artisan('players:staff', ['player' => $player->id, '--remove' => true])->assertSuccessful();

    expect($player->refresh()->is_staff)->toBeFalse()
        ->and(AuditLog::where('action', 'player.staff_changed')->where('subject_id', $player->id)->count())->toBe(2);
});

it('demande l\'identifiant quand plusieurs joueurs portent le pseudo', function () {
    Player::factory()->count(2)->create(['nickname' => 'Koffi_229']);

    $this->artisan('players:staff', ['player' => 'Koffi_229'])->assertFailed();

    expect(Player::where('is_staff', true)->count())->toBe(0);
});

it('échoue sur un joueur inconnu', function () {
    $this->artisan('players:staff', ['player' => 'Personne'])->assertFailed();
});

it('ne laisse pas le client se déclarer compte de l\'équipe', function () {
    $this->postJson('/api/v1/players', ['nickname' => 'Malin_229', 'city' => 'Ouidah', 'is_staff' => true])->assertCreated();

    expect(Player::sole()->is_staff)->toBeFalse();
});
