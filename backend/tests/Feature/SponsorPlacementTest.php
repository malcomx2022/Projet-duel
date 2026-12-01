<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Sponsors\Pages\ManageSponsors;
use App\Filament\Resources\Sponsors\SponsorResource;
use App\Models\AdminUser;
use App\Models\Player;
use App\Models\Season;
use App\Models\Sponsor;
use Filament\Actions\Testing\TestAction;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// Lot 8, groupe G : emplacement du sponsor dans le jeu (docs/plans/lot-8.md, constat 24).
// Les aides gamer() et expectContract() sont dans DuelMatchTest et ContractTest.

beforeEach(function () {
    $this->seed();
    $this->travelTo('2027-01-03 12:00:00');
    Storage::fake('public');
});

/** Saison active dont le sponsor principal a un logo, sauf mention contraire. */
function spxSponsor(?string $logo = 'sponsors/logo.png'): Sponsor
{
    $sponsor = Sponsor::create(['name' => 'Sponsor exemple A', 'tier' => 'gold', 'amount' => 750000, 'status' => 'paid', 'logo_path' => $logo]);
    Season::forceCreate(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'status' => 'active', 'sponsor_id' => $sponsor->id]);

    return $sponsor;
}

function spxHome(Player $player): array
{
    return test()->actingAs($player, 'sanctum')->getJson('/api/v1/me')->assertOk()->json('data.season');
}

function spxBoard(Player $player): ?array
{
    return test()->actingAs($player, 'sanctum')->getJson('/api/v1/leaderboards/cities')->assertOk()->json('meta.sponsor');
}

function spxRows(): array
{
    return DB::table('sponsor_exposures')->orderBy('id')->get(['player_id', 'placement', 'seen_on'])->map(fn ($row) => (array) $row)->all();
}

// --- Ce que le jeu reçoit ---

it('sert le sponsor de la saison sur l\'accueil et sur le classement des villes', function () {
    spxSponsor();
    $player = gamer();

    $home = $this->actingAs($player, 'sanctum')->getJson('/api/v1/me')->assertOk();
    expectContract($home, 'get', '/me');
    $board = $this->getJson('/api/v1/leaderboards/cities')->assertOk();
    expectContract($board, 'get', '/leaderboards/cities');

    $expected = ['name' => 'Sponsor exemple A', 'logo_url' => Storage::disk('public')->url('sponsors/logo.png')];
    expect($home->json('data.season'))->toBe(['name' => 'Vodun', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-17', 'sponsor' => $expected])
        ->and($board->json('meta.sponsor'))->toBe($expected);
});

it('ne sert rien sans sponsor principal, et ne compte rien sans logo', function () {
    $player = gamer();

    // La saison du jeu de données n'a pas de sponsor.
    $season = Season::current();
    $season->forceFill(['status' => 'active'])->save();
    expect(spxHome($player)['sponsor'])->toBeNull()->and(spxBoard($player))->toBeNull();

    // Sponsor sans logo : son nom, rien de compté.
    $sponsor = Sponsor::create(['name' => 'Sans logo', 'tier' => 'bronze', 'amount' => 100000, 'status' => 'signed']);
    $season->forceFill(['sponsor_id' => $sponsor->id])->save();
    expect(spxHome($player)['sponsor'])->toBe(['name' => 'Sans logo', 'logo_url' => null])
        ->and(spxRows())->toBe([]);
});

// --- Ce que le serveur compte ---

it('compte un affichage par joueur, par jour et par emplacement', function () {
    spxSponsor();
    [$first, $second] = [gamer(), gamer()];

    spxHome($first);
    spxHome($first);
    spxBoard($first);
    spxHome($second);

    expect(spxRows())->toBe([
        ['player_id' => $first->id, 'placement' => 'home', 'seen_on' => '2027-01-03'],
        ['player_id' => $first->id, 'placement' => 'leaderboard', 'seen_on' => '2027-01-03'],
        ['player_id' => $second->id, 'placement' => 'home', 'seen_on' => '2027-01-03'],
    ]);

    $this->travelTo('2027-01-03 23:30:00'); // UTC : le 4 a commencé à Cotonou
    spxHome($first);
    expect(DB::table('sponsor_exposures')->where('player_id', $first->id)->where('placement', 'home')->orderBy('id')->pluck('seen_on')->all())
        ->toBe(['2027-01-03', '2027-01-04']);
});

it('n\'écrit plus rien au second appel du jour', function () {
    spxSponsor();
    $player = gamer();
    spxHome($player);
    spxBoard($player);

    DB::enableQueryLog();
    spxHome($player);
    spxBoard($player);

    $writes = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'sponsor_exposures'));
    expect($writes->all())->toBe([])->and(spxRows())->toHaveCount(2);
});

