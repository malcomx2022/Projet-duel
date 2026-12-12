<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Filament\Resources\Merchants\Pages\ManageMerchants;
use App\Models\AdminUser;
use App\Models\ApiEndpointSetting;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Merchant;
use App\Models\MerchantScan;
use App\Models\Player;
use App\Services\Coupons;
use Filament\Actions\Testing\TestAction;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Lot 8, groupe D : module « Coupons » et POST /coupons/{code}/redeem (docs/plans/lot-8.md).
// Les aides mcMerchant(), mcOpen() et mcScan() sont dans MerchantTest, gamer() dans DuelMatchTest,
// expectContract() dans ContractTest.

const CP_REDEEM = '/coupons/{code}/redeem';

beforeEach(fn () => $this->travelTo('2027-01-03 12:00:00'));

function cpMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

/** Coupon actif de dix utilisations, valable jusqu'au 17 janvier 2027, chez un commerce actif. */
function cpCoupon(array $attributes = [], ?Merchant $merchant = null, string $discount = '10 % sur l\'addition'): Coupon
{
    $merchant ??= Merchant::first() ?? mcMerchant();
    $coupon = app(Coupons::class)->save(null, $attributes + [
        'code' => 'VODUN-REPAS', 'merchant_id' => $merchant->id, 'max_uses' => 10, 'expires_on' => '2027-01-17', 'discount' => $discount,
    ]);
    if (isset($attributes['status'])) {
        $coupon->forceFill(['status' => $attributes['status']])->saveQuietly();
    }

    return $coupon->refresh();
}

/** Joueur au téléphone vérifié. */
function cpPlayer(string $phone = '+22901970000'): Player
{
    static $n = 0;
    $player = gamer();
    $player->forceFill(['phone' => $phone.str_pad((string) ++$n, 2, '0', STR_PAD_LEFT), 'phone_verified_at' => now()])->save();

    return $player->refresh();
}

/** L'administrateur a ouvert le scan et l'utilisation dans « Points d'accès ». */
function cpOpen(): void
{
    mcOpen();
    ApiEndpointSetting::updateOrCreate(['method' => 'POST', 'path' => '/api/v1/coupons/{code}/redeem'], ['enabled' => true, 'auth' => 'player']);
}

/** Le joueur vient de scanner le QR du commerce : il est sur place. */
function cpOnSite(Player $player, Merchant $merchant): void
{
    mcScan($player, $merchant->qr_code, $merchant->qr_token)->assertOk();
}

function cpRedeem(Player $player, string $code = 'VODUN-REPAS'): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson("/api/v1/coupons/{$code}/redeem");
}

// --- Droits ---

it('ouvre le module au commercial et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(cpMember($role), 'admin')->get('/admin/coupons')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

// --- Module ---

it('affiche les colonnes et les statuts de la démo, « Expiré » déduit de la date', function () {
    cpCoupon();
    cpCoupon(['code' => 'OUIDAH-BOISSON', 'status' => 'suspended'], discount: 'Une boisson offerte');
    cpCoupon(['code' => 'NOEL-ARTISAN', 'expires_on' => '2026-12-31'], discount: '1 000 FCFA de remise');

    $this->actingAs(cpMember(), 'admin')
        ->get('/admin/coupons')
        ->assertSeeInOrder(['Coupons', 'Nouveau coupon', 'Code', 'Commerce', 'Remise', 'Utilisés', 'Plafond', 'Expire le', 'Statut'])
        ->assertSee(['VODUN-REPAS', 'Commerce exemple 1', '10 % sur l\'addition', 'Une boisson offerte', '17/01/2027', 'Actif', 'Suspendu', 'Expiré', 'Suspendre', 'Réactiver']);
});

it('montre « Épuisé » quand le plafond est atteint, et le filtre le sépare des actifs', function () {
    $this->actingAs(cpMember(), 'admin');
    $active = cpCoupon();
    $exhausted = cpCoupon(['code' => 'OUIDAH-BOISSON', 'max_uses' => 2], discount: 'Une boisson offerte');
    $exhausted->forceFill(['uses_count' => 2])->saveQuietly();

    Livewire::test(ManageCoupons::class)
        ->assertTableColumnFormattedStateSet('state', 'Épuisé', $exhausted)
        ->assertTableColumnFormattedStateSet('state', 'Actif', $active)
        // Le scan le refuse déjà (Coupons::redeem) ; le suspendre reste possible, comme avant.
        ->assertActionVisible(TestAction::make('suspend')->table($exhausted))
        ->filterTable('status', 'exhausted')
        ->assertCanSeeTableRecords([$exhausted])
        ->assertCanNotSeeTableRecords([$active])
        ->filterTable('status', 'active')
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$exhausted]);
});

