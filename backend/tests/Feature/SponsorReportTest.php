<?php

use App\Enums\AdminRole;
use App\Filament\Pages\ViewSponsorReports;
use App\Filament\Resources\ApiKeys\Pages\ManageApiKeys;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Duel;
use App\Models\Player;
use App\Models\Question;
use App\Models\Season;
use App\Models\Sponsor;
use App\Models\SponsorExposure;
use App\Models\SponsorReport;
use App\Models\TournamentEntry;
use App\Services\Seasons;
use App\Services\SponsorReports;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Lot 8, groupe H : rapports sponsors (docs/plans/lot-8.md, constats 23 à 28).
// Les aides gamer(), partnerKey(), tnTournament(), rwReward() et expectContract() sont dans les autres tests.

const SR_ROUTE = '/partner/reports/sponsors/{sponsor}';

beforeEach(function () {
    $this->seed();
    $this->travelTo('2027-01-10 12:00:00');
    Season::query()->update(['status' => 'active']); // la saison « Vodun » des données de départ, en cours
});

function srMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

/** Une autre saison que « Vodun ». */
function srSeason(string $name, string $status): Season
{
    return Season::forceCreate(['name' => $name, 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'status' => $status])->refresh();
}

/** Sponsor signé de la saison active, avec logo et thème « heritage », sauf mention contraire. */
function srSponsor(array $attributes = []): Sponsor
{
    return Sponsor::create($attributes + [
        'name' => 'Sponsor exemple H', 'tier' => 'gold', 'amount' => 750000, 'status' => 'signed', 'contact' => 'direction@sponsor.example',
        'season_id' => Season::where('name', 'Vodun')->value('id'), 'logo_path' => 'sponsors/logo.png', 'theme' => 'heritage',
    ])->refresh();
}

/** Duel fini de la saison du sponsor ; avec un thème, il porte une question de ce thème. */
function srDuel(Sponsor $sponsor, ?string $theme = null, array $attributes = []): Duel
{
    $duel = Duel::factory()->create($attributes + ['season_id' => $sponsor->season_id, 'state' => 'finished']);
    if ($theme !== null) {
        $duel->questions()->attach(Question::factory()->published()->create(['theme' => $theme])->id, ['position' => 1]);
    }

    return $duel;
}

function srShown(Sponsor $sponsor, Player $player, string $placement = 'home', string $day = '2027-01-09'): void
{
    DB::table('sponsor_exposures')->insert([
        'sponsor_id' => $sponsor->id, 'player_id' => $player->id, 'placement' => $placement, 'seen_on' => $day, 'created_at' => now(),
    ]);
}

function srReport(Sponsor $sponsor): array
{
    return app(SponsorReports::class)->report($sponsor);
}

function srClose(Sponsor $sponsor): void
{
    app(Seasons::class)->close($sponsor->season);
}

/** En-têtes d'une clé reports:read liée à ce sponsor (ou à aucun). */
function srKey(?Sponsor $sponsor, array $scopes = ['reports:read']): array
{
    return ['Authorization' => 'Bearer '.partnerKey(['scopes' => $scopes, 'sponsor_id' => $sponsor?->id])[1]];
}

// --- Les mesures ---

it('compte les joueurs à qui le logo a été servi et les affichages', function () {
    $sponsor = srSponsor();
    $other = srSponsor(['name' => 'Autre sponsor']);
    [$first, $second] = [gamer(), gamer()];

    srShown($sponsor, $first);
    srShown($sponsor, $first, 'leaderboard');
    srShown($sponsor, $first, 'home', '2027-01-10');
    srShown($sponsor, $second);
    srShown($other, $second);

    expect(srReport($sponsor)['metrics'])->toMatchArray(['players_exposed' => 2, 'logo_views' => 4])
        ->and(srReport($other)['metrics'])->toMatchArray(['players_exposed' => 1, 'logo_views' => 1]);
});

