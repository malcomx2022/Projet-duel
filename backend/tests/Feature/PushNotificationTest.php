<?php

use App\Enums\AdminRole;
use App\Filament\Resources\NotificationCampaigns\Pages\ManageNotificationCampaigns;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\NotificationCampaign;
use App\Models\Player;
use App\Models\PushSubscription;
use App\Push\PushSender;
use App\Push\WebPushSender;
use App\Services\Notifications;
use App\Services\Settings;
use App\Sms\SmsSender;
use Filament\Actions\Testing\TestAction;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Minishlink\WebPush\VAPID;

// Lot 8, groupe J : notification du navigateur (docs/plans/lot-8.md, constats 29 à 33).
// L'aide expectContract() est dans ContractTest. Aucune requête ne sort : le service de push est simulé.
// Le 3 janvier 2027 à 12 h UTC, il est 13 h à Cotonou.

beforeEach(function () {
    $this->seed();
    $this->travelTo('2027-01-03 12:00:00');
});

const PN_FCM = 'https://fcm.googleapis.com/fcm/send/dQw4w9WgXcQ:APA91bHun4MxP5egoKMwt2KZFBaFUH-1RYqx';

/** Pose une vraie paire de clés VAPID dans la configuration, comme le ferait l'environnement du serveur. */
function pnKeys(): string
{
    $keys = VAPID::createVapidKeys();
    config(['push.vapid' => ['subject' => 'mailto:equipe@example.test', 'public_key' => $keys['publicKey'], 'private_key' => $keys['privateKey']]]);

    return $keys['publicKey'];
}

/** Le corps envoyé par le navigateur : PushSubscription.toJSON(), avec de vraies clés d'appareil. */
function pnBody(string $endpoint = PN_FCM): array
{
    return ['endpoint' => $endpoint, 'keys' => [
        'p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
    ]];
}

/** Joueur actif, sans téléphone ni accord SMS, avec un appareil abonné par adresse donnée. */
function pnPlayer(array $endpoints = [PN_FCM], array $attributes = []): Player
{
    $player = Player::factory()->create($attributes)->refresh();
    foreach ($endpoints as $endpoint) {
        $body = pnBody($endpoint);
        app(Notifications::class)->subscribeDevice($player, $body['endpoint'], $body['keys']);
    }

    return $player;
}

/** Joueur joignable par SMS : téléphone vérifié, accord donné. */
function pnSmsReady(Player $player): Player
{
    $player->forceFill(['phone' => '+2290196'.random_int(100000, 999999), 'phone_verified_at' => now(), 'notifications_opt_in_at' => now()])->save();

    return $player;
}

function pnCampaign(array $attributes = []): NotificationCampaign
{
    $campaign = NotificationCampaign::create($attributes + [
        'title' => 'La saison Vodun commence', 'message' => 'Défie tes amis dès ce soir et fais gagner ta ville.',
        'locale' => 'fr', 'country' => 'BJ', 'target' => 'all', 'channel' => 'push', 'scheduled_at' => '2027-01-04 08:00:00',
    ]);
    $campaign->forceFill(['status' => 'scheduled'])->saveQuietly();

    return $campaign->refresh();
}

function pnSend(NotificationCampaign $campaign): NotificationCampaign
{
    return app(Notifications::class)->send($campaign)->refresh();
}

/**
 * Remplace le service de push par une liste que le test relit : [adresse, charge].
 * Une adresse de $expired répond « abonnement disparu » ; une adresse de $failing échoue (service en panne).
 */
function pnPush(array $expired = [], array $failing = []): ArrayObject
{
    $sent = new ArrayObject;
    app()->bind(PushSender::class, fn () => new class($sent, $expired, $failing) implements PushSender
    {
        public function __construct(private ArrayObject $sent, private array $expired, private array $failing) {}

        public function send(PushSubscription $subscription, string $payload): bool
        {
            if (in_array($subscription->endpoint, $this->failing, true)) {
                throw new RuntimeException('Notification refusée par le service de push (500).');
            }
            if (in_array($subscription->endpoint, $this->expired, true)) {
                return false;
            }
            $this->sent[] = [$subscription->endpoint, $payload];

            return true;
        }
    });

    return $sent;
}