it('crée un coupon actif, avec sa remise en français', function () {
    $this->actingAs(cpMember(), 'admin');
    $merchant = mcMerchant();

    Livewire::test(ManageCoupons::class)
        ->callAction('create', ['code' => 'VODUN-REPAS', 'merchant_id' => $merchant->id, 'discount' => '10 % sur l\'addition', 'max_uses' => 200, 'expires_on' => '2027-01-17'])
        ->assertHasNoActionErrors();

    $coupon = Coupon::sole();
    expect($coupon->refresh())->code->toBe('VODUN-REPAS')->merchant_id->toBe($merchant->id)->max_uses->toBe(200)->uses_count->toBe(0)->status->toBe('active')
        ->and($coupon->expires_on->toDateString())->toBe('2027-01-17')
        ->and($coupon->translations()->sole())->locale->toBe('fr')->discount->toBe('10 % sur l\'addition')
        ->and(AuditLog::where('action', 'coupon.created')->count())->toBe(1);
});

it('refuse un coupon mal formé', function (array $overrides, string $field) {
    $this->actingAs(cpMember(), 'admin');
    cpCoupon();

    Livewire::test(ManageCoupons::class)
        ->callAction('create', $overrides + ['code' => 'AUTRE-1', 'merchant_id' => Merchant::first()->id, 'discount' => 'Remise', 'max_uses' => 5, 'expires_on' => '2027-01-17'])
        ->assertHasActionErrors([$field]);

    expect(Coupon::count())->toBe(1);
})->with([
    'code en minuscules' => [['code' => 'vodun-2'], 'code'],
    'code déjà pris' => [['code' => 'VODUN-REPAS'], 'code'],
    'sans commerce' => [['merchant_id' => null], 'merchant_id'],
    'sans remise' => [['discount' => ''], 'discount'],
    'plafond nul' => [['max_uses' => 0], 'max_uses'],
    'sans date' => [['expires_on' => null], 'expires_on'],
]);

it('modifie la remise et le plafond sans changer le code', function () {
    $this->actingAs(cpMember(), 'admin');
    $coupon = cpCoupon();

    Livewire::test(ManageCoupons::class)
        ->callAction(TestAction::make('edit')->table($coupon), ['discount' => '15 % sur l\'addition', 'max_uses' => 50, 'code' => 'AUTRE'])
        ->assertHasNoActionErrors();

    expect($coupon->refresh())->code->toBe('VODUN-REPAS')->max_uses->toBe(50)
        ->and($coupon->translations()->sole()->discount)->toBe('15 % sur l\'addition');
});

it('suspend puis réactive un coupon, au journal', function () {
    $this->actingAs(cpMember(), 'admin');
    $coupon = cpCoupon();

    Livewire::test(ManageCoupons::class)->callAction(TestAction::make('suspend')->table($coupon))->assertNotified('Coupon suspendu');
    expect($coupon->refresh()->status)->toBe('suspended');

    Livewire::test(ManageCoupons::class)->callAction(TestAction::make('reactivate')->table($coupon))->assertNotified('Coupon réactivé');
    expect($coupon->refresh()->status)->toBe('active')
        ->and(AuditLog::where('action', 'coupon.updated')->count())->toBe(2);
});

