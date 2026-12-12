<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Seasons\Pages\ManageSeasons;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\CheatFlag;
use App\Models\Duel;
use App\Models\Player;
use App\Models\Season;
use App\Models\Sponsor;
use App\Services\Leaderboards;
use App\Services\Seasons;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Lot 3, groupe D : module « Saisons » de l'administration (docs/plans/lot-3.md).

function snMember(AdminRole $role = AdminRole::Admin): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

function snSeason(string $status = 'draft', array $attributes = []): Season
{
    return Season::forceCreate($attributes + ['name' => 'Royaumes', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-28', 'status' => $status])->refresh();
}

function snPlayer(int $elo, array $attributes = []): Player
{
    return Player::factory()->create(['elo' => $elo] + $attributes)->refresh();
}

// --- Droits ---

it('ouvre le module au commercial et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(snMember($role), 'admin')->get('/admin/seasons')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

it('réserve Activer et Clore à l\'administrateur', function () {
    $this->actingAs(snMember(AdminRole::Sales), 'admin');
    $draft = snSeason('draft');
    $scheduled = snSeason('scheduled', ['starts_on' => '2027-04-05', 'ends_on' => '2027-05-02']);
    $active = snSeason('active', ['starts_on' => '2027-05-03', 'ends_on' => '2027-05-30']);

    Livewire::test(ManageSeasons::class)
        ->assertActionVisible(TestAction::make('schedule')->table($draft))
        ->assertActionHidden(TestAction::make('activate')->table($scheduled))
        ->assertActionHidden(TestAction::make('close')->table($active))
        // Une saison active pilote le tirage par son événement : la modifier revient aussi à l'administrateur.
        ->assertActionVisible(TestAction::make('edit')->table($scheduled))
        ->assertActionHidden(TestAction::make('edit')->table($active));
});

// --- D1 : liste et formulaire ---

it('affiche les colonnes et les libellés de la démo', function () {
    $sponsor = Sponsor::create(['name' => 'Sponsor exemple A', 'tier' => 'gold']);
    snSeason('scheduled', ['name' => 'Vodun', 'event' => 'vodun_days', 'sponsor_id' => $sponsor->id]);
    snSeason('draft', ['starts_on' => '2027-04-05', 'ends_on' => '2027-05-02']);

    $this->actingAs(snMember(AdminRole::Sales), 'admin')
        ->get('/admin/seasons')
        ->assertSeeInOrder(['Saisons', 'Nouvelle saison', 'Saison', 'Début', 'Fin', 'Événement', 'Sponsor principal', 'Statut'])
        ->assertSee(['Vodun', '01/02/2027', '28/03/2027', 'Vodun Days', 'Saison de contenu', 'Sponsor exemple A', 'Programmée', 'Brouillon']);
});

it('crée une saison au statut Brouillon', function () {
    $this->actingAs(snMember(AdminRole::Sales), 'admin');
    // Signé : un prospect ne se lie pas à une saison (revue fonctionnelle du 12 décembre).
    $sponsor = Sponsor::create(['name' => 'Marque', 'tier' => 'gold', 'status' => 'signed']);

    Livewire::test(ManageSeasons::class)
        ->callAction('create', ['name' => 'Royaumes', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-28', 'event' => 'gaani', 'sponsor_id' => $sponsor->id])
        ->assertHasNoActionErrors();

    $season = Season::sole()->refresh();
    expect($season->only(['name', 'event', 'sponsor_id', 'status', 'country']))->toBe([
        'name' => 'Royaumes', 'event' => 'gaani', 'sponsor_id' => $sponsor->id, 'status' => 'draft', 'country' => 'BJ',
    ])
        ->and($season->starts_on->toDateString())->toBe('2027-02-01')
        ->and($season->ends_on->toDateString())->toBe('2027-03-28');
});

// Saisons 2027 sans fête attitrée (docs/contexte-projet.md) : leur événement se choisit comme les autres.
it('propose un événement à chaque saison prévue, avec son libellé', function (string $event, string $label) {
    $this->actingAs(snMember(AdminRole::Sales), 'admin');

    Livewire::test(ManageSeasons::class)
        ->callAction('create', ['name' => $label, 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-28', 'event' => $event, 'sponsor_id' => null])
        ->assertHasNoActionErrors();

    expect(Season::sole()->event)->toBe($event)
        ->and(__("admin.events.{$event}"))->toBe($label);
})->with([
    'Royaumes' => ['kingdoms', 'Royaumes'],
    'Langues et proverbes' => ['languages_proverbs', 'Langues et proverbes'],
    'Rentrée' => ['back_to_school', 'Rentrée'],
    'Musique et diaspora' => ['music_diaspora', 'Musique et diaspora'],
]);

it('donne un libellé français à chaque événement de config/duel.php', function () {
    foreach (config('duel.events') as $event) {
        expect(trans()->has("admin.events.{$event}"))->toBeTrue("Libellé manquant : admin.events.{$event}");
    }
});

it('refuse une saison invalide', function (array $overrides, string $field) {
    $this->actingAs(snMember(), 'admin');
    snSeason(); // du 1er février au 28 mars 2027

    Livewire::test(ManageSeasons::class)
        ->callAction('create', $overrides + ['name' => 'Autre', 'starts_on' => '2027-04-05', 'ends_on' => '2027-05-02', 'event' => null, 'sponsor_id' => null])
        ->assertHasActionErrors([$field]);

    expect(Season::count())->toBe(1);
})->with([
    'nom absent' => [['name' => ''], 'name'],
    'fin avant le début' => [['ends_on' => '2027-04-01'], 'ends_on'],
    'événement inconnu' => [['event' => 'inconnu'], 'event'],
    'chevauche la fin d\'une saison' => [['starts_on' => '2027-03-28'], 'ends_on'],
    'chevauche le début d\'une saison' => [['starts_on' => '2027-01-10', 'ends_on' => '2027-02-01'], 'ends_on'],
    'englobe une saison' => [['starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], 'ends_on'],
]);

it('accepte une saison qui commence le lendemain de la précédente', function () {
    $this->actingAs(snMember(), 'admin');
    snSeason();

    Livewire::test(ManageSeasons::class)
        ->callAction('create', ['name' => 'Suite', 'starts_on' => '2027-03-29', 'ends_on' => '2027-04-25', 'event' => null, 'sponsor_id' => null])
        ->assertHasNoActionErrors();

    expect(Season::count())->toBe(2);
});

it('modifie une saison sans qu\'elle se chevauche elle-même', function () {
    $this->actingAs(snMember(), 'admin');
    $season = snSeason();

    Livewire::test(ManageSeasons::class)
        ->callAction(TestAction::make('edit')->table($season), ['name' => 'Royaumes du Sud', 'ends_on' => '2027-03-21'])
        ->assertHasNoActionErrors();

    expect($season->refresh()->name)->toBe('Royaumes du Sud')
        ->and($season->ends_on->toDateString())->toBe('2027-03-21')
        ->and($season->status)->toBe('draft');
});

it('ne propose que les actions du statut', function (string $status, array $visible) {
    $this->actingAs(snMember(), 'admin');
    $season = snSeason($status);
    $page = Livewire::test(ManageSeasons::class);

    foreach (['edit', 'schedule', 'activate', 'close'] as $action) {
        in_array($action, $visible, true)
            ? $page->assertActionVisible(TestAction::make($action)->table($season))
            : $page->assertActionHidden(TestAction::make($action)->table($season));
    }

    $page->assertActionDoesNotExist(TestAction::make('delete')->table($season));
})->with([
    'Brouillon' => ['draft', ['edit', 'schedule']],
    'Programmée' => ['scheduled', ['edit', 'activate']],
    'Active' => ['active', ['edit', 'close']],
    'Terminée' => ['closed', []],
]);

// --- D2 : Programmer, Activer ---

it('programme un brouillon, puis l\'active', function () {
    $this->actingAs(snMember(), 'admin');
    $season = snSeason();

    Livewire::test(ManageSeasons::class)->callAction(TestAction::make('schedule')->table($season))->assertNotified('Saison programmée');
    expect($season->refresh()->status)->toBe('scheduled');

    Livewire::test(ManageSeasons::class)->callAction(TestAction::make('activate')->table($season))->assertNotified('Saison active');
    expect($season->refresh()->status)->toBe('active')
        ->and(Season::active()->is($season))->toBeTrue()
        ->and(AuditLog::where('action', 'season.updated')->count())->toBe(2);
});

it('n\'active pas une saison tant qu\'une autre est active', function () {
    $this->actingAs(snMember(), 'admin');
    snSeason('active');
    $next = snSeason('scheduled', ['starts_on' => '2027-04-05', 'ends_on' => '2027-05-02']);

    Livewire::test(ManageSeasons::class)
        ->callAction(TestAction::make('activate')->table($next))
        ->assertNotified('Une autre saison est déjà active : il faut la clore avant.');

    expect($next->refresh()->status)->toBe('scheduled');
});

it('refuse en base une seconde saison active', function () {
    snSeason('active');

    expect(fn () => snSeason('active', ['starts_on' => '2027-04-05', 'ends_on' => '2027-05-02']))->toThrow(QueryException::class);
});

// --- D3 et D4 : Clore ---

it('ne clôt pas sans le nom de la saison', function () {
    $this->actingAs(snMember(), 'admin');
    $season = snSeason('active');
    $player = snPlayer(1500);

    Livewire::test(ManageSeasons::class)
        ->callAction(TestAction::make('close')->table($season), ['confirmation' => 'Autre nom'])
        ->assertHasActionErrors(['confirmation']);

    expect($season->refresh()->status)->toBe('active')
        ->and($player->refresh()->elo)->toBe(1500)
        ->and(DB::table('season_standings')->count())->toBe(0);
});

it('annonce le nombre de joueurs touchés avant de clore', function () {
    $this->actingAs(snMember(), 'admin');
    $season = snSeason('active');
    snPlayer(1500);
    snPlayer(1300);
    snPlayer(1900, ['is_staff' => true]);

    Livewire::test(ManageSeasons::class)
        ->assertActionExists(
            TestAction::make('close')->table($season),
            fn (Action $action): bool => $action->getModalDescription() === 'Le classement de 2 joueurs sera figé, puis tous les niveaux reviendront à 1200. Cette action ne se défait pas.',
        );
});

it('fige le classement, remet les niveaux à 1200 et vide les classements du jeu', function () {
    $this->actingAs($admin = snMember(), 'admin');
    $season = snSeason('active');
    $first = snPlayer(1500, ['city' => 'Cotonou']);
    $tied = collect([snPlayer(1300), snPlayer(1300)])->sortBy('id')->values();
    $staff = snPlayer(1900, ['is_staff' => true]);
    $suspended = snPlayer(1800, ['status' => 'suspended']);
    $newcomer = snPlayer(1200);

    // Le classement du jeu est en cache avant la clôture.
    expect(app(Leaderboards::class)->players($newcomer)['data'][0]['elo'])->toBe(1500);

    Livewire::test(ManageSeasons::class)
        ->callAction(TestAction::make('close')->table($season), ['confirmation' => 'Royaumes'])
        ->assertHasNoActionErrors()
        ->assertNotified('Saison close : 4 joueurs classés');

    $standings = DB::table('season_standings')->where('season_id', $season->id)->orderBy('rank')->get(['player_id', 'rank', 'elo', 'city']);
    expect($standings->map(fn ($row) => (array) $row)->all())->toBe([
        ['player_id' => $first->id, 'rank' => 1, 'elo' => 1500, 'city' => 'Cotonou'],
        ['player_id' => $tied[0]->id, 'rank' => 2, 'elo' => 1300, 'city' => 'Ouidah'],
        ['player_id' => $tied[1]->id, 'rank' => 3, 'elo' => 1300, 'city' => 'Ouidah'],
        ['player_id' => $newcomer->id, 'rank' => 4, 'elo' => 1200, 'city' => 'Ouidah'],
    ])
        // Ni le compte de l'équipe ni le joueur suspendu ne sont classés, mais leur niveau repart aussi de 1200.
        ->and(Player::where('elo', '!=', 1200)->count())->toBe(0)
        ->and($staff->refresh()->elo)->toBe(1200)
        ->and($suspended->refresh()->elo)->toBe(1200)
        ->and($season->refresh()->status)->toBe('closed')
        ->and(Season::active())->toBeNull()
        ->and(app(Leaderboards::class)->players($newcomer)['data'][0]['elo'])->toBe(1200);

    $log = AuditLog::where('action', 'season.closed')->sole();
    expect($log->actor_id)->toBe((string) $admin->id)
        ->and($log->after)->toBe(['name' => 'Royaumes', 'players' => 4]);
});

it('permet d\'activer la saison suivante une fois la précédente close', function () {
    $this->actingAs(snMember(), 'admin');
    $season = snSeason('active');
    $next = snSeason('scheduled', ['name' => 'Langues', 'starts_on' => '2027-04-05', 'ends_on' => '2027-05-02']);

    Livewire::test(ManageSeasons::class)->callAction(TestAction::make('close')->table($season), ['confirmation' => 'Royaumes']);
    Livewire::test(ManageSeasons::class)->callAction(TestAction::make('activate')->table($next));

    expect(Season::active()->is($next))->toBeTrue();
});

// --- Corrections de la relecture ---

it('ne clôt pas tant que des duels suspects attendent une décision', function () {
    $this->actingAs(snMember(), 'admin');
    $season = snSeason('active');
    $player = snPlayer(1500);
    $suspect = Duel::factory()->create(['state' => 'finished', 'finished_at' => now()]);
    $flag = CheatFlag::create(['duel_id' => $suspect->id, 'rule' => 'loop', 'detail' => ['count' => 6]]);

    Livewire::test(ManageSeasons::class)
        ->callAction(TestAction::make('close')->table($season), ['confirmation' => 'Royaumes'])
        ->assertNotified('1 duel suspect attend une décision : traitez-le avant de clore, car le classement figé ne se corrige plus.');

    expect($season->refresh()->status)->toBe('active')
        ->and($player->refresh()->elo)->toBe(1500)
        ->and(DB::table('season_standings')->count())->toBe(0);

    // L'alerte traitée, la clôture passe et note son heure.
    $flag->update(['decision' => 'cleared']);
    Livewire::test(ManageSeasons::class)->callAction(TestAction::make('close')->table($season), ['confirmation' => 'Royaumes']);

    expect($season->refresh()->status)->toBe('closed')->and($season->closed_at)->not->toBeNull();
});

it('refuse une étape quand la saison a changé de statut entre-temps', function (string $status, string $step) {
    $season = snSeason($status);

    expect(fn () => app(Seasons::class)->{$step}($season))->toThrow(DomainException::class);
    expect($season->refresh()->status)->toBe($status);
})->with([
    'programmer une saison déjà programmée' => ['scheduled', 'schedule'],
    'activer un brouillon' => ['draft', 'activate'],
    'activer une saison terminée' => ['closed', 'activate'],
    'clore une saison programmée' => ['scheduled', 'close'],
    'clore une saison déjà close' => ['closed', 'close'],
]);

it('filtre les saisons par statut', function () {
    $this->actingAs(snMember(), 'admin');
    $draft = snSeason('draft');
    $closed = snSeason('closed', ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-31']);

    Livewire::test(ManageSeasons::class)
        ->filterTable('status', 'closed')
        ->assertCanSeeTableRecords([$closed])
        ->assertCanNotSeeTableRecords([$draft]);
});