it('garde un seul affichage si le cache est vidé dans la journée', function () {
    spxSponsor();
    $player = gamer();
    spxHome($player);
    Cache::flush();
    spxHome($player);

    expect(spxRows())->toHaveCount(1);
});

it('montre l\'emplacement aux comptes de l\'équipe sans les compter', function () {
    spxSponsor();
    $staff = gamer();
    $staff->forceFill(['is_staff' => true])->save();

    expect(spxHome($staff)['sponsor']['name'])->toBe('Sponsor exemple A')
        ->and(spxBoard($staff))->not->toBeNull()
        ->and(spxRows())->toBe([]);
});

it('ne compte rien pour les partenaires de l\'API, qui ne voient pas le sponsor', function () {
    spxSponsor();

    $response = $this->getJson('/api/v1/partner/leaderboards/cities', asPartner('leaderboards:read'))->assertOk();

    expect($response->json('meta'))->not->toHaveKey('sponsor')->and(spxRows())->toBe([]);
});

// --- Le logo, dans la fiche du sponsor ---

// Le téléversement simulé de Filament ne reconnaît pas le type d'une image de test : ces tests vérifient
// le réglage du champ, pas un vrai envoi de fichier.
it('ne prend pour logo que du PNG ou du WebP de 50 Ko au plus, rangé sur le disque public', function () {
    $this->actingAs(AdminUser::factory()->role(AdminRole::Sales)->withTwoFactor()->create(), 'admin');
    $page = Livewire::test(ManageSponsors::class)->instance();

    $logo = collect(SponsorResource::form(Schema::make($page))->getComponents())->first(fn ($field) => $field->getName() === 'logo_path');

    expect($logo->getAcceptedFileTypes())->toBe(['image/png', 'image/webp'])
        ->and($logo->getMaxSize())->toBe(50)
        ->and($logo->getDiskName())->toBe('public')
        ->and($logo->getDirectory())->toBe('sponsors');
});

it('enregistre le thème sponsorisé depuis la fiche', function () {
    $this->actingAs(AdminUser::factory()->role(AdminRole::Sales)->withTwoFactor()->create(), 'admin');
    $sponsor = spxSponsor(null);

    Livewire::test(ManageSponsors::class)
        ->callAction(TestAction::make('edit')->table($sponsor), ['theme' => 'heritage'])
        ->assertHasNoActionErrors();

    expect($sponsor->refresh()->theme)->toBe('heritage');
});

// --- Relecture indépendante (groupe K) ---

it('ne sert ni ne compte le sponsor d\'une saison seulement programmée', function () {
    $sponsor = Sponsor::create(['name' => 'Sponsor exemple A', 'tier' => 'gold', 'amount' => 750000, 'status' => 'paid', 'logo_path' => 'sponsors/logo.png']);
    Season::query()->update(['status' => 'scheduled', 'sponsor_id' => $sponsor->id]);
    $player = gamer();

    expect(spxHome($player))->toMatchArray(['name' => 'Vodun', 'sponsor' => null])
        ->and(spxBoard($player))->toBeNull()
        ->and(spxRows())->toBe([]);

    Season::query()->update(['status' => 'active']);
    expect(spxHome($player)['sponsor']['name'])->toBe('Sponsor exemple A')->and(spxRows())->toHaveCount(1);
});

it('rend l\'accueil même si l\'affichage ne peut pas être noté, et le note au passage suivant', function () {
    spxSponsor();
    $player = gamer();
    $down = true;
    DB::connection()->beforeExecuting(function (string $query) use (&$down) {
        if ($down && str_starts_with($query, 'insert') && str_contains($query, 'sponsor_exposures')) {
            throw new RuntimeException('Base indisponible.');
        }
    });

    expect(spxHome($player)['sponsor']['name'])->toBe('Sponsor exemple A')->and(spxRows())->toBe([]);

    $down = false;
    spxHome($player);
    expect(spxRows())->toHaveCount(1);
});
