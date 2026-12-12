<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Rewards\Pages\ManageRewards;
use App\Filament\Resources\Tournaments\Pages\ManageTournaments;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Reward;
use App\Models\Season;
use App\Models\Sponsor;
use App\Models\Tournament;
use App\Models\TournamentEntry;
use App\Services\Settings;
use App\Services\Tournaments;
use Database\Factories\QuestionFactory;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Lot 8, groupe F : GET /tournaments et module « Tournois » de l'administration (docs/plans/lot-8.md).
// Les aides tnOn(), tnTournament(), tnLive(), tnRegister(), tnStart() et tnPlay() sont dans TournamentTest,
// gamer() dans DuelMatchTest, expectContract() dans ContractTest.

beforeEach(function () {
    $this->seed();
    $this->travelTo('2027-01-09 16:00:00');
    QuestionFactory::playableBank();
});

function tsMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

/** Tournois dotés ouverts, comme après l'avis juridique (revue fonctionnelle du 12 décembre) : un lot peut s'y lier. */
function tsEndowed(): void
{
    $settings = app(Settings::class);
    $settings->set('features', ['endowed_tournaments' => true] + $settings->get('features', []));
}

// --- GET /tournaments ---

it('ferme la liste tant que les tournois sont coupés', function () {
    tnTournament();

    expectContract($this->actingAs(gamer(), 'sanctum')->getJson('/api/v1/tournaments')->assertStatus(503), 'get', '/tournaments');
});

it('exige un joueur, et rend une liste vide sans tournoi', function () {
    tnOn();

    expectContract($this->getJson('/api/v1/tournaments')->assertStatus(401), 'get', '/tournaments');
    $this->actingAs(gamer(), 'sanctum')->getJson('/api/v1/tournaments')->assertOk()->assertExactJson(['data' => []]);
});

it('liste les tournois à venir et en cours, puis le dernier terminé avec son classement', function () {
    [$me, $rival] = [gamer(['nickname' => 'Moi', 'city' => 'Ouidah']), gamer(['nickname' => 'Rival', 'city' => 'Paris'])];
    $done = tnLive($me, $rival);
    $done->update(['name' => 'Tournoi terminé']);
    tnPlay($rival, $done, ms: 1000);
    tnPlay($me, $done, ms: 5000);
    $this->travelTo('2027-01-09 17:30:00');
    app(Tournaments::class)->close($done);
    tsEndowed();

    $sponsor = Sponsor::create(['name' => 'Sponsor exemple A', 'tier' => 'gold', 'amount' => 750000, 'status' => 'signed']);
    $next = tnTournament(['name' => 'Tournoi du dimanche', 'sponsor_id' => $sponsor->id, 'starts_at' => '2027-01-10 17:00:00', 'ends_at' => '2027-01-10 17:30:00']);
    Reward::create(['label' => 'Repas pour deux', 'season_id' => $next->season_id, 'tournament_id' => $next->id]);
    $later = tnTournament(['name' => 'Tournoi lointain', 'starts_at' => '2027-01-16 17:00:00', 'ends_at' => '2027-01-16 17:30:00']);
    tnTournament(['name' => 'Autre édition', 'country' => 'TG']);
    $old = tnTournament(['name' => 'Vieux tournoi']);
    $old->forceFill(['status' => 'finished', 'finished_at' => '2027-01-02 18:00:00'])->saveQuietly();
    tnRegister($me, $next)->assertStatus(201);

    $response = $this->actingAs($me, 'sanctum')->getJson('/api/v1/tournaments')->assertOk();
    expectContract($response, 'get', '/tournaments');
    $list = collect($response->json('data'));

    expect($list->pluck('name')->all())->toBe(['Tournoi du dimanche', 'Tournoi lointain', 'Tournoi terminé'])
        ->and($list[0])->toMatchArray([
            'id' => $next->id, 'state' => 'scheduled', 'starts_at' => '2027-01-10T17:00:00Z', 'ends_at' => '2027-01-10T17:30:00Z',
            'sponsor' => ['name' => 'Sponsor exemple A', 'logo_url' => null], 'prize' => 'Repas pour deux', 'entries_count' => 1, 'questions_count' => 7,
            'me' => ['registered' => true, 'played' => false, 'score' => null, 'rank' => null], 'top' => [],
        ])
        ->and($list[1])->toMatchArray(['id' => $later->id, 'sponsor' => null, 'prize' => null, 'entries_count' => 0])
        ->and($list[1]['me'])->toBe(['registered' => false, 'played' => false, 'score' => null, 'rank' => null])
        ->and($list[2])->toMatchArray(['state' => 'finished', 'entries_count' => 2])
        ->and($list[2]['me'])->toMatchArray(['registered' => true, 'played' => true, 'rank' => 2])
        ->and($list[2]['me']['score'])->toBeGreaterThan(0)
        ->and(array_column($list[2]['top'], 'nickname', 'rank'))->toBe([1 => 'Rival', 2 => 'Moi'])
        ->and($list[2]['top'][0])->toHaveKeys(['rank', 'nickname', 'city', 'score'])->city->toBe('Paris')
        // Rien d'autre sur les joueurs : ni identifiant, ni numéro.
        ->and($response->getContent())->not->toContain($rival->id);
});

