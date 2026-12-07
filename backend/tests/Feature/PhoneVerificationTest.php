<?php

use App\Jobs\SendVerificationCode;
use App\Models\Player;
use App\Services\PhoneNumber;
use App\Services\Settings;
use App\Sms\LogSmsSender;
use App\Sms\SmsSender;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

// Lot 4, groupe A : vérification du téléphone (docs/plans/lot-4.md).

const PV_PHONE = '+2290197000000';

beforeEach(function () {
    $this->seed();
    Queue::fake();
});

function pvPlayer(array $attributes = []): Player
{
    return Player::factory()->create($attributes)->refresh();
}

function pvRequest(Player $player, string $phone = '01 97 00 00 00'): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson('/api/v1/players/verify-phone', ['phone' => $phone]);
}

function pvConfirm(Player $player, string $code): TestResponse
{
    return test()->actingAs($player, 'sanctum')->postJson('/api/v1/players/verify-phone/confirm', ['code' => $code]);
}

// Le code du dernier SMS mis en file : la seule façon de le connaître, il n'est écrit nulle part ailleurs.
function pvCode(): string
{
    return Queue::pushed(SendVerificationCode::class)->last()->code;
}

function pvWrong(): string
{
    return pvCode() === '000000' ? '111111' : '000000';
}

// --- A2 : format international ---

it('ramène toutes les écritures d\'un numéro à une seule', function (string $raw, string $country, ?string $expected) {
    expect(PhoneNumber::normalize($raw, $country))->toBe($expected);
})->with([
    'Bénin, dix chiffres' => ['0197000000', 'BJ', PV_PHONE],
    'Bénin, dix chiffres espacés' => ['01 97 00 00 00', 'BJ', PV_PHONE],
    'Bénin, ancienne écriture à huit chiffres' => ['97 00 00 00', 'BJ', PV_PHONE],
    'Bénin, indicatif et dix chiffres' => ['+229 01 97 00 00 00', 'BJ', PV_PHONE],
    'Bénin, indicatif et huit chiffres' => ['+22997000000', 'BJ', PV_PHONE],
    'Bénin, indicatif en 00' => ['00229 97 00 00 00', 'BJ', PV_PHONE],
    'numéro béninois saisi depuis Paris' => ['+229 01 97 00 00 00', 'FR', PV_PHONE],
    'France, écriture nationale' => ['06 12 34 56 78', 'FR', '+33612345678'],
    'trop court' => ['12345', 'BJ', null],
    'pas un numéro' => ['bonjour', 'BJ', null],
    'vide' => ['  ', 'BJ', null],
]);

// --- A3 et A4 : demander un code ---

it('envoie un code par la file d\'attente, sans jamais l\'écrire en clair', function () {
    $player = pvPlayer();

    pvRequest($player)
        ->assertStatus(202)
        ->assertExactJson(['data' => ['phone' => '+229 •••• ••00', 'expires_in' => 600]]);

    Queue::assertPushed(SendVerificationCode::class, 1);
    $job = Queue::pushed(SendVerificationCode::class)->first();
    $row = DB::table('phone_verifications')->sole();

    expect($job)->toBeInstanceOf(ShouldBeEncrypted::class) // le code est chiffré dans la file
        ->and($job->phone)->toBe(PV_PHONE)
        ->and($job->code)->toMatch('/^\d{6}$/')
        ->and($row->phone)->toBe(PV_PHONE)
        ->and($row->code_hash)->not->toContain($job->code)
        ->and(json_encode($row))->not->toContain($job->code)
        // Rien n'est vérifié tant que le code n'est pas saisi.
        ->and($player->refresh()->phone_verified_at)->toBeNull();
});

it('remet au pilote le texte du SMS, dans la langue du joueur', function (string $locale, string $start) {
    $sent = new ArrayObject; // un objet, pour que le faux expéditeur et le test regardent la même liste
    $this->app->bind(SmsSender::class, fn () => new class($sent) implements SmsSender
    {
        public function __construct(private ArrayObject $sent) {}

        public function send(string $phone, string $message): void
        {
            $this->sent[] = [$phone, $message];
        }
    });

    (new SendVerificationCode(PV_PHONE, '482913', $locale))->handle(app(SmsSender::class));

    expect($sent)->toHaveCount(1)
        ->and($sent[0][0])->toBe(PV_PHONE)
        ->and($sent[0][1])->toStartWith($start)->toContain('482913')
        ->and(mb_strlen($sent[0][1]))->toBeLessThanOrEqual(160);
})->with([['fr', 'Duel Bénin : votre code est'], ['en', 'Duel Bénin: your code is']]);