/** Remplace l'envoi des SMS par une liste que le test relit. */
function pnSms(): ArrayObject
{
    $sent = new ArrayObject;
    app()->bind(SmsSender::class, fn () => new class($sent) implements SmsSender
    {
        public function __construct(private ArrayObject $sent) {}

        public function send(string $phone, string $message): void
        {
            $this->sent[] = [$phone, $message];
        }
    });

    return $sent;
}

// --- Abonnement ---

it('abonne un appareil : 204, une ligne au nom du joueur, rien au journal', function () {
    $player = Player::factory()->create();
    $audit = AuditLog::count();

    $response = $this->actingAs($player, 'sanctum')->postJson('/api/v1/push-subscriptions', $body = pnBody())->assertNoContent();

    expect($response->getContent())->toBe('')
        ->and(DB::table('push_subscriptions')->sole())
        ->player_id->toBe($player->id)->endpoint->toBe(PN_FCM)->p256dh->toBe($body['keys']['p256dh'])->auth->toBe($body['keys']['auth'])
        ->last_used_at->toBeNull()
        ->and(AuditLog::count())->toBe($audit); // l'abonnement d'un joueur n'est pas un geste de l'équipe
});

it('met la ligne à jour quand le même appareil se réabonne', function () {
    $player = Player::factory()->create();
    $this->actingAs($player, 'sanctum')->postJson('/api/v1/push-subscriptions', pnBody())->assertNoContent();

    $this->travel(1)->hours();
    $this->postJson('/api/v1/push-subscriptions', $again = pnBody())->assertNoContent();

    expect(PushSubscription::sole())->player_id->toBe($player->id)->p256dh->toBe($again['keys']['p256dh'])->auth->toBe($again['keys']['auth'])
        ->and(PushSubscription::sole()->updated_at->toIso8601ZuluString())->toBe('2027-01-03T13:00:00Z');
});

it('donne l\'appareil au nouveau joueur quand il change de compte', function () {
    $first = pnPlayer();
    $second = Player::factory()->create();

    $this->actingAs($second, 'sanctum')->postJson('/api/v1/push-subscriptions', pnBody())->assertNoContent();

    expect(PushSubscription::sole()->player_id)->toBe($second->id)
        ->and($first->pushSubscriptions()->count())->toBe(0);
});

it('accepte les services de push connus', function (string $endpoint) {
    $this->actingAs(Player::factory()->create(), 'sanctum')->postJson('/api/v1/push-subscriptions', pnBody($endpoint))->assertNoContent();

    expect(PushSubscription::sole()->endpoint)->toBe($endpoint);
})->with([
    'Chrome et Android' => [PN_FCM],
    'Firefox' => ['https://updates.push.services.mozilla.com/wpush/v2/gAAAAABl_x-Yz'],
    'Edge' => ['https://wns2-par02p.notify.windows.com/w/?token=BQYAAAD%2bK5x'],
    'Safari' => ['https://web.push.apple.com/QGuQyavXutnMH9bH'],
]);

it('refuse toute adresse qui n\'est pas celle d\'un service de push connu, en https', function (string $endpoint) {
    $response = $this->actingAs(Player::factory()->create(), 'sanctum')->postJson('/api/v1/push-subscriptions', pnBody($endpoint))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['endpoint']]]);

    expectContract($response, 'post', '/push-subscriptions');
    expect(PushSubscription::count())->toBe(0);
})->with([
    'http' => ['http://fcm.googleapis.com/fcm/send/abc'],
    'autre hôte' => ['https://evil.example/fcm/send/abc'],
    'service interne' => ['https://169.254.169.254/latest/meta-data/'],
    'localhost' => ['https://localhost/abc'],
    'hôte connu en préfixe' => ['https://fcm.googleapis.com.evil.example/abc'],
    'hôte connu en suffixe d\'un autre' => ['https://evilfcm.googleapis.com/abc'],
    'hôte connu en identifiant' => ['https://fcm.googleapis.com@evil.example/abc'],
    'hôte connu après une barre inverse' => ['https://evil.example\\@fcm.googleapis.com/abc'],
    'hôte connu dans le chemin' => ['https://evil.example/web.push.apple.com/abc'],
    'port' => ['https://fcm.googleapis.com:8443/abc'],
    'fragment' => ['https://fcm.googleapis.com/fcm/send/abc#fragment'],
    'hôte qui commence par un point' => ['https://.push.apple.com/abc'],
    'deux points de suite dans l\'hôte' => ['https://web..push.apple.com/abc'],
    'domaine Apple nu' => ['https://push.apple.com.evil.example/abc'],
    'sans chemin' => ['https://fcm.googleapis.com'],
    'trop longue' => ['https://fcm.googleapis.com/'.str_repeat('a', 1000)],
    'pas une adresse' => ['bonjour'],
]);