it('dit au joueur où il en est dans un tournoi en cours', function () {
    $player = gamer();
    $tournament = tnLive($player);

    $me = fn () => $this->actingAs($player, 'sanctum')->getJson('/api/v1/tournaments')->assertOk()->json('data.0');

    expect($me())->toMatchArray(['state' => 'live', 'me' => ['registered' => true, 'played' => false, 'score' => null, 'rank' => null]]);

    tnStart($player, $tournament)->assertStatus(201);
    expect($me()['me'])->toBe(['registered' => true, 'played' => true, 'score' => null, 'rank' => null]);
});

// --- Administration : droits ---

it('ouvre le module au commercial et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(tsMember($role), 'admin')->get('/admin/tournaments')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

it('réserve « Lancer » et « Clore » à l\'administrateur', function (AdminRole $role, bool $allowed) {
    $this->actingAs(tsMember($role), 'admin');
    $scheduled = tnTournament();
    $live = tnTournament(['name' => 'En cours']);
    $live->forceFill(['status' => 'live', 'question_ids' => [1]])->saveQuietly();

    $page = Livewire::test(ManageTournaments::class);
    $assert = $allowed ? 'assertActionVisible' : 'assertActionHidden';

    $page->{$assert}(TestAction::make('open')->table($scheduled))
        ->{$assert}(TestAction::make('close')->table($live))
        ->assertActionHidden(TestAction::make('close')->table($scheduled))
        ->assertActionHidden(TestAction::make('open')->table($live))
        // Un tournoi ouvert ne se modifie plus, quel que soit le rôle.
        ->assertActionVisible(TestAction::make('edit')->table($scheduled))
        ->assertActionHidden(TestAction::make('edit')->table($live));
})->with([[AdminRole::Admin, true], [AdminRole::Sales, false]]);

// --- Administration : module ---

it('affiche les colonnes et les statuts de la démo', function () {
    $sponsor = Sponsor::create(['name' => 'Sponsor exemple A', 'tier' => 'gold', 'amount' => 750000, 'status' => 'signed']);
    $tournament = tnTournament(['name' => 'Tournoi du samedi · Vodun', 'sponsor_id' => $sponsor->id]);
    Reward::create(['label' => 'Parcours Ouidah offert', 'season_id' => $tournament->season_id, 'tournament_id' => $tournament->id]);
    TournamentEntry::create(['tournament_id' => $tournament->id, 'player_id' => gamer()->id]);
    tnTournament(['name' => 'En cours'])->forceFill(['status' => 'live'])->saveQuietly();
    tnTournament(['name' => 'Fini'])->forceFill(['status' => 'finished'])->saveQuietly();

    $this->actingAs(tsMember(AdminRole::Admin), 'admin')
        ->get('/admin/tournaments')
        ->assertSeeInOrder(['Tournois', 'Nouveau tournoi', 'Tournoi', 'Date', 'Sponsor', 'Inscrits', 'Lot', 'Statut'])
        ->assertSee(['Tournoi du samedi · Vodun', '09/01/2027 18:00', 'Sponsor exemple A', 'Parcours Ouidah offert', 'Programmé', 'En cours', 'Terminé', 'Lancer', 'Clore', 'Classement']);
});

it('crée un tournoi programmé, à l\'heure de Cotonou, sans aucun champ de prix', function () {
    $this->actingAs(tsMember(), 'admin');
    $season = Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'status' => 'active']);
    config(['duel.country' => 'TG']); // l'édition vient de la configuration, pas de la valeur par défaut de la base

    Livewire::test(ManageTournaments::class)
        ->callAction('create', ['name' => 'Tournoi du samedi', 'season_id' => $season->id, 'sponsor_id' => null, 'starts_at' => '2027-01-16 18:00', 'ends_at' => '2027-01-16 18:30'])
        ->assertHasNoActionErrors();

    $tournament = Tournament::sole();
    expect($tournament->refresh())->name->toBe('Tournoi du samedi')->status->toBe('scheduled')->country->toBe('TG')->question_ids->toBeNull()
        ->and($tournament->starts_at->toDateTimeString())->toBe('2027-01-16 17:00:00') // 18 h à Cotonou
        ->and($tournament->ends_at->toDateTimeString())->toBe('2027-01-16 17:30:00')
        ->and(AuditLog::where('action', 'tournament.created')->count())->toBe(1);
});