it('compte les duels finis de la saison qui portent une question du thème', function () {
    $sponsor = srSponsor();
    $elsewhere = srSponsor(['name' => 'Autre saison', 'season_id' => srSeason('Gaani', 'closed')->id]);

    srDuel($sponsor, 'heritage');
    srDuel($sponsor, 'heritage', ['mode' => 'async']);
    srDuel($sponsor, 'gastronomy');                               // autre thème
    srDuel($sponsor, 'heritage', ['state' => 'playing']);         // pas fini
    srDuel($sponsor, 'heritage', ['mode' => 'daily']);            // défi du jour
    srDuel($sponsor, 'heritage', ['mode' => 'tournament']);       // épreuve de tournoi
    srDuel($sponsor, 'heritage', ['deleted_at' => now()]);        // supprimé
    srDuel($elsewhere, 'heritage');                               // autre saison

    expect(srReport($sponsor)['metrics']['themed_duels'])->toBe(2);
});

it('compte les défis relevés de la saison', function () {
    $sponsor = srSponsor();
    $elsewhere = srSponsor(['name' => 'Autre saison', 'season_id' => srSeason('Gaani', 'closed')->id]);

    srDuel($sponsor, null, ['mode' => 'challenge']);
    srDuel($sponsor, null, ['mode' => 'challenge', 'state' => 'playing']);
    srDuel($sponsor, null, ['mode' => 'challenge', 'state' => 'cancelled']);
    srDuel($sponsor, null, ['mode' => 'challenge', 'deleted_at' => now()]);
    srDuel($sponsor);                                             // duel ordinaire
    srDuel($elsewhere, null, ['mode' => 'challenge']);

    expect(srReport($sponsor)['metrics']['challenges_accepted'])->toBe(2);
});

it('liste les tournois du sponsor avec leurs inscrits et ceux qui ont joué', function () {
    $sponsor = srSponsor();
    $tournament = tnTournament(['sponsor_id' => $sponsor->id]);
    tnTournament(['name' => 'Tournoi sans sponsor']);

    foreach ([true, true, false] as $played) {
        $entry = TournamentEntry::create(['tournament_id' => $tournament->id, 'player_id' => gamer()->id]);
        if ($played) {
            $entry->forceFill(['duel_id' => srDuel($sponsor, null, ['mode' => 'tournament'])->id])->save();
        }
    }

    expect(srReport($sponsor)['tournaments'])->toBe([
        ['name' => 'Tournoi du samedi', 'starts_at' => '2027-01-09T17:00:00Z', 'entries' => 3, 'played' => 2],
    ]);
});

it('liste les lots du sponsor avec leur statut, sans le gagnant', function () {
    $sponsor = srSponsor();
    rwReward($sponsor->season, ['sponsor_id' => $sponsor->id, 'label' => 'Nuit d\'hôtel', 'status' => 'assigned', 'winner_id' => gamer()->id]);
    rwReward($sponsor->season, ['sponsor_id' => $sponsor->id, 'label' => 'Panier garni']);
    rwReward($sponsor->season, ['label' => 'Lot de la maison']);

    expect(srReport($sponsor)['rewards'])->toBe([
        ['name' => 'Nuit d\'hôtel', 'status' => 'assigned'],
        ['name' => 'Panier garni', 'status' => 'to_assign'],
    ]);
});

it('laisse absente une mesure que rien n\'enregistre, au lieu de zéro', function () {
    $bare = srSponsor(['logo_path' => null, 'theme' => null]);
    $report = srReport($bare);

    expect(array_keys($report['metrics']))->toBe(['challenges_accepted'])
        ->and(app(SponsorReports::class)->text($report))
        ->toContain('Défis relevés : 0')
        ->not->toContain('logo')
        ->not->toContain('thème sponsorisé');

    // Logo retiré après avoir été servi : les affichages enregistrés restent une mesure.
    srShown($bare, gamer());
    expect(srReport($bare)['metrics'])->toMatchArray(['players_exposed' => 1, 'logo_views' => 1]);
});