it('range l\'hôte en minuscules : la même adresse écrite autrement reste le même appareil, à l\'abonnement comme au retrait', function () {
    $player = Player::factory()->create();
    $shouted = str_replace('fcm.googleapis.com', 'FCM.GoogleAPIs.com', PN_FCM);

    $this->actingAs($player, 'sanctum')->postJson('/api/v1/push-subscriptions', pnBody($shouted))->assertNoContent();
    $this->postJson('/api/v1/push-subscriptions', pnBody())->assertNoContent();
    expect(PushSubscription::sole()->endpoint)->toBe(PN_FCM); // le chemin garde sa casse

    $this->deleteJson('/api/v1/push-subscriptions', ['endpoint' => $shouted])->assertNoContent();
    expect(PushSubscription::count())->toBe(0);
});

it('refuse des clés absentes ou mal formées', function (array $keys) {
    $this->actingAs(Player::factory()->create(), 'sanctum')
        ->postJson('/api/v1/push-subscriptions', ['endpoint' => PN_FCM, 'keys' => $keys + pnBody()['keys']])
        ->assertStatus(422);

    expect(PushSubscription::count())->toBe(0);
})->with([
    'p256dh trop longue' => [['p256dh' => str_repeat('A', 88)]],
    'p256dh avec remplissage' => [['p256dh' => str_repeat('A', 86).'=']],
    'auth trop courte' => [['auth' => 'abc']],
    'auth vide' => [['auth' => '']],
]);

it('ne garde que dix appareils par joueur, les plus récents', function () {
    $player = Player::factory()->create();
    foreach (range(1, 12) as $n) {
        $this->travel(1)->minutes();
        $this->actingAs($player, 'sanctum')->postJson('/api/v1/push-subscriptions', pnBody("https://fcm.googleapis.com/fcm/send/appareil-{$n}"))->assertNoContent();
    }

    expect($player->pushSubscriptions()->orderBy('id')->pluck('endpoint')->all())
        ->toBe(array_map(fn (int $n) => "https://fcm.googleapis.com/fcm/send/appareil-{$n}", range(3, 12)));
});

// --- Désabonnement ---

it('désabonne l\'appareil du joueur connecté, jamais celui d\'un autre, et répond 204 même si rien n\'existe', function () {
    $owner = pnPlayer();
    $other = pnPlayer(['https://fcm.googleapis.com/fcm/send/autre']);

    $this->actingAs($other, 'sanctum')->deleteJson('/api/v1/push-subscriptions', ['endpoint' => PN_FCM])->assertNoContent();
    expect(PushSubscription::count())->toBe(2);

    $response = $this->actingAs($owner, 'sanctum')->deleteJson('/api/v1/push-subscriptions', ['endpoint' => PN_FCM])->assertNoContent();
    expect($response->getContent())->toBe('')
        ->and(PushSubscription::sole()->player_id)->toBe($other->id);

    $this->deleteJson('/api/v1/push-subscriptions', ['endpoint' => PN_FCM])->assertNoContent();
    $this->deleteJson('/api/v1/push-subscriptions', ['endpoint' => 'jamais vue'])->assertNoContent();
    expectContract($this->deleteJson('/api/v1/push-subscriptions', [])->assertStatus(422), 'delete', '/push-subscriptions');
});

it('répond 401 sans jeton, au format du contrat', function (string $method) {
    $response = $this->json($method, '/api/v1/push-subscriptions', pnBody())->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');

    expectContract($response, $method, '/push-subscriptions');
    expect(PushSubscription::count())->toBe(0);
})->with(['post', 'delete']);

it('refuse un joueur suspendu', function () {
    $player = Player::factory()->create();
    $player->forceFill(['status' => 'suspended'])->save();

    $this->actingAs($player, 'sanctum')->postJson('/api/v1/push-subscriptions', pnBody())->assertStatus(403);
});

