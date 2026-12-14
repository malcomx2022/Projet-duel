<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Duels\Pages\ManageDuels;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\CheatFlag;
use App\Models\Duel;
use App\Models\DuelAnswer;
use App\Models\Player;
use App\Models\Question;
use App\Models\Season;
use App\Services\AntiCheat;
use App\Services\DuelEngine;
use App\Services\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Lot 3, groupe F : module « Duels et anti-triche » et détection automatique (docs/plans/lot-3.md).

beforeEach(fn () => $this->seed());

function dlMember(AdminRole $role = AdminRole::Support): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

// Duel direct fini entre deux joueurs.
function dlDuel(array $attributes = []): Duel
{
    return Duel::factory()->create($attributes + ['state' => 'finished', 'finished_at' => now(), 'score_a' => 812, 'score_b' => 740]);
}

function dlFlag(Duel $duel, string $rule = 'loop', array $detail = ['count' => 37], string $decision = 'pending'): CheatFlag
{
    return CheatFlag::create(['duel_id' => $duel->id, 'rule' => $rule, 'detail' => $detail, 'decision' => $decision]);
}

// Réponses d'un joueur aux $count premières questions, toutes en $ms millisecondes.
function dlAnswers(Duel $duel, string $playerId, int $count, int $ms, bool $answered = true, int $from = 1): void
{
    foreach (range($from, $from + $count - 1) as $position) {
        DuelAnswer::create([
            'duel_id' => $duel->id, 'player_id' => $playerId, 'position' => $position,
            'answer_index' => $answered ? 0 : null, 'is_correct' => $answered, 'points' => $answered ? 100 : 0,
            'elapsed_ms' => $ms, 'served_at' => now()->subSeconds(30), 'answered_at' => now()->subSeconds(20),
        ]);
    }
}

function dlFlags(Duel $duel): array
{
    return CheatFlag::where('duel_id', $duel->id)->get()->mapWithKeys(fn (CheatFlag $flag) => [$flag->rule => $flag->detail])->all();
}

// --- Droits ---

it('ouvre le module au support et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(dlMember($role), 'admin')->get('/admin/duels')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Support, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Sales, 403],
]);

// --- F3 : liste ---

it('affiche les colonnes, les alertes et les statuts de la démo', function () {
    $a = Player::factory()->create(['nickname' => 'Turbo_Quiz']);
    $b = Player::factory()->create(['nickname' => 'Turbo_Quiz2']);
    dlFlag(dlDuel(['player_a_id' => $a->id, 'player_b_id' => $b->id, 'score_a' => 1050, 'score_b' => 0]));
    dlFlag(dlDuel(['mode' => 'async']), 'fast_answers', ['player_id' => $a->id, 'count' => 5, 'ms' => 400]);
    dlDuel(['state' => 'cancelled']);
    dlDuel();

    $this->actingAs(dlMember(), 'admin')
        ->get('/admin/duels')
        ->assertSeeInOrder(['Duels et anti-triche', 'Date', 'Joueur A', 'Joueur B', 'Mode', 'Score', 'Alerte', 'Statut'])
        ->assertSee([
            'Turbo_Quiz', 'Turbo_Quiz2', 'Direct', 'Différé', '1050 – 0', '812 – 740',
            '37 duels entre les deux mêmes comptes en une heure', '5 réponses en moins de 400 ms',
            'Suspect', 'Terminé', 'Annulé',
        ]);
});

it('ne liste que les duels clos, et filtre par statut', function () {
    $this->actingAs(dlMember(), 'admin');
    $suspect = dlDuel();
    dlFlag($suspect);
    $cleared = dlDuel();
    dlFlag($cleared, decision: 'cleared');
    $cancelled = dlDuel(['state' => 'cancelled']);
    $playing = Duel::factory()->create();
    // Recherche abandonnée (Matchmaker, compte supprimé) : jamais jouée, pas un duel annulé (revue du 12 décembre).
    $abandoned = Duel::factory()->create(['state' => 'cancelled', 'finished_at' => null]);

    Livewire::test(ManageDuels::class)
        ->assertCanSeeTableRecords([$suspect, $cleared, $cancelled])
        ->assertCanNotSeeTableRecords([$playing, $abandoned])
        ->filterTable('status', 'suspect')
        ->assertCanSeeTableRecords([$suspect])
        ->assertCanNotSeeTableRecords([$cleared, $cancelled])
        ->filterTable('status', 'finished')
        ->assertCanSeeTableRecords([$cleared])
        ->assertCanNotSeeTableRecords([$suspect, $cancelled])
        ->filterTable('status', 'cancelled')
        ->assertCanSeeTableRecords([$cancelled])
        ->assertCanNotSeeTableRecords([$suspect, $cleared]);
});