it('écrit le bilan en texte comme la démo, sans le montant du contrat', function () {
    $sponsor = srSponsor();
    srShown($sponsor, gamer());
    rwReward($sponsor->season, ['sponsor_id' => $sponsor->id, 'label' => 'Panier garni', 'status' => 'delivered']);
    tnTournament(['sponsor_id' => $sponsor->id]);

    expect(app(SponsorReports::class)->text(srReport($sponsor)))->toBe(implode("\n", [
        'Bilan d\'audience · Sponsor exemple H',
        'Saison Vodun · formule Or',
        'Bilan provisoire : la saison n\'est pas close, les chiffres bougent encore.',
        '',
        'Audience',
        'Joueurs à qui le logo a été servi : 1',
        'Affichages du logo : 1',
        'Parties jouées sur le thème sponsorisé : 0',
        'Défis relevés : 0',
        '',
        'Lots offerts : Panier garni (remis)',
        'Tournois associés : Tournoi du samedi, 0 inscrits, 0 ayant joué',
    ]));
});

// --- Le gel ---

it('fige à la clôture le bilan des sponsors signés ou payés de la saison, et le note au journal', function () {
    $signed = srSponsor();
    $paid = srSponsor(['name' => 'Sponsor payé', 'status' => 'paid']);
    $prospect = srSponsor(['name' => 'Prospect', 'status' => 'prospect']);
    $elsewhere = srSponsor(['name' => 'Autre saison', 'season_id' => srSeason('Gaani', 'scheduled')->id]);

    expect(srReport($signed)['frozen_at'])->toBeNull();

    srClose($signed);

    expect(SponsorReport::orderBy('sponsor_id')->pluck('sponsor_id')->all())->toBe([$signed->id, $paid->id])
        ->and(srReport($signed)['frozen_at'])->toBe('2027-01-10T12:00:00Z')
        ->and(srReport($prospect)['frozen_at'])->toBeNull()
        ->and(srReport($elsewhere)['frozen_at'])->toBeNull()
        ->and(AuditLog::where('action', 'sponsor_report.frozen')->where('subject_type', 'sponsor')->pluck('subject_id')->all())
        ->toEqualCanonicalizing([$signed->id, $paid->id]);
});

it('ne bouge plus une fois figé, quoi qu\'il arrive ensuite', function () {
    $sponsor = srSponsor();
    $tournament = tnTournament(['sponsor_id' => $sponsor->id]);
    srShown($sponsor, gamer());
    srDuel($sponsor, 'heritage');
    srDuel($sponsor, null, ['mode' => 'challenge']);

    srClose($sponsor);
    $frozen = srReport($sponsor);

    $this->travel(3)->days();
    srShown($sponsor, gamer(), 'home', '2027-01-12');
    srDuel($sponsor, 'heritage');
    srDuel($sponsor, null, ['mode' => 'challenge']);
    TournamentEntry::create(['tournament_id' => $tournament->id, 'player_id' => gamer()->id]);
    app(SponsorReports::class)->freeze($sponsor->season); // un second gel ne réécrit rien

    expect(srReport($sponsor))->toBe($frozen)
        ->and($frozen['metrics'])->toBe(['players_exposed' => 1, 'logo_views' => 1, 'themed_duels' => 1, 'challenges_accepted' => 1])
        ->and($frozen['tournaments'][0]['entries'])->toBe(0)
        ->and(AuditLog::where('action', 'sponsor_report.frozen')->count())->toBe(1);
});