it('supprime un coupon jamais utilisé, pas un coupon utilisé ; un commerce qui a des coupons ne se supprime pas', function () {
    $this->actingAs(cpMember(AdminRole::Admin), 'admin');
    $used = cpCoupon();
    $fresh = cpCoupon(['code' => 'JAMAIS-SERVI']);
    CouponRedemption::create(['coupon_id' => $used->id, 'player_id' => gamer()->id, 'phone_hash' => hash('sha256', 'x'), 'control_code' => 'K7P4']);

    Livewire::test(ManageCoupons::class)
        ->assertActionHidden(TestAction::make('delete')->table($used))
        ->callAction(TestAction::make('delete')->table($fresh));
    Livewire::test(ManageMerchants::class)->assertActionHidden(TestAction::make('delete')->table($used->merchant));

    expect(Coupon::pluck('code')->all())->toBe(['VODUN-REPAS']);
});

it('montre les utilisations d\'un coupon avec leur code de contrôle, sans numéro', function () {
    cpOpen();
    $coupon = cpCoupon();
    $player = cpPlayer();
    cpOnSite($player, $coupon->merchant);
    $control = cpRedeem($player)->assertStatus(201)->json('data.control');

    $this->actingAs(cpMember(), 'admin');
    $page = Livewire::test(ManageCoupons::class);
    $shown = (string) $page->instance()->getTable()->getAction('uses')->record($coupon->refresh())->getModalContent();

    expect($shown)->toContain($control, $player->nickname, '03/01/2027 13:00')->not->toContain($player->phone);
    // Le module des commerçants compte les coupons utilisés, comme la démo.
    $this->get('/admin/merchants')->assertSeeInOrder(['Scans', 'Coupons']);
});

// --- POST /coupons/{code}/redeem ---

it('naît fermé : 503 tant qu\'un administrateur n\'a pas ouvert l\'utilisation', function () {
    cpCoupon();

    expectContract(cpRedeem(cpPlayer())->assertStatus(503)->assertJsonPath('error.code', 'endpoint_disabled'), 'post', CP_REDEEM);
    expect(CouponRedemption::count())->toBe(0);
});

it('utilise un coupon une fois, et rend la même utilisation si la demande est rejouée', function () {
    cpOpen();
    $coupon = cpCoupon();
    $player = cpPlayer();
    cpOnSite($player, $coupon->merchant);

    $first = cpRedeem($player, 'vodun-repas')->assertStatus(201); // le code se lit sans tenir compte de la casse
    expectContract($first, 'post', CP_REDEEM);
    expect($first->json('data'))->toMatchArray([
        'code' => 'VODUN-REPAS', 'merchant' => 'Commerce exemple 1', 'discount' => '10 % sur l\'addition', 'redeemed_at' => '2027-01-03T12:00:00Z',
    ])->and($first->json('data.control'))->toMatch('/^[A-HJ-NP-Z2-9]{4}$/');

    $this->travel(5)->minutes();
    $again = cpRedeem($player)->assertStatus(200);
    expectContract($again, 'post', CP_REDEEM);

    $redemption = CouponRedemption::sole();
    expect($again->json('data'))->toBe($first->json('data'))
        ->and($coupon->refresh()->uses_count)->toBe(1)
        ->and($redemption)->player_id->toBe($player->id)->phone_hash->toBe(hash_hmac('sha256', $player->phone, config('app.key')))->phone_hash->not->toBe(hash('sha256', $player->phone))
        ->and($first->getContent())->not->toContain($player->phone)
        // L'utilisation d'un joueur n'est pas un geste de l'équipe : rien au journal.
        ->and(AuditLog::where('action', 'coupon.updated')->count())->toBe(0);
});

it('répond 404 pour un coupon inconnu', function () {
    cpOpen();

    expectContract(cpRedeem(cpPlayer(), 'INCONNU')->assertStatus(404)->assertJsonPath('error.code', 'not_found'), 'post', CP_REDEEM);
});

it('exige un joueur', function () {
    cpOpen();
    cpCoupon();

    expectContract($this->postJson('/api/v1/coupons/VODUN-REPAS/redeem')->assertStatus(401), 'post', CP_REDEEM);
});

it('refuse sans téléphone vérifié, même sur place', function () {
    cpOpen();
    $coupon = cpCoupon();
    $guest = gamer();
    cpOnSite($guest, $coupon->merchant);

    $response = cpRedeem($guest)->assertStatus(403)->assertJsonPath('error.code', 'forbidden')->assertJsonPath('error.details.reason', 'phone_unverified');

    expectContract($response, 'post', CP_REDEEM);
    expect(CouponRedemption::count())->toBe(0);
});