it('refuse le pilote « journal » en production : un code n\'a rien à faire dans un journal', function () {
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => (new LogSmsSender)->send(PV_PHONE, 'code'))->toThrow(LogicException::class);
});

it('refuse un numéro invalide, et n\'envoie rien', function (string $phone) {
    pvRequest(pvPlayer(), $phone)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.details.phone.0', "Ce numéro de téléphone n'est pas valide.");

    Queue::assertNothingPushed();
})->with(['12345', 'bonjour']);

it('exige un joueur connecté et non suspendu', function () {
    $this->postJson('/api/v1/players/verify-phone', ['phone' => '0197000000'])->assertStatus(401);
    pvRequest(pvPlayer(['status' => 'suspended']))->assertStatus(403);
});

it('répond 409 au joueur qui a déjà vérifié ce numéro', function () {
    pvRequest(pvPlayer(['phone' => PV_PHONE, 'phone_verified_at' => now()]))->assertStatus(409);

    Queue::assertNothingPushed();
});

// --- A4 : saisir le code ---

it('vérifie le téléphone avec le bon code', function () {
    $player = pvPlayer();
    pvRequest($player);

    pvConfirm($player, pvCode())
        ->assertOk()
        ->assertJsonPath('data.player.id', $player->id)
        ->assertJsonPath('data.player.phone_verified', true)
        ->assertJsonPath('data.token', null)
        ->assertJsonPath('data.recovered', false);

    expect($player->refresh()->phone)->toBe(PV_PHONE)
        ->and($player->phone_verified_at)->not->toBeNull();
});

it('refuse un code faux et compte l\'essai', function () {
    $player = pvPlayer();
    pvRequest($player);

    pvConfirm($player, pvWrong())
        ->assertStatus(422)
        ->assertJsonPath('error.details.code.0', "Ce code n'est pas le bon.");

    expect(DB::table('phone_verifications')->sole()->attempts)->toBe(1)
        ->and($player->refresh()->phone_verified_at)->toBeNull();

    pvConfirm($player, pvCode())->assertOk(); // le bon code passe encore
});

it('épuise le code au cinquième essai faux : même le bon code ne passe plus', function () {
    $player = pvPlayer();
    pvRequest($player);

    foreach (range(1, 5) as $try) {
        pvConfirm($player, pvWrong())->assertStatus(422);
    }

    pvConfirm($player, pvCode())
        ->assertStatus(422)
        ->assertJsonPath('error.details.code.0', "Ce code n'est plus valable. Demandez-en un nouveau.");
    expect($player->refresh()->phone_verified_at)->toBeNull();
});

it('refuse un code de plus de dix minutes', function () {
    $player = pvPlayer();
    pvRequest($player);
    $code = pvCode();

    $this->travel(11)->minutes();

    pvConfirm($player, $code)->assertStatus(422)->assertJsonPath('error.details.code.0', "Ce code n'est plus valable. Demandez-en un nouveau.");
});

it('refuse un code quand aucune demande n\'est en cours, ou mal formé', function (string $code) {
    pvConfirm(pvPlayer(), $code)->assertStatus(422);
})->with(['123456', '12345', 'abcdef']);

it('n\'accepte que le dernier code demandé', function () {
    $player = pvPlayer();
    pvRequest($player);
    $first = pvCode();
    pvRequest($player);
    $second = pvCode();

    expect(DB::table('phone_verifications')->count())->toBe(1);

    if ($first !== $second) {
        pvConfirm($player, $first)->assertStatus(422);
    }
    pvConfirm($player, $second)->assertOk();
});

it('ne laisse pas un joueur saisir le code d\'un autre', function () {
    $player = pvPlayer();
    pvRequest($player);

    pvConfirm(pvPlayer(), pvCode())->assertStatus(422);
    expect($player->refresh()->phone_verified_at)->toBeNull();
});

// --- A6 : un numéro, un compte ; retrouver son compte ---

it('refuse en base deux comptes vérifiés sur le même numéro', function () {
    pvPlayer(['phone' => PV_PHONE, 'phone_verified_at' => now()]);

    expect(fn () => pvPlayer(['phone' => PV_PHONE, 'phone_verified_at' => now()]))->toThrow(QueryException::class);
});

it('laisse le même numéro non vérifié sur plusieurs comptes', function () {
    pvPlayer(['phone' => PV_PHONE, 'phone_verified_at' => now()]);
    pvPlayer(['phone' => PV_PHONE]);

    expect(Player::where('phone', PV_PHONE)->count())->toBe(2);
});

