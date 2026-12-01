<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Merchants\Pages\ManageMerchants;
use App\Filament\Widgets\RevenueStats;
use App\Models\AdminUser;
use App\Models\ApiEndpointSetting;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantScan;
use App\Models\Player;
use App\Services\Dashboard;
use App\Services\Merchants;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Lot 8, groupe C : module « Commerçants et QR » et POST /qr/{code}/scan (docs/plans/lot-8.md).
// Les aides gamer() et expectContract() sont dans DuelMatchTest et ContractTest.

const MC_SCAN = '/qr/{code}/scan';

function mcMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

/** Commerce actif sauf mention contraire, comme après « Activer ». */
function mcMerchant(array $attributes = [], string $status = 'active'): Merchant
{
    $merchant = app(Merchants::class)->create($attributes + ['name' => 'Commerce exemple 1', 'city' => 'Ouidah', 'tier' => 'partner', 'qr_code' => 'OUI-001']);
    $merchant->forceFill(['status' => $status, 'activated_at' => $status === 'active' ? now() : null])->saveQuietly();

    return $merchant->refresh();
}

/** L'administrateur a ouvert le scan dans « Points d'accès » : il naît fermé. */
function mcOpen(): void
{
    ApiEndpointSetting::updateOrCreate(['method' => 'POST', 'path' => '/api/v1/qr/{code}/scan'], ['enabled' => true, 'auth' => 'player']);
}

function mcScan(Player $player, string $code, ?string $token): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson("/api/v1/qr/{$code}/scan", $token === null ? [] : ['token' => $token]);
}

// --- Droits ---