it('supprime les abonnements avec le joueur', function () {
    $player = pnPlayer();

    $player->forceDelete();

    expect(PushSubscription::count())->toBe(0);
});

// --- Clés VAPID ---

it('rend push_key nul sans clés, puis la clé publique une fois les clés posées', function () {
    $player = Player::factory()->create()->refresh();

    expectContract($response = $this->actingAs($player, 'sanctum')->getJson('/api/v1/me')->assertOk(), 'get', '/me');
    expect($response->json('data.notifications'))->toBe(['opt_in' => false, 'push_key' => null]);

    $public = pnKeys();
    expectContract($response = $this->getJson('/api/v1/me')->assertOk(), 'get', '/me');
    expect($response->json('data.notifications.push_key'))->toBe($public)->toMatch('/^[A-Za-z0-9_-]{87}$/')
        ->and($response->getContent())->not->toContain(config('push.vapid.private_key'));

    // Une paire incomplète ne vaut pas configuration.
    config(['push.vapid.private_key' => '']);
    expect($this->getJson('/api/v1/me')->json('data.notifications.push_key'))->toBeNull();
});

it('refuse d\'envoyer une campagne push sans clés VAPID, et le dit', function () {
    $this->actingAs(AdminUser::factory()->role(AdminRole::Sales)->withTwoFactor()->create(), 'admin');
    $push = pnPush();
    pnPlayer();
    $campaign = pnCampaign();

    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction(TestAction::make('send')->table($campaign))
        ->assertNotified("La notification push n'est pas configurée sur ce serveur (clés VAPID absentes). Rien n'est envoyé.");

    expect($campaign->refresh()->status)->toBe('scheduled')
        ->and($push)->toHaveCount(0)
        ->and(AuditLog::where('action', 'notification_campaign.sent')->count())->toBe(0);
});

// --- Module ---

it('laisse choisir « Notification push » dans le module, et l\'envoie', function () {
    $this->actingAs(AdminUser::factory()->role(AdminRole::Sales)->withTwoFactor()->create(), 'admin');
    pnKeys();
    $push = pnPush();
    pnPlayer();

    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction('create', [
            'title' => 'Ouidah est passée devant', 'message' => 'Reprends la tête ce soir.', 'target' => 'all',
            'channel' => 'push', 'locale' => 'fr', 'scheduled_at' => '2027-01-04 09:00',
        ])
        ->assertHasNoActionErrors();

    $campaign = NotificationCampaign::sole();
    expect($campaign->channel)->toBe('push');
    $this->get('/admin/notifications')->assertSee('Notification push');

    $campaign->forceFill(['status' => 'scheduled'])->saveQuietly();
    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction(TestAction::make('send')->table($campaign))
        ->assertNotified('Campagne envoyée');

    expect($push)->toHaveCount(1)
        ->and(json_decode($push[0][1], true))->toBe(['title' => 'Ouidah est passée devant', 'body' => 'Reprends la tête ce soir.', 'url' => '/']);
});

// --- Envoi ---

it('envoie à tous les appareils du joueur, pour une seule place du jour, sans téléphone ni accord SMS', function () {
    pnKeys();
    $push = pnPush();
    $player = pnPlayer([PN_FCM, $firefox = 'https://updates.push.services.mozilla.com/wpush/v2/gAAAA']);
    $draft = pnCampaign();
    $before = AuditLog::count();

    $campaign = pnSend($draft);

    expect($player)->phone->toBeNull()->notifications_opt_in_at->toBeNull()
        ->and($campaign)->status->toBe('sent')->recipients_count->toBe(1)->sent_count->toBe(1)->skipped_count->toBe(0)
        ->and(collect($push)->pluck(0)->sort()->values()->all())->toBe([PN_FCM, $firefox])
        ->and($push[0][1])->toBe('{"title":"La saison Vodun commence","body":"Défie tes amis dès ce soir et fais gagner ta ville.","url":"/"}')
        ->and(DB::table('notification_deliveries')->sole())->player_id->toBe($player->id)->channel->toBe('push')->slot->toBe(1)->status->toBe('sent')
        ->and($player->pushSubscriptions()->pluck('last_used_at')->map->toIso8601ZuluString()->all())->toBe(['2027-01-03T12:00:00Z', '2027-01-03T12:00:00Z']);

    // Le journal porte le geste de campagne, jamais l'adresse ni les clés d'un appareil.
    $journal = AuditLog::all()->toJson();
    $subscription = $player->pushSubscriptions()->first();
    expect(AuditLog::count())->toBe($before + 1)
        ->and(AuditLog::where('action', 'notification_campaign.sent')->sole()->after)->toMatchArray(['channel' => 'push', 'recipients' => 1, 'over_budget' => 0])
        ->and($journal)->not->toContain('fcm.googleapis.com', 'mozilla.com', $subscription->p256dh, $subscription->auth);
});