it('refuse sans scan du commerce dans le quart d\'heure', function (Closure $before) {
    cpOpen();
    $coupon = cpCoupon();
    $player = cpPlayer();
    $before($player, $coupon);

    cpRedeem($player)->assertStatus(403)->assertJsonPath('error.details.reason', 'scan_required');
    expect($coupon->refresh()->uses_count)->toBe(0);
})->with([
    'jamais scanné' => [fn () => null],
    'scan vieux de seize minutes' => [function (Player $player, Coupon $coupon) {
        cpOnSite($player, $coupon->merchant);
        test()->travel(16)->minutes();
    }],
    'scan d\'un autre commerce' => [fn (Player $player) => cpOnSite($player, mcMerchant(['qr_code' => 'COT-001', 'city' => 'Cotonou']))],
    'scan d\'un autre joueur' => [fn (Player $player, Coupon $coupon) => cpOnSite(cpPlayer(), $coupon->merchant)],
]);

it('accepte après un nouveau scan le même jour : l\'heure du passage est rafraîchie', function () {
    cpOpen();
    $coupon = cpCoupon();
    $player = cpPlayer();
    cpOnSite($player, $coupon->merchant);
    $this->travel(2)->hours();

    cpRedeem($player)->assertStatus(403);
    cpOnSite($player, $coupon->merchant);
    cpRedeem($player)->assertStatus(201);

    expect(MerchantScan::count())->toBe(1); // toujours un passage par jour
});

it('refuse un coupon suspendu, expiré ou épuisé', function (array $attributes, string $reason, ?string $at = null) {
    cpOpen();
    $coupon = cpCoupon($attributes);
    if ($reason === 'exhausted') {
        $other = cpPlayer();
        cpOnSite($other, $coupon->merchant);
        cpRedeem($other)->assertStatus(201);
    }
    if ($at) {
        $this->travelTo($at);
    }
    $player = cpPlayer();
    cpOnSite($player, $coupon->merchant);

    $response = cpRedeem($player)->assertStatus(409)->assertJsonPath('error.code', 'conflict')->assertJsonPath('error.details.reason', $reason);

    expectContract($response, 'post', CP_REDEEM);
    expect(CouponRedemption::where('player_id', $player->id)->count())->toBe(0);
})->with([
    'suspendu' => [['status' => 'suspended'], 'suspended'],
    'expiré depuis hier à Cotonou' => [[], 'expired', '2027-01-17 23:30:00'], // UTC : le 18 a commencé à Cotonou
    'plafond atteint' => [['max_uses' => 1], 'exhausted'],
]);

it('accepte encore le dernier jour', function () {
    cpOpen();
    $coupon = cpCoupon();
    $this->travelTo('2027-01-17 22:30:00'); // 23 h 30 à Cotonou, le 17
    $player = cpPlayer();
    cpOnSite($player, $coupon->merchant);

    cpRedeem($player)->assertStatus(201);
});

it('ne sert un numéro qu\'une fois, même repris par un autre compte', function () {
    cpOpen();
    $coupon = cpCoupon();
    $first = cpPlayer();
    cpOnSite($first, $coupon->merchant);
    cpRedeem($first)->assertStatus(201);

    // Le numéro passe sur un autre compte (premier compte supprimé, numéro revérifié).
    $phone = $first->phone;
    $first->delete();
    $second = gamer();
    $second->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();
    cpOnSite($second, $coupon->merchant);

    cpRedeem($second)->assertStatus(409)->assertJsonPath('error.details.reason', 'already_used');
    expect($coupon->refresh()->uses_count)->toBe(1);
});

// --- Coupons montrés au scan ---