it('ouvre le module au commercial et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(mcMember($role), 'admin')->get('/admin/merchants')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

// --- Module ---

it('affiche les colonnes et les gestes de la démo', function () {
    $scanned = mcMerchant(['tier' => 'featured']);
    mcMerchant(['name' => 'Commerce exemple 4', 'city' => 'Grand-Popo', 'qr_code' => 'GPO-001'], 'pending');
    foreach (range(1, 2) as $n) {
        MerchantScan::create(['merchant_id' => $scanned->id, 'player_id' => gamer()->id, 'scanned_on' => '2027-01-03']);
    }

    $this->actingAs(mcMember(), 'admin')
        ->get('/admin/merchants')
        ->assertSeeInOrder(['Commerçants et QR', 'Nouveau commerce', 'Commerce', 'Ville', 'Formule', 'Code', 'Scans', 'Statut'])
        ->assertSee(['Commerce exemple 1', 'Ouidah', 'Grand-Popo', 'QR vedette', 'QR partenaire', 'OUI-001', 'GPO-001', 'Actif', 'En attente', 'QR code', 'Activer'])
        ->assertDontSee($scanned->qr_token);
});

it('crée un commerce en attente, au prix de sa formule, avec un jeton de QR qui ne va pas au journal', function (string $tier, int $price) {
    $this->actingAs(mcMember(), 'admin');

    Livewire::test(ManageMerchants::class)
        ->callAction('create', ['name' => 'Commerce exemple 5', 'city' => 'Cotonou', 'tier' => $tier, 'qr_code' => 'COT-002'])
        ->assertHasNoActionErrors();

    $merchant = Merchant::sole();

    expect($merchant)->name->toBe('Commerce exemple 5')->city->toBe('Cotonou')->tier->toBe($tier)->price->toBe($price)
        ->qr_code->toBe('COT-002')->activated_at->toBeNull()
        ->and($merchant->refresh())->status->toBe('pending')->currency->toBe('XOF')->country->toBe('BJ')
        ->and(strlen($merchant->qr_token))->toBe(32)
        ->and(AuditLog::where('action', 'merchant.created')->count())->toBe(1)
        ->and(AuditLog::all()->toJson())->not->toContain($merchant->qr_token);
})->with([['partner', 15000], ['featured', 40000]]);

it('refuse un commerce sans nom, au code mal formé ou déjà pris', function (array $overrides, string $field) {
    $this->actingAs(mcMember(), 'admin');
    mcMerchant();

    Livewire::test(ManageMerchants::class)
        ->callAction('create', $overrides + ['name' => 'Autre', 'city' => 'Ouidah', 'tier' => 'partner', 'qr_code' => 'OUI-009'])
        ->assertHasActionErrors([$field]);

    expect(Merchant::count())->toBe(1);
})->with([
    'sans nom' => [['name' => ''], 'name'],
    'sans ville' => [['city' => ''], 'city'],
    'formule inconnue' => [['tier' => 'gold'], 'tier'],
    'code en minuscules' => [['qr_code' => 'oui-009'], 'qr_code'],
    'code avec espace' => [['qr_code' => 'OUI 009'], 'qr_code'],
    'code déjà pris' => [['qr_code' => 'OUI-001'], 'qr_code'],
]);

it('corrige le prix d\'une fiche sans changer son code', function () {
    $this->actingAs(mcMember(), 'admin');
    $merchant = mcMerchant();

    Livewire::test(ManageMerchants::class)
        ->callAction(TestAction::make('edit')->table($merchant), ['price' => 12000, 'qr_code' => 'AUTRE-1'])
        ->assertHasNoActionErrors();

    expect($merchant->refresh())->price->toBe(12000)->qr_code->toBe('OUI-001');
});

it('active un commerce en attente, une seule fois', function () {
    $this->actingAs(mcMember(), 'admin');
    $merchant = mcMerchant(status: 'pending');

    Livewire::test(ManageMerchants::class)->callAction(TestAction::make('activate')->table($merchant))->assertNotified('Commerce activé');

    expect($merchant->refresh())->status->toBe('active')->activated_at->not->toBeNull()
        ->and(AuditLog::where('action', 'merchant.updated')->latest('id')->first()->after)->toMatchArray(['status' => 'active']);

    Livewire::test(ManageMerchants::class)->assertActionHidden(TestAction::make('activate')->table($merchant));
    expect(fn () => app(Merchants::class)->activate($merchant))->toThrow(DomainException::class);
});

it('produit un QR qui porte l\'adresse du commerce et son jeton', function () {
    config(['duel.frontend_url' => 'https://jeu.example/']);
    $this->actingAs(mcMember(), 'admin');
    $merchant = mcMerchant();
    $merchants = app(Merchants::class);

    expect($merchants->url($merchant))->toBe("https://jeu.example/#/qr/OUI-001?t={$merchant->qr_token}")
        ->and($merchants->qrImage($merchant))->toStartWith('data:image/svg+xml;base64,');

    // La fenêtre « QR code » montre l'image, le code lisible et l'adresse imprimée.
    $shown = (string) Livewire::test(ManageMerchants::class)->instance()->getTable()->getAction('qr')->record($merchant)->getModalContent();
    expect($shown)->toContain('data:image/svg+xml;base64,', 'OUI-001', "https://jeu.example/#/qr/OUI-001?t={$merchant->qr_token}");
});

it('remplace le jeton du QR : l\'ancienne affiche ne répond plus', function () {
    mcOpen();
    $this->actingAs(mcMember(), 'admin');
    $merchant = mcMerchant();
    $old = $merchant->qr_token;

    Livewire::test(ManageMerchants::class)->callAction(TestAction::make('rotate')->table($merchant))->assertNotified('QR remplacé');

    $new = $merchant->refresh()->qr_token;
    expect($new)->not->toBe($old)
        ->and(AuditLog::all()->toJson())->not->toContain($old)->not->toContain($new);

    $player = gamer();
    mcScan($player, 'OUI-001', $old)->assertStatus(404);
    mcScan($player, 'OUI-001', $new)->assertOk();
});

it('supprime un commerce jamais scanné, pas un commerce déjà scanné', function () {
    $this->actingAs(mcMember(), 'admin');
    $fresh = mcMerchant(['qr_code' => 'OUI-002']);
    $scanned = mcMerchant();
    MerchantScan::create(['merchant_id' => $scanned->id, 'player_id' => gamer()->id, 'scanned_on' => '2027-01-03']);

    Livewire::test(ManageMerchants::class)
        ->assertActionHidden(TestAction::make('delete')->table($scanned))
        ->callAction(TestAction::make('delete')->table($fresh));

    expect(Merchant::pluck('qr_code')->all())->toBe(['OUI-001'])
        ->and(AuditLog::where('action', 'merchant.deleted')->count())->toBe(1);
});

// --- POST /qr/{code}/scan ---

it('naît fermé : 503 tant qu\'un administrateur n\'a pas ouvert le scan', function () {
    $merchant = mcMerchant();

    expectContract(mcScan(gamer(), 'OUI-001', $merchant->qr_token)->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled'), 'post', MC_SCAN);
    expect(MerchantScan::count())->toBe(0);
});

it('note le passage et rend le commerce, sans rien donner au joueur', function () {
    mcOpen();
    $merchant = mcMerchant(['tier' => 'featured']);
    $player = gamer();
    $before = $player->only(['elo', 'streak_days']);

    $response = mcScan($player, 'oui-001', $merchant->qr_token)->assertOk(); // le code se lit sans tenir compte de la casse

    expectContract($response, 'post', MC_SCAN);
    expect($response->json('data'))->toBe(['merchant' => ['name' => 'Commerce exemple 1', 'city' => 'Ouidah', 'featured' => true], 'coupons' => []])
        ->and(MerchantScan::sole())->merchant_id->toBe($merchant->id)->player_id->toBe($player->id)
        ->and($player->refresh()->only(['elo', 'streak_days']))->toBe($before)
        ->and(DB::table('player_cards')->where('player_id', $player->id)->count())->toBe(0);
});

it('compte un passage par joueur, par commerce et par jour', function () {
    mcOpen();
    $this->travelTo('2027-01-03 10:00:00');
    $merchant = mcMerchant();
    $other = mcMerchant(['qr_code' => 'OUI-002']);
    [$first, $second] = [gamer(), gamer()];

    mcScan($first, 'OUI-001', $merchant->qr_token)->assertOk();
    mcScan($first, 'OUI-001', $merchant->qr_token)->assertOk(); // rejoué : rien de plus
    mcScan($second, 'OUI-001', $merchant->qr_token)->assertOk();
    mcScan($first, 'OUI-002', $other->qr_token)->assertOk();
    expect(MerchantScan::count())->toBe(3);

    $this->travelTo('2027-01-04 10:00:00');
    mcScan($first, 'OUI-001', $merchant->qr_token)->assertOk();

    expect(MerchantScan::where('merchant_id', $merchant->id)->where('player_id', $first->id)->orderBy('scanned_on')->pluck('scanned_on')->all())
        ->toBe(['2027-01-03', '2027-01-04']);
});

it('compte le jour à l\'heure de Cotonou', function () {
    mcOpen();
    $merchant = mcMerchant();
    $this->travelTo('2027-01-03 23:30:00'); // UTC : il est déjà 00 h 30 le 4 à Cotonou

    mcScan(gamer(), 'OUI-001', $merchant->qr_token)->assertOk();

    expect(MerchantScan::sole()->scanned_on)->toBe('2027-01-04');
});

it('répond 404 sans distinction pour un commerce inconnu, en attente, ou un jeton faux', function (string $code, string $token) {
    mcOpen();
    mcMerchant()->forceFill(['qr_token' => 'jeton-du-commerce-actif'])->saveQuietly();
    mcMerchant(['qr_code' => 'GPO-001'], 'pending')->forceFill(['qr_token' => 'jeton-du-commerce-en-attente'])->saveQuietly();

    $response = mcScan(gamer(), $code, $token)->assertStatus(404)->assertJsonPath('error.code', 'not_found');

    expectContract($response, 'post', MC_SCAN);
    expect(MerchantScan::count())->toBe(0);
})->with([
    'commerce inconnu' => ['ZZZ-999', 'jeton-du-commerce-actif'],
    'commerce en attente' => ['GPO-001', 'jeton-du-commerce-en-attente'],
    'jeton faux' => ['OUI-001', 'jeton-invente'],
    'jeton d\'un autre commerce' => ['OUI-001', 'jeton-du-commerce-en-attente'],
]);

it('exige un joueur et un jeton', function () {
    mcOpen();
    $merchant = mcMerchant();

    expectContract($this->postJson('/api/v1/qr/OUI-001/scan', ['token' => $merchant->qr_token])->assertStatus(401), 'post', MC_SCAN);
    expectContract(mcScan(gamer(), 'OUI-001', null)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed'), 'post', MC_SCAN);
});

it('purge les passages de plus de 90 jours', function () {
    $merchant = mcMerchant();
    MerchantScan::create(['merchant_id' => $merchant->id, 'player_id' => gamer()->id, 'scanned_on' => '2026-08-01'])->forceFill(['created_at' => now()->subDays(91)])->save();
    $kept = MerchantScan::create(['merchant_id' => $merchant->id, 'player_id' => gamer()->id, 'scanned_on' => '2026-11-01'])->forceFill(['created_at' => now()->subDays(89)]);
    $kept->save();

    $this->artisan('model:prune', ['--model' => [MerchantScan::class]])->assertSuccessful();

    expect(MerchantScan::pluck('id')->all())->toBe([$kept->id]);
});

// --- Revenus ---

it('ajoute les commerçants actifs aux revenus du tableau de bord', function () {
    mcMerchant(['tier' => 'featured']);
    mcMerchant(['qr_code' => 'OUI-002']);
    mcMerchant(['qr_code' => 'GPO-001'], 'pending'); // pas encore réglé : ne compte pas

    expect(app(Dashboard::class)->revenue()['merchants'])->toBe(55000);

    $this->actingAs(mcMember(), 'admin');
    Livewire::test(RevenueStats::class)->assertSee(['Commerçants actifs', '55 000 FCFA']);
});

// Relecture indépendante (groupe K) : le bouton caché ne suffit pas, l'action revérifie la politique.
it('refuse « Activer » et « Remplacer le QR » à qui n\'a pas le droit, même appelés sans passer par le bouton', function (string $action) {
    $this->actingAs(mcMember(), 'admin');
    $merchant = mcMerchant(status: 'pending');
    $token = $merchant->qr_token;
    $table = Livewire::test(ManageMerchants::class)->instance()->getTable();

    $this->actingAs(mcMember(AdminRole::Support), 'admin');

    expect(fn () => $table->getAction($action)->record($merchant)->call())
        ->toThrow(fn (HttpException $refusal) => expect($refusal->getStatusCode())->toBe(403))
        ->and($merchant->refresh())->status->toBe('pending')->qr_token->toBe($token);
})->with(['activate', 'rotate']);
