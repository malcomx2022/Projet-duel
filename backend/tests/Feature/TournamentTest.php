<?php

use App\Models\AuditLog;
use App\Models\CheatFlag;
use App\Models\Duel;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Tournament;
use App\Models\TournamentEntry;
use App\Services\Rewards;
use App\Services\Settings;
use App\Services\Tournaments;
use Database\Factories\QuestionFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

// Lot 8, groupe E : tournois côté serveur (docs/plans/lot-8.md, constats 17 à 22).
// Les aides gamer(), play() et playAll() sont dans DuelMatchTest et DuelEngineTest, expectContract() dans ContractTest.

const TN_ENTRIES = '/tournaments/{tournament}/entries';

beforeEach(function () {
    $this->seed();
    $this->travelTo('2027-01-09 16:00:00');
    QuestionFactory::playableBank();
});

function tnOn(bool $on = true): void
{
    app(Settings::class)->set('features', ['trails' => false, 'purchases' => false, 'tournaments' => $on, 'whatsapp_bot' => false]);
}

/** Tournoi programmé pour 17 h, fenêtre de trente minutes, dans la saison active. */
function tnTournament(array $attributes = []): Tournament
{
    $season = Season::first() ?? Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'status' => 'active']);

    return Tournament::create($attributes + [
        'name' => 'Tournoi du samedi', 'season_id' => $season->id, 'starts_at' => '2027-01-09 17:00:00', 'ends_at' => '2027-01-09 17:30:00',
    ])->refresh();
}

/** Les joueurs de ces tests ont un téléphone vérifié : l'inscription et la partie l'exigent. */
function tnVerified(Player $player): Player
{
    static $n = 0;
    if ($player->phone_verified_at === null) {
        $player->forceFill(['phone' => '+22901980'.str_pad((string) ++$n, 5, '0', STR_PAD_LEFT), 'phone_verified_at' => now()])->save();
    }

    return $player;
}

function tnRegister(Player $player, Tournament $tournament): TestResponse
{
    return test()->actingAs(tnVerified($player), 'sanctum')->postJson("/api/v1/tournaments/{$tournament->id}/entries");
}

function tnStart(Player $player, Tournament $tournament): TestResponse
{
    return test()->actingAs(tnVerified($player), 'sanctum')->postJson('/api/v1/duels', ['tournament' => $tournament->id]);
}

/** Le joueur joue toute sa partie : juste ou faux, en $ms millisecondes par question. */
function tnPlay(Player $player, Tournament $tournament, bool $correct = true, int $ms = 1000): Duel
{
    $duel = Duel::findOrFail(tnStart($player, $tournament)->assertStatus(201)->json('data.duel.id'));
    playAll($duel, $player, $correct, $ms);

    return $duel->refresh();
}

/** Tournoi ouvert à l'heure, avec ses inscrits. */
function tnLive(Player ...$players): Tournament
{
    tnOn();
    $tournament = tnTournament();
    foreach ($players as $player) {
        tnRegister($player, $tournament)->assertStatus(201);
        test()->travel(1)->seconds(); // l'ordre d'inscription est le dernier départage
    }
    test()->travelTo('2027-01-09 17:00:00');
    test()->artisan('tournaments:tick')->expectsOutputToContain('Ouvert : Tournoi du samedi');

    return $tournament->refresh();
}

// --- Inscription ---

it('inscrit gratuitement, sans aucun paiement, et rend la même inscription si la demande est rejouée', function () {
    tnOn();
    $tournament = tnTournament();
    $player = gamer();

    $first = tnRegister($player, $tournament)->assertStatus(201);
    expectContract($first, 'post', TN_ENTRIES);
    $again = tnRegister($player, $tournament)->assertStatus(200);
    expectContract($again, 'post', TN_ENTRIES);

    expect($first->json('data'))->toBe(['tournament_id' => $tournament->id, 'registered' => true, 'registered_at' => '2027-01-09T16:00:00Z'])
        ->and($again->json('data'))->toBe($first->json('data'))
        ->and(TournamentEntry::sole())->player_id->toBe($player->id)->duel_id->toBeNull()->rank->toBeNull()
        // Règle 2 : ni droit d'entrée, ni achat lié.
        ->and(Payment::count())->toBe(0)
        ->and(Schema::getColumnListing('tournaments'))->not->toContain('price', 'fee', 'entry_fee');
});