it('ne fige rien si la clôture échoue', function () {
    $sponsor = srSponsor();
    DB::table('cheat_flags')->insert(['duel_id' => srDuel($sponsor)->id, 'rule' => 'fast_answers', 'decision' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => srClose($sponsor))->toThrow(DomainException::class)
        ->and(SponsorReport::count())->toBe(0);
});

it('lit les lots au moment de l\'affichage, même dans un bilan figé', function () {
    $sponsor = srSponsor();
    $reward = rwReward($sponsor->season, ['sponsor_id' => $sponsor->id, 'label' => 'Panier garni']);
    srClose($sponsor);

    $reward->update(['status' => 'delivered', 'winner_id' => gamer()->id]);
    rwReward($sponsor->season, ['sponsor_id' => $sponsor->id, 'label' => 'Second lot']);

    expect(srReport($sponsor)['rewards'])->toBe([
        ['name' => 'Panier garni', 'status' => 'delivered'],
        ['name' => 'Second lot', 'status' => 'to_assign'],
    ]);
});

// --- La page de l'administration ---

it('ouvre le module à l\'administrateur et au commercial seulement', function (AdminRole $role, int $status) {
    srSponsor();

    $this->actingAs(srMember($role), 'admin')->get('/admin/sponsor-reports')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

it('montre le bilan des sponsors signés ou payés, jamais d\'un prospect', function () {
    $this->actingAs(srMember(), 'admin');
    srSponsor(['name' => 'Alpha signé']);
    $paid = srSponsor(['name' => 'Bêta payé', 'status' => 'paid', 'tier' => 'silver']);
    $prospect = srSponsor(['name' => 'Gamma prospect', 'status' => 'prospect']);

    Livewire::test(ViewSponsorReports::class)
        ->assertSee('Bilan d\'audience · Alpha signé')
        ->assertSee('Bilan provisoire')
        ->assertActionVisible('copy')
        ->assertActionHidden('download')
        ->set('data.sponsor', $paid->id)
        ->assertSee('Bilan d\'audience · Bêta payé')
        ->assertSee('formule Argent')
        ->set('data.sponsor', $prospect->id)
        ->assertDontSee('Gamma prospect')
        ->assertActionHidden('copy')
        ->assertActionHidden('download');
});

it('le dit quand aucun sponsor n\'est signé', function () {
    $this->actingAs(srMember(), 'admin');
    srSponsor(['status' => 'prospect']);

    Livewire::test(ViewSponsorReports::class)->assertSee('Aucun sponsor signé pour le moment.')->assertActionHidden('copy');
});

it('télécharge le bilan figé, daté, et le trace au journal', function () {
    $this->actingAs($member = srMember(), 'admin');
    $sponsor = srSponsor();
    srClose($sponsor);

    Livewire::test(ViewSponsorReports::class)
        ->assertSee('Bilan figé le 10/01/2027')
        ->assertDontSee('Bilan provisoire')
        ->callAction('download')
        ->assertFileDownloaded('bilan-sponsor-exemple-h.html');

    $log = AuditLog::where('action', 'sponsor_report.downloaded')->sole();
    expect($log->subject_type)->toBe('sponsor')
        ->and((int) $log->subject_id)->toBe($sponsor->id)
        ->and((int) $log->actor_id)->toBe($member->id);
});

it('ne télécharge pas un bilan provisoire', function () {
    $this->actingAs(srMember(), 'admin');
    srSponsor();

    Livewire::test(ViewSponsorReports::class)->assertActionHidden('download');

    expect(AuditLog::where('action', 'sponsor_report.downloaded')->count())->toBe(0);
});

it('ne laisse rien de personnel dans la page, la version imprimable et l\'API', function () {
    $this->actingAs(srMember(), 'admin');
    $sponsor = srSponsor();
    $player = gamer(['nickname' => 'Koffi_Secret229', 'phone' => '+2290161234567', 'phone_verified_at' => now()]);
    srShown($sponsor, $player);
    $tournament = tnTournament(['sponsor_id' => $sponsor->id]);
    TournamentEntry::create(['tournament_id' => $tournament->id, 'player_id' => $player->id]);
    rwReward($sponsor->season, ['sponsor_id' => $sponsor->id, 'label' => 'Panier garni', 'status' => 'assigned', 'winner_id' => $player->id]);
    srClose($sponsor);

    $report = srReport($sponsor);
    $outputs = [
        'page' => Livewire::test(ViewSponsorReports::class)->html(),
        'imprimable' => view('reports.sponsor', ['report' => $report, 'stamp' => app(SponsorReports::class)->stamp($report), 'date' => '10/01/2027'])->render(),
        'api' => $this->getJson("/api/v1/partner/reports/sponsors/{$sponsor->id}", srKey($sponsor))->assertOk()->getContent(),
    ];

    foreach ($outputs as $where => $output) {
        expect(str_contains($output, 'Panier garni'))->toBeTrue($where);

        foreach (['Koffi_Secret229', '61234567', $player->id, '750000', '750 000', 'direction@sponsor.example', 'winner'] as $secret) {
            expect(str_contains($output, $secret))->toBeFalse("{$where} : {$secret}");
        }
    }

    expect($outputs['imprimable'])->toContain('Document du 10/01/2027')->toContain('Bilan figé le 10/01/2027')
        ->not->toContain('http://')->not->toContain('https://')->not->toContain('<img');
});

// --- L'API des partenaires ---

it('rend le bilan figé à la clé du sponsor, au contrat', function () {
    $sponsor = srSponsor(['theme' => null]);
    srShown($sponsor, gamer());
    tnTournament(['sponsor_id' => $sponsor->id]);
    rwReward($sponsor->season, ['sponsor_id' => $sponsor->id, 'label' => 'Panier garni']);
    srClose($sponsor);

    $response = $this->getJson("/api/v1/partner/reports/sponsors/{$sponsor->id}", srKey($sponsor))->assertOk();
    expectContract($response, 'get', SR_ROUTE);

    expect($response->json('data'))->toBe([
        'sponsor' => 'Sponsor exemple H',
        'tier' => 'gold',
        'season' => ['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17'],
        'frozen_at' => '2027-01-10T12:00:00Z',
        'metrics' => ['players_exposed' => 1, 'logo_views' => 1, 'challenges_accepted' => 0], // pas de thème : pas de themed_duels
        'tournaments' => [['name' => 'Tournoi du samedi', 'starts_at' => '2027-01-09T17:00:00Z', 'entries' => 0, 'played' => 0]],
        'rewards' => [['name' => 'Panier garni', 'status' => 'to_assign']],
    ]);
});

it('répond 404 tant que le bilan n\'est pas figé', function () {
    $sponsor = srSponsor();

    $response = $this->getJson("/api/v1/partner/reports/sponsors/{$sponsor->id}", srKey($sponsor))->assertNotFound();
    expectContract($response, 'get', SR_ROUTE);
});

it('répond 404 à la clé d\'un autre sponsor, à une clé sans sponsor et pour un sponsor inconnu', function () {
    $sponsor = srSponsor();
    $other = srSponsor(['name' => 'Autre sponsor']);
    srClose($sponsor);
    $url = "/api/v1/partner/reports/sponsors/{$sponsor->id}";

    $this->getJson($url, srKey($other))->assertNotFound();
    $this->getJson($url, srKey(null))->assertNotFound();
    $this->getJson('/api/v1/partner/reports/sponsors/999999', srKey($sponsor))->assertNotFound();
    $this->getJson($url, srKey($sponsor))->assertOk();
});

it('exige une clé et la portée reports:read', function () {
    $sponsor = srSponsor();
    srClose($sponsor);
    $url = "/api/v1/partner/reports/sponsors/{$sponsor->id}";

    $this->getJson($url)->assertUnauthorized();
    $this->getJson($url, srKey($sponsor, ['leaderboards:read']))->assertForbidden();
});

// --- Clés d'API ---

it('lie une clé à un sponsor depuis le module Clés d\'API', function () {
    $this->actingAs(srMember(AdminRole::Admin), 'admin');
    $sponsor = srSponsor();
    [$key] = partnerKey(['scopes' => ['reports:read']]);

    Livewire::test(ManageApiKeys::class)
        ->callAction(TestAction::make('edit')->table($key), ['sponsor_id' => $sponsor->id])
        ->assertHasNoActionErrors();

    expect($key->refresh()->sponsor_id)->toBe($sponsor->id)
        ->and($key->sponsor->name)->toBe('Sponsor exemple H');
});

// --- Purge ---

it('purge le détail des affichages 90 jours après le gel, sans toucher au bilan', function () {
    $sponsor = srSponsor();
    $live = srSponsor(['name' => 'Saison en cours', 'season_id' => srSeason('Gaani', 'scheduled')->id]);
    srShown($sponsor, gamer());
    srShown($live, gamer());
    srClose($sponsor);
    $frozen = srReport($sponsor);

    $this->travel(89)->days();
    $this->artisan('model:prune', ['--model' => [SponsorExposure::class]])->assertSuccessful();
    expect(DB::table('sponsor_exposures')->count())->toBe(2);

    $this->travel(2)->days();
    $this->artisan('model:prune', ['--model' => [SponsorExposure::class]])->assertSuccessful();

    expect(DB::table('sponsor_exposures')->pluck('sponsor_id')->all())->toBe([$live->id])
        ->and(srReport($sponsor))->toBe($frozen);
});

// --- Relecture indépendante (groupe K) ---

it('répond la même chose sans clé, que le sponsor existe ou non', function () {
    $sponsor = srSponsor();
    srClose($sponsor);

    $known = $this->getJson("/api/v1/partner/reports/sponsors/{$sponsor->id}")->assertUnauthorized();
    $unknown = $this->getJson('/api/v1/partner/reports/sponsors/999999')->assertUnauthorized();

    expect($unknown->getContent())->toBe($known->getContent());
});

it('garde la saison close dans un bilan figé, et ne laisse plus changer la saison de la fiche', function () {
    $sponsor = srSponsor();
    $vodun = $sponsor->season_id;
    $other = srSeason('Gaani', 'scheduled');
    srClose($sponsor);

    // Depuis la fiche : le champ est désactivé, la saison ne bouge pas.
    $this->actingAs(srMember(), 'admin');
    Livewire::test(ManageSponsors::class)->callAction(TestAction::make('edit')->table($sponsor), ['season_id' => $other->id, 'contact' => 'autre@sponsor.example']);
    expect($sponsor->refresh())->season_id->toBe($vodun)->contact->toBe('autre@sponsor.example');

    // Et si la fiche est rattachée ailleurs par un autre chemin, le bilan figé garde la saison qu'il mesure.
    $sponsor->forceFill(['season_id' => $other->id])->save();
    expect(srReport($sponsor->refresh())['season']['name'])->toBe('Vodun');
});

it('fige aussi le sponsor principal de la saison, même si sa fiche n\'y est pas rattachée', function () {
    $season = Season::where('name', 'Vodun')->first();
    $main = srSponsor(['name' => 'Sponsor principal', 'season_id' => null, 'theme' => null]);
    $season->forceFill(['sponsor_id' => $main->id])->save();
    srDuel(srSponsor(['status' => 'prospect']), null, ['mode' => 'challenge']); // un défi relevé de la saison

    app(Seasons::class)->close($season);

    expect(srReport($main))->frozen_at->toBe('2027-01-10T12:00:00Z')
        ->season->toMatchArray(['name' => 'Vodun'])
        ->metrics->toMatchArray(['challenges_accepted' => 1])
        ->and(SponsorReport::sole())->sponsor_id->toBe($main->id)->season_id->toBe($season->id);
});