it('ne joint jamais un joueur sans abonnement, ni un joueur abonné suspendu, supprimé, de l\'équipe ou d\'une autre langue', function () {
    pnKeys();
    $push = pnPush();
    $reachable = pnPlayer();
    pnSmsReady(pnPlayer([])); // téléphone vérifié et accord SMS, mais aucun appareil
    pnPlayer(['https://fcm.googleapis.com/fcm/send/suspendu'])->forceFill(['status' => 'suspended'])->save();
    pnPlayer(['https://fcm.googleapis.com/fcm/send/supprime'])->delete();
    pnPlayer(['https://fcm.googleapis.com/fcm/send/equipe'])->forceFill(['is_staff' => true])->save();
    pnPlayer(['https://fcm.googleapis.com/fcm/send/anglais'], ['locale' => 'en']);

    $campaign = pnSend(pnCampaign());

    expect($campaign)->recipients_count->toBe(1)->sent_count->toBe(1)
        ->and(collect($push)->pluck(0)->all())->toBe([PN_FCM])
        ->and(DB::table('notification_deliveries')->pluck('player_id')->all())->toBe([$reachable->id]);
});

it('refuse « Envoyer maintenant » quand personne n\'a d\'appareil abonné', function () {
    pnKeys();
    pnSmsReady(pnPlayer([]));

    expect(fn () => pnSend($campaign = pnCampaign()))
        ->toThrow(DomainException::class, "aucun joueur de cette cible et de cette langue n'a activé les notifications sur un appareil");
    expect(NotificationCampaign::sole()->status)->toBe('scheduled');
});

it('ne joint pas un joueur qui s\'est désabonné entre la mise en file et l\'envoi', function () {
    pnKeys();
    $push = pnPush();
    $player = pnPlayer();
    $campaign = pnCampaign();
    $campaign->forceFill(['status' => 'sent'])->saveQuietly();

    app(Notifications::class)->unsubscribeDevice($player, PN_FCM);
    app(Notifications::class)->deliver($campaign->id, $player->id, app(SmsSender::class));

    expect($push)->toHaveCount(0)
        ->and($campaign->refresh()->skipped_count)->toBe(1)
        ->and(DB::table('notification_deliveries')->count())->toBe(0);
});

// --- Abonnement expiré ---

it('retire l\'abonnement que le service de push ne connaît plus, et joint les autres appareils', function () {
    pnKeys();
    $push = pnPush(expired: [$dead = 'https://fcm.googleapis.com/fcm/send/mort']);
    $player = pnPlayer([$dead, PN_FCM]);

    $campaign = pnSend(pnCampaign());

    expect($campaign)->sent_count->toBe(1)->skipped_count->toBe(0)
        ->and(collect($push)->pluck(0)->all())->toBe([PN_FCM])
        ->and($player->pushSubscriptions()->pluck('endpoint')->all())->toBe([PN_FCM]);
});

it('compte sauté le joueur dont tous les abonnements sont morts, et lui rend sa place du jour', function () {
    pnKeys();
    $sms = pnSms();
    $push = pnPush(expired: [PN_FCM, $second = 'https://web.push.apple.com/mort']);
    $player = pnSmsReady(pnPlayer([PN_FCM, $second]));

    $campaign = pnSend(pnCampaign());

    expect($campaign)->recipients_count->toBe(1)->sent_count->toBe(0)->skipped_count->toBe(1)
        ->and($push)->toHaveCount(0)
        ->and(PushSubscription::count())->toBe(0)
        ->and(DB::table('notification_deliveries')->count())->toBe(0);

    // Il n'a rien reçu : un SMS du même jour le joint encore.
    expect(pnSend(pnCampaign(['channel' => 'sms', 'title' => 'Par SMS']))->sent_count)->toBe(1)
        ->and($sms)->toHaveCount(1)->and($sms[0][0])->toBe($player->phone);
});