it('ferme l\'inscription et la partie tant que les tournois sont coupés dans les réglages', function () {
    $tournament = tnTournament();
    $player = gamer();

    expectContract(tnRegister($player, $tournament)->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled'), 'post', TN_ENTRIES);
    tnStart($player, $tournament)->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled');
    expect(TournamentEntry::count())->toBe(0)->and(Duel::count())->toBe(0);
});

it('refuse l\'inscription à un tournoi terminé ou dont la fenêtre est passée', function () {
    tnOn();
    $player = gamer();
    $finished = tnTournament();
    $finished->forceFill(['status' => 'finished'])->saveQuietly();
    $past = tnTournament(['starts_at' => '2027-01-09 15:00:00', 'ends_at' => '2027-01-09 15:30:00']);

    expectContract(tnRegister($player, $finished)->assertStatus(409)->assertJsonPath('error.code', 'conflict'), 'post', TN_ENTRIES);
    tnRegister($player, $past)->assertStatus(409);
    expect(TournamentEntry::count())->toBe(0);
});

it('répond 404 pour un tournoi inconnu ou d\'une autre édition, 401 sans joueur', function () {
    tnOn();
    $tournament = tnTournament();
    $elsewhere = tnTournament(['country' => 'TG']);

    expectContract($this->postJson("/api/v1/tournaments/{$tournament->id}/entries")->assertStatus(401), 'post', TN_ENTRIES);
    expectContract(tnRegister(gamer(), $elsewhere)->assertStatus(404), 'post', TN_ENTRIES);
    $this->postJson('/api/v1/tournaments/999999/entries')->assertStatus(404);
});

// --- Ouverture et clôture à l'heure ---

it('ouvre à l\'heure dite par la tâche planifiée, pas avant, et tire alors la série', function () {
    tnOn();
    $tournament = tnTournament();

    $this->travelTo('2027-01-09 16:59:00');
    $this->artisan('tournaments:tick')->assertSuccessful();
    expect($tournament->refresh())->status->toBe('scheduled')->question_ids->toBeNull();

    $this->travelTo('2027-01-09 17:00:00');
    $this->artisan('tournaments:tick')->expectsOutputToContain('Ouvert : Tournoi du samedi')->assertSuccessful();

    expect($tournament->refresh())->status->toBe('live')
        ->and($tournament->question_ids)->toHaveCount(7)
        ->and(array_unique($tournament->question_ids))->toHaveCount(7)
        // La série ne va pas au journal : elle dirait les questions de l'épreuve.
        ->and(AuditLog::where('action', 'tournament.updated')->latest('id')->first()->after)->toMatchArray(['status' => 'live', 'question_ids' => '***']);

    expect(fn () => app(Tournaments::class)->open($tournament))->toThrow(DomainException::class);
});

it('planifie la tâche chaque minute', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'tournaments:tick'));

    // Verrou de cinq minutes : un processus tué ne bloque pas la tâche une journée.
    expect($event?->expression)->toBe('* * * * *')->and($event->expiresAt)->toBe(5);
});

it('n\'ouvre pas un tournoi dont la série ne peut pas être tirée, et le reprend ensuite', function () {
    tnOn();
    DB::table('questions')->update(['status' => 'retired']);
    $tournament = tnTournament();
    $this->travelTo('2027-01-09 17:00:00');

    $this->artisan('tournaments:tick')->expectsOutputToContain('En attente : Tournoi du samedi');
    expect($tournament->refresh()->status)->toBe('scheduled');

    DB::table('questions')->update(['status' => 'published']);
    $this->artisan('tournaments:tick')->expectsOutputToContain('Ouvert : Tournoi du samedi');
});

// --- La partie ---