it('ne propose une décision que sur un duel suspect, et rien d\'autre', function () {
    $this->actingAs(dlMember(), 'admin');
    $suspect = dlDuel();
    dlFlag($suspect);
    $normal = dlDuel();
    $cancelled = dlDuel(['state' => 'cancelled']);
    dlFlag($cancelled, decision: 'cancelled');
    $page = Livewire::test(ManageDuels::class);

    foreach (['cancel', 'clear'] as $action) {
        $page->assertActionVisible(TestAction::make($action)->table($suspect))
            ->assertActionHidden(TestAction::make($action)->table($normal))
            ->assertActionHidden(TestAction::make($action)->table($cancelled));
    }

    $page->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($suspect))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($suspect));
});

// --- F1 : comptes en boucle ---

it('signale les deux mêmes comptes qui enchaînent les duels en une heure', function (int $earlier, bool $flagged) {
    [$a, $b] = Player::factory()->count(2)->create();

    foreach (range(1, $earlier) as $i) {
        // Dans un sens ou dans l'autre, c'est la même paire.
        dlDuel($i % 2 ? ['player_a_id' => $a->id, 'player_b_id' => $b->id] : ['player_a_id' => $b->id, 'player_b_id' => $a->id]);
    }
    dlDuel(['player_a_id' => $a->id, 'player_b_id' => $b->id, 'finished_at' => now()->subMinutes(61)]); // trop ancien
    dlDuel(['player_a_id' => $a->id]);                                                                   // autre adversaire
    dlDuel(['player_a_id' => $a->id, 'player_b_id' => $b->id, 'mode' => 'challenge']);                  // défi par lien : ne compte pas

    $duel = dlDuel(['player_a_id' => $a->id, 'player_b_id' => $b->id]);
    app(AntiCheat::class)->inspect($duel);

    expect(dlFlags($duel))->toBe($flagged ? ['loop' => ['count' => $earlier + 1]] : []);
})->with([
    'quatrième duel de l\'heure : rien' => [3, false],
    'cinquième duel de l\'heure : alerte' => [4, true],
    'neuvième duel de l\'heure' => [8, true],
]);

it('lit le seuil des comptes en boucle dans les réglages', function () {
    app(Settings::class)->set('anticheat.pair_per_hour', 2);
    [$a, $b] = Player::factory()->count(2)->create();
    dlDuel(['player_a_id' => $a->id, 'player_b_id' => $b->id]);

    $duel = dlDuel(['player_a_id' => $b->id, 'player_b_id' => $a->id]);
    app(AntiCheat::class)->inspect($duel);

    expect(dlFlags($duel))->toBe(['loop' => ['count' => 2]]);
});

it('ne voit pas de boucle dans un défi par lien ni dans un défi du jour', function (array $attributes) {
    app(Settings::class)->set('anticheat.pair_per_hour', 1);

    $duel = dlDuel($attributes);
    app(AntiCheat::class)->inspect($duel);

    expect(dlFlags($duel))->toBe([]);
})->with([
    'défi par lien' => [['mode' => 'challenge']],
    'défi du jour' => [['mode' => 'daily', 'player_b_id' => null]],
]);

// --- F2 : réponses trop rapides ---

it('signale un joueur qui répond plusieurs fois sous le temps de lecture', function (int $fast, int $ms, bool $answered, bool $flagged) {
    $duel = dlDuel();
    dlAnswers($duel, $duel->player_a_id, $fast, $ms, $answered);
    dlAnswers($duel, $duel->player_a_id, 7 - $fast, 2500, from: $fast + 1);
    dlAnswers($duel, $duel->player_b_id, 7, 3000);

    app(AntiCheat::class)->inspect($duel);

    expect(dlFlags($duel))->toEqual($flagged ? ['fast_answers' => ['player_id' => $duel->player_a_id, 'count' => $fast, 'ms' => 400]] : []);
})->with([
    'deux réponses rapides : rien' => [2, 200, true, false],
    'trois réponses rapides : alerte' => [3, 200, true, true],
    'cinq réponses rapides' => [5, 399, true, true],
    'à 400 ms tout juste : rien' => [5, 400, true, false],
    'des temps écoulés ne sont pas des réponses' => [5, 200, false, false],
]);