it('rejoue la tâche quand le service de push échoue pour tous les appareils, et garde l\'abonnement', function () {
    pnKeys();
    pnPush(failing: [PN_FCM]);
    $player = pnPlayer();
    $campaign = pnCampaign();
    $campaign->forceFill(['status' => 'sent'])->saveQuietly();
    $deliver = fn () => app(Notifications::class)->deliver($campaign->id, $player->id, app(SmsSender::class));

    expect($deliver)->toThrow(RuntimeException::class, 'service de push (500)')
        ->and(PushSubscription::count())->toBe(1)
        ->and(DB::table('notification_deliveries')->sole()->status)->toBe('pending')
        ->and($campaign->refresh())->sent_count->toBe(0)->skipped_count->toBe(0);

    // Le service revient : la tâche rejouée retrouve sa place et envoie.
    $push = pnPush();
    $deliver();
    expect($push)->toHaveCount(1)
        ->and(DB::table('notification_deliveries')->sole()->status)->toBe('sent')
        ->and($campaign->refresh()->sent_count)->toBe(1);
});

it('ne rejoue pas la tâche quand un appareil a reçu et qu\'un autre échoue', function () {
    pnKeys();
    $push = pnPush(failing: [$down = 'https://web.push.apple.com/en-panne']);
    $player = pnPlayer([$down, PN_FCM]);

    $campaign = pnSend(pnCampaign());

    expect($campaign)->sent_count->toBe(1)
        ->and(collect($push)->pluck(0)->all())->toBe([PN_FCM])
        ->and($player->pushSubscriptions()->count())->toBe(2);
});

// --- Plafond commun et budget de SMS (constats 31 et 33) ---

it('compte la place du jour tous canaux réunis : un SMS reçu bloque le push', function () {
    pnKeys();
    $sms = pnSms();
    $push = pnPush();
    $player = pnSmsReady(pnPlayer());

    $first = pnSend(pnCampaign(['channel' => 'sms']));
    $second = pnSend(pnCampaign(['title' => 'Le push du même jour']));

    expect($first->sent_count)->toBe(1)
        ->and($second)->recipients_count->toBe(1)->sent_count->toBe(0)->skipped_count->toBe(1)
        ->and($sms)->toHaveCount(1)->and($push)->toHaveCount(0)
        ->and(DB::table('notification_deliveries')->where('player_id', $player->id)->pluck('channel')->all())->toBe(['sms']);

    // Le lendemain, à Cotonou, la place est de nouveau libre.
    $this->travel(1)->days();
    expect(pnSend(pnCampaign(['title' => 'Le lendemain']))->sent_count)->toBe(1);
});

it('compte la place du jour tous canaux réunis : un push reçu bloque le SMS', function () {
    pnKeys();
    $sms = pnSms();
    $push = pnPush();
    $player = pnSmsReady(pnPlayer());

    $first = pnSend(pnCampaign());
    $second = pnSend(pnCampaign(['channel' => 'sms', 'title' => 'Le SMS du même jour']));

    expect($first->sent_count)->toBe(1)
        ->and($second)->recipients_count->toBe(1)->sent_count->toBe(0)->skipped_count->toBe(1)
        ->and($push)->toHaveCount(1)->and($sms)->toHaveCount(0)
        ->and(DB::table('notification_deliveries')->where('player_id', $player->id)->pluck('channel')->all())->toBe(['push']);
});

it('laisse deux places à un joueur quand le plafond vaut 2, une par canal', function () {
    pnKeys();
    $sms = pnSms();
    $push = pnPush();
    $player = pnSmsReady(pnPlayer());
    app(Settings::class)->set('notifications.per_day', 2);

    pnSend(pnCampaign());
    pnSend(pnCampaign(['channel' => 'sms', 'title' => 'Deuxième']));
    $third = pnSend(pnCampaign(['title' => 'Troisième']));

    expect($push)->toHaveCount(1)->and($sms)->toHaveCount(1)
        ->and($third->skipped_count)->toBe(1)
        ->and(DB::table('notification_deliveries')->where('player_id', $player->id)->orderBy('slot')->pluck('channel', 'slot')->all())->toBe([1 => 'push', 2 => 'sms']);
});

