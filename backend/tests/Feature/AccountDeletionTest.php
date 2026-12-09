<?php

use App\Models\AuditLog;
use App\Models\Duel;
use App\Models\Player;
use App\Services\Players;
use Illuminate\Support\Facades\DB;

// Droit à l'effacement : le joueur supprime son compte par DELETE /api/v1/me.

beforeEach(fn () => $this->seed());

function deletablePlayer(): Player
{
    $player = Player::factory()->create(['device_hash' => str_repeat('a', 64)]);
    $player->forceFill(['phone' => '+22901970000000', 'phone_verified_at' => now(), 'notifications_opt_in_at' => now()])->save();
    $player->pushSubscriptions()->forceCreate(['endpoint' => 'https://push.example/1', 'p256dh' => 'cle', 'auth' => 'secret']);
    DB::table('phone_verifications')->insert([
        'player_id' => $player->id, 'phone' => '+22901970000000', 'code_hash' => 'x', 'expires_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $player;
}

it('efface ce qui désigne le joueur, le déconnecte et garde ses duels', function () {
    $player = deletablePlayer();
    $token = $player->createToken('jeu')->plainTextToken;
    $searching = Duel::factory()->create(['player_a_id' => $player->id, 'mode' => 'live', 'state' => 'searching']);
    $finished = Duel::factory()->create(['player_a_id' => $player->id, 'mode' => 'live', 'state' => 'finished']);

    $this->withToken($token)->deleteJson('/api/v1/me')->assertNoContent();

    $row = DB::table('players')->where('id', $player->id)->first();
    expect($row->nickname)->toBe(Players::DELETED_NICKNAME)
        ->and($row->phone)->toBeNull()
        ->and($row->phone_verified_at)->toBeNull()
        ->and($row->device_hash)->toBeNull()
        ->and($row->notifications_opt_in_at)->toBeNull()
        ->and($row->deleted_at)->not->toBeNull()
        ->and(DB::table('personal_access_tokens')->where('tokenable_id', $player->id)->count())->toBe(0)
        ->and(DB::table('push_subscriptions')->where('player_id', $player->id)->count())->toBe(0)
        ->and(DB::table('phone_verifications')->where('player_id', $player->id)->count())->toBe(0)
        ->and($searching->fresh()->state)->toBe('cancelled')
        ->and($finished->fresh()->state)->toBe('finished');

    // La trace prouve l'effacement sans rien garder de la personne.
    $log = AuditLog::where('action', 'player.account_deleted')->sole();
    expect($log->subject_id)->toBe($player->id)->and($log->before)->toBeNull()->and($log->after)->toBeNull();

    // Le jeton ne sert plus.
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

it('libère le numéro vérifié pour un nouveau compte', function () {
    $player = deletablePlayer();
    app(Players::class)->deleteAccount($player);

    $other = Player::factory()->create();
    $other->forceFill(['phone' => '+22901970000000', 'phone_verified_at' => now()])->save();

    expect($other->fresh()->phone_verified_at)->not->toBeNull();
});

it('ne laisse pas le pseudo au journal, qui ne s\'efface pas', function () {
    $player = deletablePlayer();
    $player->forceFill(['nickname' => 'Koffi_229'])->save();
    app(Players::class)->suspend($player);
    app(Players::class)->setStaff($player, true);
    expect(AuditLog::withActorName()->where('action', 'player.suspended')->sole()->summary())->toContain('Koffi_229');

    app(Players::class)->deleteAccount($player);

    $logs = AuditLog::withActorName()->where('subject_id', $player->id)->get();
    expect($logs)->toHaveCount(3)
        ->and($logs->every(fn (AuditLog $log) => ! str_contains(json_encode([$log->before, $log->after]), 'Koffi')))->toBeTrue()
        ->and($logs->map->summary()->implode(' '))->not->toContain('Koffi')->toContain(Players::DELETED_NICKNAME);
});

it('refuse sans jeton', function () {
    $this->deleteJson('/api/v1/me')->assertUnauthorized();
});