it('montre au scan les coupons en cours du commerce, et ceux que le joueur a déjà utilisés', function () {
    cpOpen();
    $merchant = mcMerchant();
    cpCoupon();
    cpCoupon(['code' => 'OUIDAH-BOISSON', 'max_uses' => 1, 'expires_on' => '2027-01-10'], discount: 'Une boisson offerte');
    cpCoupon(['code' => 'SUSPENDU', 'status' => 'suspended']);
    cpCoupon(['code' => 'NOEL-ARTISAN', 'expires_on' => '2026-12-31']);
    cpCoupon(['code' => 'AILLEURS'], mcMerchant(['qr_code' => 'COT-001']));
    $taker = cpPlayer();
    cpOnSite($taker, $merchant);
    cpRedeem($taker, 'OUIDAH-BOISSON')->assertStatus(201);
    $player = cpPlayer();
    cpOnSite($player, $merchant);
    cpRedeem($player)->assertStatus(201);

    $response = mcScan($player, 'OUI-001', $merchant->qr_token)->assertOk();

    expectContract($response, 'post', '/qr/{code}/scan');
    expect($response->json('data.coupons'))->toBe([
        ['code' => 'OUIDAH-BOISSON', 'discount' => 'Une boisson offerte', 'expires_on' => '2027-01-10', 'available' => false, 'used' => false],
        ['code' => 'VODUN-REPAS', 'discount' => '10 % sur l\'addition', 'expires_on' => '2027-01-17', 'available' => true, 'used' => true],
    ]);
});

it('rend la remise dans la langue du joueur, à défaut en français', function () {
    cpOpen();
    $merchant = mcMerchant();
    cpCoupon()->translations()->create(['locale' => 'en', 'discount' => '10% off the bill']);
    cpCoupon(['code' => 'SANS-ANGLAIS'], discount: 'Une boisson offerte');
    $player = cpPlayer();

    $coupons = $this->actingAs($player, 'sanctum')
        ->postJson('/api/v1/qr/OUI-001/scan', ['token' => $merchant->qr_token], ['Accept-Language' => 'en'])->assertOk()->json('data.coupons');

    expect(array_column($coupons, 'discount', 'code'))->toBe(['VODUN-REPAS' => '10% off the bill', 'SANS-ANGLAIS' => 'Une boisson offerte']);
});

// --- Relecture indépendante (groupe K) ---

it('refuse « Suspendre » à qui n\'a pas le droit, même appelé sans passer par le bouton', function () {
    $this->actingAs(cpMember(), 'admin');
    $coupon = cpCoupon();
    $table = Livewire::test(ManageCoupons::class)->instance()->getTable();

    $this->actingAs(cpMember(AdminRole::Support), 'admin');

    expect(fn () => $table->getAction('suspend')->record($coupon)->call())
        ->toThrow(fn (HttpException $refusal) => expect($refusal->getStatusCode())->toBe(403))
        ->and($coupon->refresh()->status)->toBe('active');
});

it('montre « utilisé » au scan le coupon déjà servi à ce numéro sur un autre compte', function () {
    cpOpen();
    $coupon = cpCoupon();
    $first = cpPlayer();
    cpOnSite($first, $coupon->merchant);
    cpRedeem($first)->assertStatus(201);

    $phone = $first->phone;
    $first->delete();
    $second = gamer();
    $second->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();

    expect(mcScan($second, 'OUI-001', $coupon->merchant->qr_token)->assertOk()->json('data.coupons.0'))
        ->toMatchArray(['code' => 'VODUN-REPAS', 'used' => true]);

    // Le même numéro, pas encore vérifié sur ce compte : rien ne le rattache à l'utilisation.
    $second->forceFill(['phone_verified_at' => null])->save();
    expect(mcScan($second, 'OUI-001', $coupon->merchant->qr_token)->json('data.coupons.0.used'))->toBeFalse();
});

it('compte les appels du coupon à part de ceux du scan', function () {
    cpOpen();
    $merchant = mcMerchant();
    $player = cpPlayer();

    foreach (range(1, 20) as $call) {
        mcScan($player, 'OUI-001', 'jeton-faux')->assertStatus(404);
    }

    // Vingt scans ne consomment pas la limite de dix du coupon : chaque route a son compteur.
    mcScan($player, 'OUI-001', $merchant->qr_token)->assertStatus(429);
    cpRedeem($player, 'INCONNU')->assertStatus(404);
});