it('n\'arrête pas une campagne push au budget de SMS, et ne le consomme pas', function () {
    pnKeys();
    $sms = pnSms();
    $push = pnPush();
    app(Settings::class)->set('notifications.sms_per_day', 1);
    pnPlayer(['https://fcm.googleapis.com/fcm/send/un']);
    pnPlayer(['https://fcm.googleapis.com/fcm/send/deux']);
    pnPlayer(['https://fcm.googleapis.com/fcm/send/trois']);
    $bySms = pnSmsReady(pnPlayer([]));

    // Trois notifications avec un budget de un SMS : aucune n'est retenue, aucune n'est comptée hors budget.
    $campaign = pnSend(pnCampaign());
    expect($campaign)->recipients_count->toBe(3)->sent_count->toBe(3)->skipped_count->toBe(0)
        ->and($push)->toHaveCount(3)
        ->and(AuditLog::where('action', 'notification_campaign.sent')->sole()->after['over_budget'])->toBe(0);

    // Le budget est intact : le SMS du jour part encore.
    expect(pnSend(pnCampaign(['channel' => 'sms', 'title' => 'Par SMS']))->sent_count)->toBe(1)
        ->and($sms[0][0])->toBe($bySms->phone);

    // Budget épuisé, puis à zéro : le push part toujours, même mis en file.
    pnPlayer(['https://fcm.googleapis.com/fcm/send/quatre']);
    app(Settings::class)->set('notifications.sms_per_day', 0);
    $this->travel(1)->days();
    expect(pnSend(pnCampaign(['title' => 'Budget à zéro'])))->sent_count->toBe(4)->skipped_count->toBe(0);
});

// --- Le pilote réel, sans réseau ---

it('chiffre et signe la notification avec la bibliothèque, et lit la réponse du service de push', function () {
    pnKeys();
    $player = pnPlayer();
    $subscription = $player->pushSubscriptions()->sole();
    $requests = [];
    $stack = HandlerStack::create(new MockHandler([new Response(201), new Response(410), new Response(404), new Response(500)]));
    $stack->push(Middleware::history($requests));
    $sender = new WebPushSender(new Client(['handler' => $stack]));
    $payload = '{"title":"Titre","body":"Message","url":"/"}';

    expect($sender->send($subscription, $payload))->toBeTrue()   // 201 : accepté
        ->and($sender->send($subscription, $payload))->toBeFalse() // 410 : abonnement disparu
        ->and($sender->send($subscription, $payload))->toBeFalse() // 404 : idem
        ->and(fn () => $sender->send($subscription, $payload))->toThrow(RuntimeException::class, 'Notification refusée par le service de push (500).');

    $request = $requests[0]['request'];
    expect((string) $request->getUri())->toBe(PN_FCM)
        ->and($request->getMethod())->toBe('POST')
        ->and($request->getHeaderLine('Content-Encoding'))->toBe('aes128gcm')
        ->and($request->getHeaderLine('TTL'))->toBe('86400')
        ->and($request->getHeaderLine('Authorization'))->toStartWith('vapid t=')->toContain('k='.config('push.vapid.public_key'))
        // Chiffrée pour l'appareil : ni le titre ni le message ne se lisent dans la requête.
        ->and((string) $request->getBody())->not->toBe('')->not->toContain('Titre', 'Message');
});

it('ne met ni l\'adresse ni les clés de l\'appareil dans le message d\'un échec', function () {
    pnKeys();
    $subscription = pnPlayer()->pushSubscriptions()->sole();
    $sender = new WebPushSender(new Client(['handler' => HandlerStack::create(new MockHandler([new Response(500, [], 'panne de '.PN_FCM)]))]));

    try {
        $sender->send($subscription, '{}');
        $this->fail('Un 500 du service de push doit lever une exception.');
    } catch (RuntimeException $failure) {
        expect($failure->getMessage())->not->toContain('fcm.googleapis.com', $subscription->p256dh, $subscription->auth);
    }
});

it('lie le pilote Web Push par défaut', function () {
    expect(app(PushSender::class))->toBeInstanceOf(WebPushSender::class);
});