it('reconnecte à son ancien compte le joueur qui vérifie un numéro déjà connu', function () {
    $owner = pvPlayer(['nickname' => 'Koffi_229', 'elo' => 1482, 'phone' => PV_PHONE, 'phone_verified_at' => now()->subMonth()]);
    $guest = pvPlayer(['nickname' => 'Invite_001']); // le compte créé sur le nouvel appareil
    $guest->createToken('game');

    pvRequest($guest);
    $response = pvConfirm($guest, pvCode())
        ->assertOk()
        ->assertJsonPath('data.player.id', $owner->id)
        ->assertJsonPath('data.player.nickname', 'Koffi_229')
        ->assertJsonPath('data.player.elo', 1482)
        ->assertJsonPath('data.recovered', true);

    // Le compte invité est abandonné : supprimé, ses jetons révoqués.
    expect(Player::find($guest->id))->toBeNull()
        ->and(DB::table('personal_access_tokens')->where('tokenable_id', $guest->id)->count())->toBe(0)
        ->and(Player::where('phone', PV_PHONE)->whereNotNull('phone_verified_at')->count())->toBe(1);

    // Le jeton rendu ouvre bien l'ancien compte.
    auth()->forgetGuards();
    $this->withToken($response->json('data.token'))->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.player.id', $owner->id);
});

it('ne rend pas un compte suspendu', function () {
    $owner = pvPlayer(['phone' => PV_PHONE, 'phone_verified_at' => now(), 'status' => 'suspended']);
    $guest = pvPlayer();

    pvRequest($guest);
    pvConfirm($guest, pvCode())->assertStatus(403);

    expect(Player::find($guest->id))->not->toBeNull()
        ->and($owner->tokens()->count())->toBe(0);
});

// --- A5 : plafonds quotidiens ---

it('plafonne les codes envoyés à un même numéro', function () {
    foreach (range(1, 3) as $i) {
        pvRequest(pvPlayer())->assertStatus(202);
    }

    pvRequest(pvPlayer())->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
    Queue::assertPushed(SendVerificationCode::class, 3);
});

it('plafonne les codes demandés par un même joueur', function () {
    app(Settings::class)->set('sms.per_player_per_day', 2);
    app(Settings::class)->set('sms.per_ip_per_day', 100);
    $player = pvPlayer();

    pvRequest($player, '0197000001')->assertStatus(202);
    pvRequest($player, '0197000002')->assertStatus(202);
    pvRequest($player, '0197000003')->assertStatus(429);
});

it('plafonne les codes demandés depuis une même adresse', function () {
    app(Settings::class)->set('sms.per_ip_per_day', 2);

    pvRequest(pvPlayer(), '0197000001')->assertStatus(202);
    pvRequest(pvPlayer(), '0197000002')->assertStatus(202);
    pvRequest(pvPlayer(), '0197000003')->assertStatus(429);
});

it('coupe tous les envois au plafond global, et alerte l\'équipe', function () {
    app(Settings::class)->set('sms.global_per_day', 2);
    app(Settings::class)->set('sms.per_ip_per_day', 100);
    Log::spy();

    pvRequest(pvPlayer(), '0197000001')->assertStatus(202);
    pvRequest(pvPlayer(), '0197000002')->assertStatus(202);
    pvRequest(pvPlayer(), '0197000003')->assertStatus(429);

    Log::shouldHaveReceived('alert')->once();
    Queue::assertPushed(SendVerificationCode::class, 2);
});

it('rouvre les envois le lendemain', function () {
    $player = pvPlayer();
    foreach (range(1, 3) as $i) {
        pvRequest($player)->assertStatus(202);
    }
    pvRequest($player)->assertStatus(429);

    $this->travel(25)->hours();

    pvRequest($player)->assertStatus(202);
});

it('ne compte pas une demande refusée pour numéro invalide', function () {
    $player = pvPlayer();
    foreach (range(1, 10) as $i) {
        pvRequest($player, 'bonjour')->assertStatus(422);
    }

    pvRequest($player)->assertStatus(202);
});

it('laisse 200 codes par jour à une même adresse, partagée par les abonnés d\'un opérateur (décision du 7 décembre)', function () {
    expect(app(Settings::class)->int('sms.per_ip_per_day'))->toBe(200);

    // Un réglage déjà changé par l'équipe n'est pas écrasé par la migration.
    DB::table('settings')->where('key', 'sms.per_ip_per_day')->update(['value' => json_encode(50)]);
    $migration = require database_path('migrations/2026_12_07_000001_raise_sms_per_ip_cap.php');
    $migration->up();
    expect(DB::table('settings')->where('key', 'sms.per_ip_per_day')->value('value'))->toBe('50');
});