it('lit le seuil des réponses rapides dans les réglages', function () {
    app(Settings::class)->set('anticheat.fast_answers', 1);
    app(Settings::class)->set('duel.min_ms', 1000);
    $duel = dlDuel();
    dlAnswers($duel, $duel->player_b_id, 1, 900);

    app(AntiCheat::class)->inspect($duel);

    expect(dlFlags($duel))->toEqual(['fast_answers' => ['player_id' => $duel->player_b_id, 'count' => 1, 'ms' => 1000]]);
});

// --- F4 : le moteur signale à la clôture, et l'annulation rend tout ---

it('retrouve exactement l\'état d\'avant un duel suspect quand on l\'annule', function () {
    $this->actingAs($member = dlMember(), 'admin');
    $season = Season::forceCreate(['name' => 'Vodun bis', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-28', 'status' => 'active']);
    $a = Player::factory()->create(['city' => 'Ouidah', 'elo' => 1250]);
    $b = Player::factory()->create(['city' => 'Cotonou', 'elo' => 1190]);
    foreach (['Ouidah' => 500, 'Cotonou' => 300] as $city => $points) {
        DB::table('city_scores')->insert(['season_id' => $season->id, 'city' => $city, 'points' => $points, 'created_at' => now(), 'updated_at' => now()]);
    }

    // Un duel direct que le joueur A termine en répondant à tout en 100 ms : le moteur le clôt à la lecture.
    $duel = Duel::factory()->create(['player_a_id' => $a->id, 'player_b_id' => $b->id, 'season_id' => $season->id, 'score_a' => 700, 'score_b' => 0]);
    foreach (Question::factory()->published()->count(7)->create() as $index => $question) {
        $duel->questions()->attach($question->id, ['position' => $index + 1]);
    }
    dlAnswers($duel, $a->id, 7, 100);
    dlAnswers($duel, $b->id, 7, 3000, answered: false);

    $snapshot = fn (): array => [
        'elo' => [$a->refresh()->elo, $b->refresh()->elo],
        'cities' => DB::table('city_scores')->where('season_id', $season->id)->orderBy('city')->pluck('points', 'city')->all(),
        'cards' => DB::table('player_cards')->count(),
    ];
    $before = $snapshot();

    $duel = app(DuelEngine::class)->refresh($duel);

    $after = $snapshot();
    expect($duel->state)->toBe('finished')
        ->and(dlFlags($duel))->toEqual(['fast_answers' => ['player_id' => $a->id, 'count' => 7, 'ms' => 400]])
        // Le duel a bien changé quelque chose : niveaux, ville du vainqueur, carte gagnée.
        ->and($after['elo'][0])->toBeGreaterThan(1250)
        ->and($after['elo'][1])->toBeLessThan(1190)
        ->and($after['cities'])->toBe(['Cotonou' => 300, 'Ouidah' => 570])
        ->and($after['cards'])->toBe(1);

    Livewire::test(ManageDuels::class)
        ->callAction(TestAction::make('cancel')->table($duel))
        ->assertNotified('Duel annulé, niveaux et points restitués');

    $log = AuditLog::where('action', 'duel.cancelled')->sole();
    expect($snapshot())->toBe($before)
        ->and($duel->refresh()->state)->toBe('cancelled')
        ->and(CheatFlag::where('duel_id', $duel->id)->sole()->decision)->toBe('cancelled')
        ->and($log->actor_id)->toBe((string) $member->id)
        ->and($log->subject_id)->toBe($duel->id)
        ->and($log->after)->toEqual([
            'state' => 'cancelled', 'elo_a' => -$duel->elo_delta_a, 'elo_b' => -$duel->elo_delta_b, 'city_points_a' => -70, 'cards' => -1,
        ]);
});

it('ne touche pas aux niveaux si une saison a été close depuis le duel', function () {
    $this->actingAs(dlMember(), 'admin');
    $season = Season::forceCreate(['name' => 'Close', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-15', 'status' => 'closed', 'closed_at' => now()]);
    $a = Player::factory()->create(['elo' => 1200, 'city' => 'Ouidah']);
    DB::table('city_scores')->insert(['season_id' => $season->id, 'city' => 'Ouidah', 'points' => 500, 'created_at' => now(), 'updated_at' => now()]);
    $duel = dlDuel(['player_a_id' => $a->id, 'season_id' => $season->id, 'finished_at' => now()->subDay(), 'elo_delta_a' => 16, 'city_points_a' => 81]);
    dlFlag($duel);

    Livewire::test(ManageDuels::class)->callAction(TestAction::make('cancel')->table($duel));

    expect($a->refresh()->elo)->toBe(1200) // remis à zéro à la clôture : on n'y retire pas le gain d'avant
        ->and(DB::table('city_scores')->where('season_id', $season->id)->value('points'))->toBe(419)
        ->and($duel->refresh()->state)->toBe('cancelled');
});

// --- Corrections de la relecture ---

// Un duel direct que le joueur A a fini en répondant à tout en 100 ms : il ne reste qu'à le clore.
function dlReadyToClose(): Duel
{
    $duel = Duel::factory()->create(['score_a' => 700, 'score_b' => 0]);
    foreach (Question::factory()->published()->count(7)->create() as $index => $question) {
        $duel->questions()->attach($question->id, ['position' => $index + 1]);
    }
    dlAnswers($duel, $duel->player_a_id, 7, 100);
    dlAnswers($duel, $duel->player_b_id, 7, 3000, answered: false);

    return $duel;
}

it('clôt le duel même si la détection échoue : une alerte ne bloque jamais un joueur', function () {
    // Réglage absent : la détection lève une erreur, comme sur une base installée sans ses réglages.
    DB::table('settings')->where('key', 'anticheat.fast_answers')->delete();
    app(Settings::class)->flush();

    $duel = app(DuelEngine::class)->refresh(dlReadyToClose());

    expect($duel->state)->toBe('finished')
        ->and($duel->winner_id)->toBe($duel->player_a_id)
        ->and($duel->elo_delta_a)->toBeGreaterThan(0)
        ->and(dlFlags($duel))->toBe([]);
});

it('note l\'alerte au journal, au nom du système', function () {
    $duel = app(DuelEngine::class)->refresh(dlReadyToClose());

    $log = AuditLog::where('action', 'duel.flagged')->sole();
    expect($log->subject_id)->toBe($duel->id)
        ->and($log->actor_id)->toBeNull()
        ->and($log->after)->toMatchArray(['rule' => 'fast_answers', 'count' => 7]);
});

it('crée par la migration les réglages que le lot ajoute, sans attendre le seeder', function () {
    DB::table('settings')->whereIn('key', ['quality.min_plays', 'anticheat.pair_per_hour', 'anticheat.fast_answers'])->delete();

    (require database_path('migrations/2026_11_19_000007_add_lot3_settings_and_closed_at.php'))->down();
    (require database_path('migrations/2026_11_19_000007_add_lot3_settings_and_closed_at.php'))->up();

    expect(DB::table('settings')->whereIn('key', ['quality.min_plays', 'anticheat.pair_per_hour', 'anticheat.fast_answers'])->pluck('value', 'key')->all())
        ->toEqual(['quality.min_plays' => '30', 'anticheat.pair_per_hour' => '5', 'anticheat.fast_answers' => '3']);
});

it('ne note pas au journal des points de ville qu\'aucune ville n\'a rendus', function () {
    $this->actingAs(dlMember(), 'admin');
    $season = Season::forceCreate(['name' => 'Vodun bis', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-28', 'status' => 'active']);
    // Le joueur a changé de ville depuis le duel : sa ville actuelle n'a aucune ligne de points cette saison.
    $duel = dlDuel(['player_a_id' => Player::factory()->create(['city' => 'Paris'])->id, 'season_id' => $season->id, 'city_points_a' => 81]);
    dlFlag($duel);

    Livewire::test(ManageDuels::class)->callAction(TestAction::make('cancel')->table($duel));

    expect($duel->refresh()->state)->toBe('cancelled')
        ->and(AuditLog::where('action', 'duel.cancelled')->sole()->after)->toBe(['state' => 'cancelled']);
});

// --- F5 : Classer normal ---

it('classe normal un duel suspect sans rien changer d\'autre', function () {
    $this->actingAs($member = dlMember(), 'admin');
    $a = Player::factory()->create(['elo' => 1250]);
    $duel = dlDuel(['player_a_id' => $a->id, 'elo_delta_a' => 16]);
    dlFlag($duel);
    dlFlag($duel, 'fast_answers', ['player_id' => $a->id, 'count' => 4, 'ms' => 400]);

    Livewire::test(ManageDuels::class)
        ->callAction(TestAction::make('clear')->table($duel))
        ->assertNotified('Duel classé normal')
        ->assertActionHidden(TestAction::make('clear')->table($duel))
        ->assertActionHidden(TestAction::make('cancel')->table($duel));

    $log = AuditLog::where('action', 'duel.cleared')->sole();
    expect($duel->refresh()->state)->toBe('finished')
        ->and($a->refresh()->elo)->toBe(1250)
        ->and(CheatFlag::where('duel_id', $duel->id)->pluck('decision')->unique()->all())->toBe(['cleared'])
        ->and($log->actor_id)->toBe((string) $member->id)
        ->and($log->after)->toBe(['flags' => 2]);
});