it('ne laisse jouer qu\'un inscrit, pendant la fenêtre, une seule fois', function () {
    [$player, $stranger] = [gamer(), gamer()];
    tnOn();
    $tournament = tnTournament();
    tnRegister($player, $tournament)->assertStatus(201);

    tnStart($player, $tournament)->assertStatus(409); // pas encore ouvert

    $this->travelTo('2027-01-09 17:00:00');
    $this->artisan('tournaments:tick');

    tnStart($stranger, $tournament)->assertStatus(409)->assertJsonPath('error.code', 'conflict'); // non inscrit
    $this->actingAs($player, 'sanctum')->postJson('/api/v1/duels', ['tournament' => $tournament->id, 'mode' => 'daily'])->assertStatus(422);

    $started = tnStart($player, $tournament)->assertStatus(201)->assertJsonPath('data.duel.mode', 'tournament')->assertJsonPath('data.duel.state', 'playing');
    expectContract($started, 'post', '/duels');
    $duel = Duel::findOrFail($started->json('data.duel.id'));
    expect($duel)->tournament_id->toBe($tournament->id)->player_b_id->toBeNull()
        ->and($tournament->entries()->sole()->duel_id)->toBe($duel->id);

    // Redemandée en cours de route : la PWA reprend la même partie.
    tnStart($player, $tournament)->assertStatus(409)->assertJsonPath('error.details.duel_id', $duel->id);

    playAll($duel, $player);
    tnStart($player, $tournament)->assertStatus(409); // déjà jouée
    expect(Duel::where('tournament_id', $tournament->id)->count())->toBe(1);
});

it('refuse de commencer une partie après l\'heure de fin', function () {
    $player = gamer();
    $tournament = tnLive($player);

    $this->travelTo('2027-01-09 17:30:00');

    tnStart($player, $tournament)->assertStatus(409);
});

it('donne à tous les mêmes questions, sans niveau, ni carte, ni points de ville en jeu', function () {
    [$first, $second] = [gamer(), gamer()];
    $tournament = tnLive($first, $second);
    $before = $first->elo;

    $one = tnPlay($first, $tournament);
    $two = tnPlay($second, $tournament, correct: false);

    $questions = fn (Duel $duel) => $duel->questions()->pluck('questions.id')->sort()->values()->all();
    expect($questions($one))->toBe(collect($tournament->question_ids)->sort()->values()->all())
        ->and($questions($two))->toBe($questions($one))
        ->and($one)->state->toBe('finished')->winner_id->toBeNull()->city_points_a->toBe(0)->elo_delta_a->toBeNull()
        ->and($one->score_a)->toBeGreaterThan(0)
        ->and($first->refresh()->elo)->toBe($before)
        ->and(DB::table('city_scores')->count())->toBe(0)
        ->and(DB::table('player_cards')->count())->toBe(0);

    // Une partie de tournoi ne se relève pas par lien : ses questions sont celles de tous.
    $this->actingAs($first, 'sanctum')->getJson("/api/v1/duels/{$one->id}")->assertOk()->assertJsonPath('data.duel.challenge_url', null);
});

// --- Classement ---