it('refuse un tournoi sans nom, sans saison, ou qui finit avant de commencer', function (array $overrides, string $field) {
    $this->actingAs(tsMember(), 'admin');
    $season = tnTournament()->season;

    Livewire::test(ManageTournaments::class)
        ->callAction('create', $overrides + ['name' => 'Autre', 'season_id' => $season->id, 'starts_at' => '2027-01-16 18:00', 'ends_at' => '2027-01-16 18:30'])
        ->assertHasActionErrors([$field]);

    expect(Tournament::count())->toBe(1);
})->with([
    'sans nom' => [['name' => ''], 'name'],
    'sans saison' => [['season_id' => null], 'season_id'],
    'fin avant le début' => [['ends_at' => '2027-01-16 17:00'], 'ends_at'],
]);

it('lance puis clôt un tournoi à la main, en secours de la tâche planifiée', function () {
    tnOn();
    $this->actingAs(tsMember(AdminRole::Admin), 'admin');
    $tournament = tnTournament();

    Livewire::test(ManageTournaments::class)->callAction(TestAction::make('open')->table($tournament))->assertNotified('Tournoi lancé');
    expect($tournament->refresh())->status->toBe('live')->and($tournament->question_ids)->toHaveCount(7);

    Livewire::test(ManageTournaments::class)->callAction(TestAction::make('close')->table($tournament))->assertNotified('Tournoi clos, classement figé');
    expect($tournament->refresh()->status)->toBe('finished')
        ->and(AuditLog::where('action', 'tournament.closed')->count())->toBe(1);
});

it('dit pourquoi un tournoi ne peut pas être clos', function () {
    $player = gamer();
    $tournament = tnLive($player);
    tnStart($player, $tournament)->assertStatus(201); // partie en cours
    $this->actingAs(tsMember(AdminRole::Admin), 'admin');

    Livewire::test(ManageTournaments::class)
        ->callAction(TestAction::make('close')->table($tournament))
        ->assertNotified('Des parties sont encore en cours : la clôture reprendra quand elles seront finies.');

    expect($tournament->refresh()->status)->toBe('live');
});

it('montre le classement d\'un tournoi terminé', function () {
    [$first, $second] = [gamer(['nickname' => 'Koffi_229', 'city' => 'Ouidah']), gamer(['nickname' => 'Adjoa.B', 'city' => 'Cotonou'])];
    $tournament = tnLive($first, $second);
    tnPlay($first, $tournament, ms: 1000);
    tnPlay($second, $tournament, ms: 5000);
    $this->travelTo('2027-01-09 17:30:00');
    app(Tournaments::class)->close($tournament);
    $this->actingAs(tsMember(), 'admin');

    $shown = (string) Livewire::test(ManageTournaments::class)->instance()->getTable()->getAction('ranking')->record($tournament->refresh())->getModalContent();

    expect($shown)->toContain('1. Koffi_229 · Ouidah', '2. Adjoa.B · Cotonou', 'points');
});

it('ne supprime qu\'un tournoi programmé sans inscrit', function () {
    $this->actingAs(tsMember(), 'admin');
    $empty = tnTournament(['name' => 'Vide']);
    $joined = tnTournament(['name' => 'Avec inscrits']);
    TournamentEntry::create(['tournament_id' => $joined->id, 'player_id' => gamer()->id]);

    Livewire::test(ManageTournaments::class)
        ->assertActionHidden(TestAction::make('delete')->table($joined))
        ->callAction(TestAction::make('delete')->table($empty));

    expect(Tournament::pluck('name')->all())->toBe(['Avec inscrits'])
        ->and(AuditLog::where('action', 'tournament.deleted')->count())->toBe(1);
});

// --- Le lot d'un tournoi se saisit dans le module Lots ---

it('rattache un lot à un tournoi depuis le module Lots', function () {
    $this->actingAs(tsMember(), 'admin');
    tsEndowed();
    $tournament = tnTournament();

    Livewire::test(ManageRewards::class)
        ->callAction('create', ['label' => 'Repas pour deux', 'season_id' => $tournament->season_id, 'tournament_id' => $tournament->id, 'condition' => '1er du tournoi'])
        ->assertHasNoActionErrors();

    expect(Reward::sole()->tournament_id)->toBe($tournament->id)
        ->and($tournament->rewards()->sole()->label)->toBe('Repas pour deux');
});

// Relecture indépendante (groupe K) : le bouton caché ne suffit pas, l'action revérifie la politique.
it('refuse « Lancer » et « Clore » au commercial, même appelés sans passer par le bouton', function (string $action, string $status) {
    tnOn();
    $this->actingAs(tsMember(AdminRole::Sales), 'admin');
    $tournament = tnTournament();
    $tournament->forceFill(['status' => $status, 'question_ids' => [1]])->saveQuietly();

    $call = fn () => Livewire::test(ManageTournaments::class)->instance()->getTable()->getAction($action)->record($tournament)->call();

    expect($call)->toThrow(fn (HttpException $refusal) => expect($refusal->getStatusCode())->toBe(403))
        ->and($tournament->refresh()->status)->toBe($status);
})->with([['open', 'scheduled'], ['close', 'live']]);