it('classe par score, puis temps total, puis heure d\'inscription, jamais au hasard', function () {
    $best = gamer(['nickname' => 'Meilleur']);
    $slow = gamer(['nickname' => 'Lent']);
    $wrongFast = gamer(['nickname' => 'Faux_vite']);
    $wrongSlow = gamer(['nickname' => 'Faux_lent']);
    $twinEarly = gamer(['nickname' => 'Jumeau_1']);
    $twinLate = gamer(['nickname' => 'Jumeau_2']);
    $absent = gamer(['nickname' => 'Absent']);
    // Inscrits dans cet ordre : c'est lui qui départage les deux jumeaux.
    $tournament = tnLive($twinEarly, $twinLate, $wrongSlow, $wrongFast, $slow, $best, $absent);

    tnPlay($twinLate, $tournament, correct: true, ms: 4000);
    tnPlay($twinEarly, $tournament, correct: true, ms: 4000);
    tnPlay($wrongSlow, $tournament, correct: false, ms: 3000);
    tnPlay($wrongFast, $tournament, correct: false, ms: 1000);
    tnPlay($slow, $tournament, correct: true, ms: 6000);
    tnPlay($best, $tournament, correct: true, ms: 1000);

    $this->travelTo('2027-01-09 17:30:00');
    $this->artisan('tournaments:tick')->expectsOutputToContain('Clos : Tournoi du samedi');

    $ranking = TournamentEntry::where('tournament_id', $tournament->id)->whereNotNull('rank')->orderBy('rank')->with('player')->get();

    expect($ranking->map(fn (TournamentEntry $entry) => $entry->player->nickname)->all())
        ->toBe(['Meilleur', 'Jumeau_1', 'Jumeau_2', 'Lent', 'Faux_vite', 'Faux_lent'])
        ->and($ranking->pluck('rank')->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and($ranking[1]->score)->toBe($ranking[2]->score)->and($ranking[1]->elapsed_ms)->toBe($ranking[2]->elapsed_ms)
        ->and($ranking[4]->score)->toBe(0)->and($ranking[4]->elapsed_ms)->toBeLessThan($ranking[5]->elapsed_ms)
        ->and(TournamentEntry::where('player_id', $absent->id)->sole()->rank)->toBeNull()
        ->and($tournament->refresh())->status->toBe('finished')->finished_at->not->toBeNull()
        ->and(AuditLog::where('action', 'tournament.closed')->sole()->after)->toMatchArray(['name' => 'Tournoi du samedi', 'players' => 6]);

    // Clos, il ne se rouvre ni ne se reclôt.
    expect(fn () => app(Tournaments::class)->close($tournament))->toThrow(DomainException::class);
    tnRegister(gamer(), $tournament)->assertStatus(409);
});

it('ne classe ni les comptes de l\'équipe, ni les joueurs suspendus', function () {
    [$player, $staff, $suspended] = [gamer(), gamer(), gamer()];
    $tournament = tnLive($player, $staff, $suspended);
    tnPlay($staff, $tournament);
    tnPlay($suspended, $tournament);
    tnPlay($player, $tournament, correct: false);
    $staff->forceFill(['is_staff' => true])->save();
    $suspended->forceFill(['status' => 'suspended'])->save();

    $this->travelTo('2027-01-09 17:30:00');
    expect(app(Tournaments::class)->close($tournament))->toBe(1)
        ->and(TournamentEntry::whereNotNull('rank')->sole()->player_id)->toBe($player->id);
});

it('attend la fin des parties en cours, puis clôt en comptant les abandons', function () {
    [$done, $leaver] = [gamer(), gamer()];
    $tournament = tnLive($done, $leaver);
    tnPlay($done, $tournament);
    $this->travelTo('2027-01-09 17:29:30');
    tnStart($leaver, $tournament)->assertStatus(201); // commence, puis quitte

    $this->travelTo('2027-01-09 17:30:00');
    $this->artisan('tournaments:tick')->expectsOutputToContain('En attente : Tournoi du samedi');
    expect($tournament->refresh()->status)->toBe('live');

    $this->travelTo('2027-01-09 17:40:00');
    $this->artisan('tournaments:tick')->expectsOutputToContain('Clos : Tournoi du samedi');

    expect(TournamentEntry::orderBy('rank')->get()->map(fn ($entry) => [$entry->player_id, $entry->rank, $entry->score > 0])->all())
        ->toBe([[$done->id, 1, true], [$leaver->id, 2, false]]);
});

it('ne fige pas le classement tant qu\'une alerte anti-triche attend', function () {
    $player = gamer();
    $tournament = tnLive($player);
    $duel = tnPlay($player, $tournament);
    $flag = CheatFlag::create(['duel_id' => $duel->id, 'rule' => 'fast_answers', 'detail' => ['count' => 5]]);
    $this->travelTo('2027-01-09 17:30:00');

    $this->artisan('tournaments:tick')->expectsOutputToContain('En attente : Tournoi du samedi');
    expect($tournament->refresh()->status)->toBe('live')
        ->and(TournamentEntry::sole()->rank)->toBeNull();

    $flag->update(['decision' => 'cleared']);
    $this->artisan('tournaments:tick')->expectsOutputToContain('Clos : Tournoi du samedi');
    expect(TournamentEntry::sole()->rank)->toBe(1);
});

// --- Lot ---

it('attribue le lot d\'un tournoi au premier classé éligible, une fois le tournoi clos', function () {
    $guest = gamer(['nickname' => 'Sans_tel']);
    $verified = gamer(['nickname' => 'Avec_tel']);
    $verified->forceFill(['phone' => '+2290197000099', 'phone_verified_at' => now()])->save();
    $tournament = tnLive($guest, $verified);
    $reward = Reward::create(['label' => 'Repas pour deux', 'season_id' => $tournament->season_id, 'tournament_id' => $tournament->id, 'condition' => '1er du tournoi'])->refresh();
    tnPlay($guest, $tournament, ms: 1000);   // premier, mais sans téléphone vérifié au moment du lot
    $guest->forceFill(['phone' => null, 'phone_verified_at' => null])->save(); // l'inscription l'exige : il l'a perdu depuis
    tnPlay($verified, $tournament, ms: 5000); // second

    expect(fn () => app(Rewards::class)->assignToFirst($reward))->toThrow(DomainException::class, 'pas terminé');

    $this->travelTo('2027-01-09 17:30:00');
    app(Tournaments::class)->close($tournament);
    $winner = app(Rewards::class)->assignToFirst($reward);

    expect($winner->id)->toBe($verified->id)
        ->and($reward->refresh())->status->toBe('assigned')->winner_id->toBe($verified->id)
        ->and(AuditLog::where('action', 'reward.assigned')->sole()->after)->toMatchArray(['rank' => 2, 'winner_id' => $verified->id])->toHaveKey('score')->not->toHaveKey('nickname');
});

// --- Relecture indépendante (groupe K) ---

it('refuse l\'inscription et la partie sans téléphone vérifié, même à un inscrit d\'avant la règle', function () {
    tnOn();
    $tournament = tnTournament();
    $guest = gamer();

    $refused = $this->actingAs($guest, 'sanctum')->postJson("/api/v1/tournaments/{$tournament->id}/entries")
        ->assertStatus(403)->assertJsonPath('error.code', 'forbidden')->assertJsonPath('error.details.reason', 'phone_unverified');
    expectContract($refused, 'post', TN_ENTRIES);
    expect(TournamentEntry::count())->toBe(0);

    TournamentEntry::create(['tournament_id' => $tournament->id, 'player_id' => $guest->id]); // inscrit avant la règle
    $this->travelTo('2027-01-09 17:00:00');
    $this->artisan('tournaments:tick')->expectsOutputToContain('Ouvert : Tournoi du samedi');

    $this->actingAs($guest, 'sanctum')->postJson('/api/v1/duels', ['tournament' => $tournament->id])
        ->assertStatus(403)->assertJsonPath('error.details.reason', 'phone_unverified');
    expect(Duel::count())->toBe(0);
});

it('n\'ouvre ni ne clôt rien tant que les tournois sont coupés, et reprend à la réouverture', function () {
    $live = tnLive();
    $next = tnTournament(['name' => 'Suivant', 'starts_at' => '2027-01-09 17:10:00', 'ends_at' => '2027-01-09 17:40:00']);

    tnOn(false);
    $this->travelTo('2027-01-09 17:30:00');
    $this->artisan('tournaments:tick')->assertSuccessful();
    expect($live->refresh()->status)->toBe('live')->and($next->refresh()->status)->toBe('scheduled');

    tnOn();
    $this->artisan('tournaments:tick')->expectsOutputToContain('Ouvert : Suivant')->assertSuccessful();
    expect($live->refresh()->status)->toBe('finished')->and($next->refresh()->status)->toBe('live');
});

it('retire du podium un premier suspendu après la clôture', function () {
    [$first, $second] = [gamer(['nickname' => 'Premier_001']), gamer(['nickname' => 'Second_002'])];
    $tournament = tnLive($first, $second);
    tnPlay($first, $tournament, ms: 1000);
    tnPlay($second, $tournament, ms: 5000);
    $this->travelTo('2027-01-09 17:30:00');
    app(Tournaments::class)->close($tournament);
    expect(array_column(app(Tournaments::class)->top($tournament, 10), 'nickname'))->toBe(['Premier_001', 'Second_002']);

    $first->forceFill(['status' => 'suspended'])->save();

    expect(array_column(app(Tournaments::class)->top($tournament, 10), 'nickname'))->toBe(['Second_002']);
});
