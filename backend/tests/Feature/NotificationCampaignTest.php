<?php

use App\Enums\AdminRole;
use App\Filament\Resources\NotificationCampaigns\Pages\ManageNotificationCampaigns;
use App\Jobs\SendCampaignNotification;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Duel;
use App\Models\DuelAnswer;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\Player;
use App\Models\TrailPurchase;
use App\Services\Notifications;
use App\Services\Settings;
use App\Sms\SmsSender;
use Filament\Actions\Testing\TestAction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Lot 8, groupe I : campagnes de notifications (docs/plans/lot-8.md, constats 6 et 29 à 33).
// Les aides gamer() et expectContract() sont dans DuelMatchTest et ContractTest.
// Le 3 janvier 2027 à 12 h UTC, il est 13 h à Cotonou.

beforeEach(function () {
    $this->seed();
    $this->travelTo('2027-01-03 12:00:00');
});

function ncMember(AdminRole $role = AdminRole::Sales): AdminUser
{
    return AdminUser::factory()->role($role)->withTwoFactor()->create();
}

/** Joueur joignable : actif, téléphone vérifié, accord donné. */
function ncPlayer(array $attributes = [], bool $optIn = true): Player
{
    static $n = 0;
    $player = gamer($attributes);
    $player->forceFill([
        'phone' => '+22901970'.str_pad((string) ++$n, 5, '0', STR_PAD_LEFT), 'phone_verified_at' => now(),
        'notifications_opt_in_at' => $optIn ? now() : null,
    ])->save();

    return $player->refresh();
}

/** Campagne par SMS à tous les joueurs, en brouillon sauf mention contraire. */
function ncCampaign(array $attributes = []): NotificationCampaign
{
    $campaign = NotificationCampaign::create([
        'title' => 'La saison Vodun commence', 'message' => 'Défie tes amis dès ce soir et fais gagner ta ville.',
        'locale' => 'fr', 'country' => 'BJ', 'target' => 'all', 'channel' => 'sms', 'scheduled_at' => '2027-01-04 08:00:00',
        ...Arr::except($attributes, 'status'),
    ]);
    $campaign->forceFill(['status' => $attributes['status'] ?? 'draft'])->saveQuietly();

    return $campaign->refresh();
}

/** Remplace l'envoi des SMS par une liste que le test relit : [numéro, texte]. */
function ncSms(): ArrayObject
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

function ncSend(NotificationCampaign $campaign, bool $manual = true): NotificationCampaign
{
    return app(Notifications::class)->send($campaign, $manual)->refresh();
}

function ncSetting(string $key, int $value): void
{
    app(Settings::class)->set($key, $value);
}

/** Le jeton du lien de désabonnement, lu à la fin d'un SMS. */
function ncToken(string $sms): string
{
    return Str::after($sms, '#/stop?t=');
}

// --- Droits ---

it('ouvre le module au commercial et à l\'administrateur seulement', function (AdminRole $role, int $status) {
    $this->actingAs(ncMember($role), 'admin')->get('/admin/notifications')->assertStatus($status);
})->with([
    [AdminRole::Admin, 200],
    [AdminRole::Sales, 200],
    [AdminRole::Validator, 403],
    [AdminRole::Support, 403],
]);

it('réserve chaque geste aux mêmes rôles, selon le statut de la campagne', function (AdminRole $role, bool $allowed) {
    $member = ncMember($role);
    $draft = ncCampaign();
    $scheduled = ncCampaign(['status' => 'scheduled']);
    $sent = ncCampaign(['status' => 'sent']);

    expect($member->can('create', NotificationCampaign::class))->toBe($allowed)
        ->and($member->can('update', $draft))->toBe($allowed)
        ->and($member->can('schedule', $draft))->toBe($allowed)
        ->and($member->can('send', $scheduled))->toBe($allowed)
        ->and($member->can('delete', $scheduled))->toBe($allowed)
        // Comme la démo : « Programmer » d'un brouillon, « Envoyer maintenant » d'une campagne programmée.
        ->and($member->can('send', $draft))->toBeFalse()
        ->and($member->can('schedule', $scheduled))->toBeFalse()
        // Une campagne envoyée ne bouge plus, pour personne.
        ->and($member->can('update', $sent))->toBeFalse()
        ->and($member->can('send', $sent))->toBeFalse()
        ->and($member->can('delete', $sent))->toBeFalse();
})->with([
    [AdminRole::Admin, true],
    [AdminRole::Sales, true],
    [AdminRole::Validator, false],
    [AdminRole::Support, false],
]);

// --- Module ---

it('affiche les colonnes, les statuts et les gestes de la démo', function () {
    ncCampaign();
    ncCampaign(['title' => 'Ouidah est passée devant Cotonou', 'target' => 'city', 'target_city' => 'Cotonou', 'status' => 'scheduled']);
    ncCampaign(['title' => 'Bonne année', 'status' => 'sent']);

    $this->actingAs(ncMember(), 'admin')
        ->get('/admin/notifications')
        ->assertSeeInOrder(['Notifications', 'Nouvelle campagne', 'Campagne', 'Cible', 'Canal', 'Date', 'Envoyés', 'Statut'])
        ->assertSee(['La saison Vodun commence', 'Tous les joueurs', 'Ville : Cotonou', 'SMS', '04/01/2027 09:00', 'Brouillon', 'Programmée', 'Envoyée', 'Programmer', 'Envoyer maintenant']);

    Livewire::test(ManageNotificationCampaigns::class)
        ->assertActionHidden(TestAction::make('edit')->table(NotificationCampaign::where('status', 'sent')->sole()))
        ->assertActionHidden(TestAction::make('delete')->table(NotificationCampaign::where('status', 'sent')->sole()));
});

it('crée une campagne en brouillon, au journal, dans l\'édition du jeu', function () {
    $this->actingAs($member = ncMember(), 'admin');

    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction('create', [
            'title' => 'La saison Vodun commence', 'message' => 'Défie tes amis dès ce soir.', 'target' => 'city', 'target_city' => 'Ouidah',
            'channel' => 'sms', 'locale' => 'fr', 'scheduled_at' => '2027-01-04 09:00',
        ])
        ->assertHasNoActionErrors();

    $campaign = NotificationCampaign::sole()->refresh();
    expect($campaign)->status->toBe('draft')->country->toBe('BJ')->target->toBe('city')->target_city->toBe('Ouidah')
        ->channel->toBe('sms')->created_by->toBe($member->id)->sent_count->toBe(0)
        ->and($campaign->scheduled_at->toIso8601ZuluString())->toBe('2027-01-04T08:00:00Z') // saisie à l'heure de Cotonou
        ->and(AuditLog::where('action', 'notification_campaign.created')->count())->toBe(1);
});

it('refuse une campagne mal formée, et les canaux qui ne s\'envoient pas encore', function (array $overrides, string $field) {
    $this->actingAs(ncMember(), 'admin');

    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction('create', $overrides + [
            'title' => 'Titre', 'message' => 'Message', 'target' => 'all', 'channel' => 'sms', 'locale' => 'fr', 'scheduled_at' => '2027-01-04 09:00',
        ])
        ->assertHasActionErrors([$field]);

    expect(NotificationCampaign::count())->toBe(0);
})->with([
    'sans titre' => [['title' => ''], 'title'],
    'sans message' => [['message' => ''], 'message'],
    'message trop long pour un SMS' => [['message' => str_repeat('a', 81)], 'message'],
    'sans cible' => [['target' => null], 'target'],
    'ville sans ville' => [['target' => 'city'], 'target_city'],
    'WhatsApp (hors du lot)' => [['channel' => 'whatsapp'], 'channel'],
    'sans date' => [['scheduled_at' => null], 'scheduled_at'],
]);

it('programme un brouillon, au journal, sans rien envoyer', function () {
    $this->actingAs(ncMember(), 'admin');
    $sms = ncSms();
    ncPlayer();
    $campaign = ncCampaign();

    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction(TestAction::make('schedule')->table($campaign))
        ->assertNotified('Campagne programmée');

    expect($campaign->refresh()->status)->toBe('scheduled')
        ->and($sms)->toHaveCount(0)
        ->and(AuditLog::where('action', 'notification_campaign.scheduled')->sole())
        ->subject_id->toEqual($campaign->id)->actor_type->toBe('admin_user')
        ->and(AuditLog::where('action', 'notification_campaign.updated')->count())->toBe(0); // une seule ligne par geste
});

it('envoie maintenant une campagne programmée : un SMS par destinataire, au journal sans numéro ni jeton', function () {
    $this->actingAs(ncMember(), 'admin');
    $sms = ncSms();
    $players = [ncPlayer(), ncPlayer()];
    $campaign = ncCampaign(['status' => 'scheduled']);

    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction(TestAction::make('send')->table($campaign))
        ->assertNotified('Campagne envoyée');

    expect($campaign->refresh())->status->toBe('sent')->recipients_count->toBe(2)->sent_count->toBe(2)->skipped_count->toBe(0)
        ->and($campaign->sent_at->toIso8601ZuluString())->toBe('2027-01-03T12:00:00Z')
        ->and(collect($sms)->pluck(0)->sort()->values()->all())->toBe(collect($players)->pluck('phone')->sort()->values()->all())
        ->and($sms[0][1])->toStartWith('Défie tes amis dès ce soir et fais gagner ta ville. STOP : http://localhost:5173/#/stop?t=')
        ->and(DB::table('notification_deliveries')->where('status', 'sent')->where('channel', 'sms')->where('sent_on', '2027-01-03')->where('slot', 1)->count())->toBe(2);

    $log = AuditLog::where('action', 'notification_campaign.sent')->sole();
    $journal = AuditLog::all()->toJson();
    expect($log->after)->toMatchArray(['title' => 'La saison Vodun commence', 'target' => 'all', 'channel' => 'sms', 'recipients' => 2, 'over_budget' => 0])
        ->and($journal)->not->toContain($players[0]->phone, $players[1]->phone, ncToken($sms[0][1]), ncToken($sms[1][1]));
});

it('garde chaque SMS de campagne, lien compris, sous 160 caractères avec le message le plus long et une adresse de vingt caractères', function () {
    config(['duel.frontend_url' => 'https://duelbenin.bj']);
    $sms = ncSms();
    ncPlayer();

    ncSend(ncCampaign(['message' => str_repeat('a', 80)]));

    expect(mb_strlen($sms[0][1]))->toBeLessThanOrEqual(160);
});

// --- Cibles (constat 32) ---

it('calcule chaque cible en base', function (array $campaign, array $expected) {
    $recent = ncPlayer(['nickname' => 'recent', 'city' => 'Cotonou']);
    ncPlayer(['nickname' => 'ancien', 'city' => 'Ouidah']);
    ncPlayer(['nickname' => 'paris', 'city' => 'Paris', 'country' => 'FR']);
    $buyer = ncPlayer(['nickname' => 'acheteur', 'city' => 'Ouidah']);
    $pending = ncPlayer(['nickname' => 'panier', 'city' => 'Lagos', 'country' => 'NG']);

    // « recent » a reçu une question il y a deux jours, « ancien » il y a huit jours.
    $played = fn (Player $player, int $daysAgo) => DuelAnswer::create([
        'duel_id' => Duel::factory()->create(['player_a_id' => $player->id])->id, 'player_id' => $player->id,
        'position' => 1, 'elapsed_ms' => 1000, 'served_at' => now()->subDays($daysAgo),
    ]);
    $played($recent, 2);
    $played(Player::where('nickname', 'ancien')->sole(), 8);

    TrailPurchase::factory()->create(['buyer_id' => $buyer->id])->forceFill(['status' => 'active'])->save();
    TrailPurchase::factory()->create(['buyer_id' => $pending->id]); // « pending » : un paiement jamais abouti ne fait pas un acheteur

    $reached = app(Notifications::class)->audience(ncCampaign($campaign))->pluck('nickname')->sort()->values()->all();

    expect($reached)->toBe($expected);
})->with([
    'tous' => [['target' => 'all'], ['acheteur', 'ancien', 'panier', 'paris', 'recent']],
    'inactifs depuis 7 jours' => [['target' => 'inactive_7d'], ['acheteur', 'ancien', 'panier', 'paris']],
    'une ville' => [['target' => 'city', 'target_city' => 'Ouidah'], ['acheteur', 'ancien']],
    'diaspora' => [['target' => 'diaspora'], ['panier', 'paris']],
    'acheteurs de parcours' => [['target' => 'trail_buyers'], ['acheteur']],
    'cible inconnue' => [['target' => 'autre'], []],
]);

it('ne joint jamais un joueur sans accord, sans téléphone vérifié, suspendu, supprimé, de l\'équipe ou d\'une autre langue', function () {
    $sms = ncSms();
    $reachable = ncPlayer();
    ncPlayer(optIn: false);
    ncPlayer()->forceFill(['phone_verified_at' => null])->save();
    ncPlayer()->forceFill(['status' => 'suspended'])->save();
    ncPlayer()->delete();
    ncPlayer()->forceFill(['is_staff' => true])->save();
    ncPlayer(['locale' => 'en']);
    gamer(); // invité : ni numéro, ni accord

    $campaign = ncSend(ncCampaign());

    expect($campaign)->recipients_count->toBe(1)->sent_count->toBe(1)
        ->and(collect($sms)->pluck(0)->all())->toBe([$reachable->phone]);
});

it('refuse « Envoyer maintenant » quand la cible est vide, et le dit', function () {
    $this->actingAs(ncMember(), 'admin');
    ncPlayer(optIn: false);
    $campaign = ncCampaign(['status' => 'scheduled']);

    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction(TestAction::make('send')->table($campaign))
        ->assertNotified("La cible est vide : aucun joueur ne remplit les conditions (accord donné, téléphone vérifié, langue de la campagne). Rien n'est envoyé.");

    expect($campaign->refresh()->status)->toBe('scheduled')
        ->and(AuditLog::where('action', 'notification_campaign.sent')->count())->toBe(0);
});

// --- Programmation ---

it('envoie à l\'heure dite les campagnes programmées, pas avant, et pas les brouillons', function () {
    $sms = ncSms();
    ncPlayer();
    $due = ncCampaign(['status' => 'scheduled', 'scheduled_at' => '2027-01-03 12:00:00']);
    $later = ncCampaign(['title' => 'Plus tard', 'status' => 'scheduled', 'scheduled_at' => '2027-01-03 12:01:00']);
    $draft = ncCampaign(['title' => 'Brouillon', 'scheduled_at' => '2027-01-03 11:00:00']);

    $this->artisan('notifications:dispatch')->expectsOutputToContain('Envoyée : La saison Vodun commence (1 destinataire(s))')->assertSuccessful();

    expect($due->refresh()->status)->toBe('sent')
        ->and($later->refresh()->status)->toBe('scheduled')
        ->and($draft->refresh()->status)->toBe('draft')
        ->and($sms)->toHaveCount(1)
        ->and(AuditLog::where('action', 'notification_campaign.sent')->sole()->actor_type)->toBe('console');
});

it('marque envoyée, à zéro et au journal, une campagne programmée dont la cible est vide à l\'heure dite', function () {
    $sms = ncSms();
    $campaign = ncCampaign(['status' => 'scheduled', 'scheduled_at' => '2027-01-03 11:59:00']);

    $this->artisan('notifications:dispatch')->assertSuccessful();

    expect($campaign->refresh())->status->toBe('sent')->recipients_count->toBe(0)->sent_count->toBe(0)
        ->and($sms)->toHaveCount(0)
        ->and(AuditLog::where('action', 'notification_campaign.sent')->sole()->after['recipients'])->toBe(0);
});

it('n\'envoie une campagne qu\'une fois', function () {
    $sms = ncSms();
    $player = ncPlayer();
    $campaign = ncCampaign(['status' => 'scheduled', 'scheduled_at' => '2027-01-03 11:59:00']);

    $this->artisan('notifications:dispatch')->assertSuccessful();
    $this->artisan('notifications:dispatch')->assertSuccessful();
    // Un second envoi demandé sur une copie restée « Programmée » (deux onglets, deux tâches) est refusé sous verrou.
    expect(fn () => app(Notifications::class)->send($campaign))->toThrow(DomainException::class, 'Cette campagne est déjà envoyée.');
    // Une tâche rejouée par la file ne renvoie pas le SMS.
    (new SendCampaignNotification($campaign->id, $player->id))->handle(app(Notifications::class), app(SmsSender::class));

    expect($sms)->toHaveCount(1)
        ->and($campaign->refresh())->sent_count->toBe(1)->skipped_count->toBe(0)
        ->and(AuditLog::where('action', 'notification_campaign.sent')->count())->toBe(1);
});

it('met en file une tâche par destinataire, qui ne porte ni numéro ni message', function () {
    Queue::fake();
    $players = [ncPlayer(), ncPlayer()];

    $campaign = ncSend(ncCampaign());

    Queue::assertPushed(SendCampaignNotification::class, 2);
    // File à part : une campagne ne retarde pas le code de vérification du téléphone, resté sur « default ».
    Queue::assertPushedOn('campaigns', SendCampaignNotification::class);
    expect(Queue::pushed(SendCampaignNotification::class)->first()->backoff)->toBe([60, 300]);
    expect(Queue::pushed(SendCampaignNotification::class)->map(fn ($job) => ['campaignId' => $job->campaignId, 'playerId' => $job->playerId])->all())
        ->toEqualCanonicalizing(collect($players)->map(fn ($player) => ['campaignId' => $campaign->id, 'playerId' => $player->id])->all())
        ->and(serialize(Queue::pushed(SendCampaignNotification::class)->first()))->not->toContain($players[0]->phone, $players[1]->phone);
});

it('refuse d\'envoyer par un canal qui ne s\'envoie pas encore', function (string $channel) {
    ncPlayer();
    $campaign = ncCampaign(['channel' => $channel, 'status' => 'scheduled']);

    expect(fn () => app(Notifications::class)->send($campaign))->toThrow(DomainException::class, "Ce canal ne s'envoie pas encore.")
        ->and($campaign->refresh()->status)->toBe('scheduled');
})->with(['whatsapp']); // la notification push s'envoie depuis le groupe J (PushNotificationTest)

// --- Plafond par joueur et par jour (constat 31) ---

it('ne dépasse pas le plafond par joueur et par jour : le joueur au plafond est sauté, et compté', function () {
    $sms = ncSms();
    $player = ncPlayer();

    $first = ncSend(ncCampaign());
    $second = ncSend(ncCampaign(['title' => 'Deuxième du jour']));

    expect($first)->sent_count->toBe(1)->skipped_count->toBe(0)
        ->and($second)->recipients_count->toBe(1)->sent_count->toBe(0)->skipped_count->toBe(1)
        ->and($sms)->toHaveCount(1)
        ->and(DB::table('notification_deliveries')->where('player_id', $player->id)->count())->toBe(1);
});

it('lit le plafond dans les réglages au moment de l\'envoi', function () {
    $sms = ncSms();
    $player = ncPlayer();
    ncSetting('notifications.per_day', 2);

    ncSend(ncCampaign());
    ncSend(ncCampaign(['title' => 'Deuxième']));
    $third = ncSend(ncCampaign(['title' => 'Troisième']));

    expect($sms)->toHaveCount(2)
        ->and($third->skipped_count)->toBe(1)
        ->and(DB::table('notification_deliveries')->where('player_id', $player->id)->orderBy('slot')->pluck('slot')->all())->toBe([1, 2]);

    ncSetting('notifications.per_day', 0); // zéro : plus aucune campagne ne joint personne
    $this->travel(1)->days();
    expect(ncSend(ncCampaign(['title' => 'Demain']))->sent_count)->toBe(0);
});

it('compte le jour à l\'heure de Cotonou', function () {
    $sms = ncSms();
    ncPlayer();

    $this->travelTo('2027-01-03 22:30:00'); // 23 h 30 à Cotonou, le 3
    ncSend(ncCampaign());
    $this->travelTo('2027-01-03 23:30:00'); // 0 h 30 à Cotonou, le 4 : un nouveau jour
    ncSend(ncCampaign(['title' => 'Le lendemain']));
    ncSend(ncCampaign(['title' => 'Encore le 4']));

    expect($sms)->toHaveCount(2)
        ->and(DB::table('notification_deliveries')->orderBy('id')->pluck('sent_on')->all())->toBe(['2027-01-03', '2027-01-04']);
});

it('tient le plafond quand deux campagnes visent la même place : la base refuse la seconde', function () {
    $player = ncPlayer();
    $row = fn (NotificationCampaign $campaign) => [
        'campaign_id' => $campaign->id, 'player_id' => $player->id, 'channel' => 'sms', 'sent_on' => '2027-01-03', 'slot' => 1, 'created_at' => now(),
    ];
    DB::table('notification_deliveries')->insert($row($first = ncCampaign()));

    // Deux campagnes simultanées ont toutes deux compté zéro envoi et demandent la place 1 : une seule l'obtient.
    $second = ncCampaign(['title' => 'Simultanée']);
    // Chaque essai dans son point de reprise : un refus de la base n'emporte pas la transaction du test.
    expect(fn () => DB::transaction(fn () => DB::table('notification_deliveries')->insert($row($second))))
        ->toThrow(UniqueConstraintViolationException::class)
        // La même campagne ne prend pas non plus deux places pour le même joueur.
        ->and(fn () => DB::transaction(fn () => DB::table('notification_deliveries')->insert(['slot' => 2] + $row($first))))
        ->toThrow(UniqueConstraintViolationException::class);
});

// --- Budget de SMS (constat 33) ---

it('arrête la campagne au budget quotidien de SMS, et le signale', function () {
    $this->actingAs(ncMember(), 'admin');
    $sms = ncSms();
    ncSetting('notifications.sms_per_day', 2);
    ncPlayer();
    ncPlayer();
    ncPlayer();
    $campaign = ncCampaign(['status' => 'scheduled']);

    Livewire::test(ManageNotificationCampaigns::class)
        ->callAction(TestAction::make('send')->table($campaign))
        ->assertNotified('Campagne envoyée');

    expect($campaign->refresh())->recipients_count->toBe(3)->sent_count->toBe(2)->skipped_count->toBe(1)
        ->and($sms)->toHaveCount(2)
        ->and(AuditLog::where('action', 'notification_campaign.sent')->sole()->after['over_budget'])->toBe(1);
    $this->get('/admin/notifications')->assertSee('1 non envoyés');

    // Le budget vaut pour toutes les campagnes du jour, et repart le lendemain.
    ncPlayer();
    expect(ncSend(ncCampaign(['title' => 'Même jour'])))->sent_count->toBe(0)->skipped_count->toBe(4);
    $this->travel(1)->days();
    expect(ncSend(ncCampaign(['title' => 'Lendemain']))->sent_count)->toBe(2);
});

it('refuse à l\'envoi un SMS au-delà du budget, même déjà mis en file', function () {
    $sms = ncSms();
    $player = ncPlayer();
    $late = ncPlayer();
    $campaign = ncCampaign(['status' => 'sent']);
    ncSetting('notifications.sms_per_day', 1);

    // Deux tâches en file avant que le budget soit compté (deux campagnes parties ensemble) : la seconde est sautée.
    app(Notifications::class)->deliver($campaign->id, $player->id, app(SmsSender::class));
    app(Notifications::class)->deliver($campaign->id, $late->id, app(SmsSender::class));

    expect($sms)->toHaveCount(1)
        ->and($campaign->refresh())->sent_count->toBe(1)->skipped_count->toBe(1);
});

it('ne bloque jamais le code de vérification : les deux plafonds ne se connaissent pas', function () {
    $sms = ncSms();
    ncSetting('notifications.sms_per_day', 1);
    ncPlayer();
    ncSend(ncCampaign());
    expect(ncSend(ncCampaign(['title' => 'Budget épuisé']))->sent_count)->toBe(0);

    // Budget de campagne épuisé : le code part quand même.
    $this->actingAs(gamer(), 'sanctum')->postJson('/api/v1/players/verify-phone', ['phone' => '01 97 99 00 01'])->assertStatus(202);
    expect($sms)->toHaveCount(2)
        ->and($sms[1][1])->toStartWith('Duel Bénin : votre code est');

    // Et l'inverse : le plafond global des codes atteint n'arrête pas une campagne, qui ne le consomme pas non plus.
    ncSetting('sms.global_per_day', 1);
    ncSetting('notifications.sms_per_day', 500);
    $this->actingAs(gamer(), 'sanctum')->postJson('/api/v1/players/verify-phone', ['phone' => '01 97 99 00 02'])->assertStatus(429);
    ncPlayer();
    expect(ncSend(ncCampaign(['title' => 'Après le plafond des codes']))->sent_count)->toBe(1)
        ->and(RateLimiter::attempts('sms:global'))->toBe(1); // le seul code envoyé ; aucune campagne n'y compte
});

// --- Accord et désabonnement (constat 30) ---

it('donne et retire l\'accord par PATCH /me, et le montre dans GET /me', function () {
    $player = gamer();
    $me = fn (string $method, array $body = []) => $this->actingAs($player, 'sanctum')->json($method, '/api/v1/me', $body)->assertOk();

    expectContract($response = $me('GET'), 'get', '/me');
    expect($response->json('data.notifications'))->toBe(['opt_in' => false, 'push_key' => null]);

    expectContract($response = $me('PATCH', ['notifications_opt_in' => true]), 'patch', '/me');
    expect($response->json('data.notifications'))->toBe(['opt_in' => true, 'push_key' => null])
        ->and($player->refresh()->notifications_opt_in_at->toIso8601ZuluString())->toBe('2027-01-03T12:00:00Z');

    // Redire oui garde la date du premier accord ; changer de ville n'y touche pas.
    $this->travel(1)->hours();
    $me('PATCH', ['notifications_opt_in' => true]);
    $me('PATCH', ['city' => 'Cotonou']);
    expect($player->refresh()->notifications_opt_in_at->toIso8601ZuluString())->toBe('2027-01-03T12:00:00Z');

    expect($me('PATCH', ['notifications_opt_in' => false])->json('data.notifications'))->toBe(['opt_in' => false, 'push_key' => null])
        ->and($player->refresh()->notifications_opt_in_at)->toBeNull()
        ->and($me('GET')->json('data.notifications'))->toBe(['opt_in' => false, 'push_key' => null]);

    $this->actingAs($player, 'sanctum')->patchJson('/api/v1/me', ['notifications_opt_in' => 'peut-être'])->assertStatus(422);
});

it('désabonne par le lien du SMS, sans connexion : le joueur n\'est plus joint', function () {
    $sms = ncSms();
    $player = ncPlayer();
    $other = ncPlayer();
    ncSend(ncCampaign());
    $token = ncToken(collect($sms)->firstWhere(0, $player->phone)[1]);

    $this->postJson('/api/v1/notifications/unsubscribe', ['token' => $token])->assertNoContent();

    expect($player->refresh()->notifications_opt_in_at)->toBeNull()
        ->and($other->refresh()->notifications_opt_in_at)->not->toBeNull();

    $this->travel(1)->days();
    $next = ncSend(ncCampaign(['title' => 'Le lendemain']));
    expect($next)->recipients_count->toBe(1)
        ->and(collect($sms)->pluck(0)->all())->toHaveCount(3)->not->toContain(null)
        ->and(collect($sms)->slice(2)->pluck(0)->all())->toBe([$other->phone]);
});

it('répond 204 à un jeton faux, inconnu ou fabriqué, sans désabonner personne', function (Closure $token) {
    $player = ncPlayer();

    $response = $this->postJson('/api/v1/notifications/unsubscribe', ['token' => $token($player)])->assertNoContent();

    expect($response->getContent())->toBe('')
        ->and($player->refresh()->notifications_opt_in_at)->not->toBeNull();
})->with([
    'n\'importe quoi' => [fn () => 'bonjour'],
    'identifiant seul' => [fn (Player $player) => $player->id],
    'signature fausse' => [fn (Player $player) => $player->id.'.'.str_repeat('A', 12)],
    'signature d\'un autre joueur' => [fn (Player $player) => $player->id.'.'.Str::after(ncToken(app(Notifications::class)->unsubscribeUrl(ncPlayer())), '.')],
    'joueur inconnu' => [fn () => ncToken(app(Notifications::class)->unsubscribeUrl(Player::factory()->make(['id' => (string) Str::ulid()])))],
]);

it('refuse un corps sans jeton, au format du projet', function () {
    expectContract($this->postJson('/api/v1/notifications/unsubscribe', [])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed'), 'post', '/notifications/unsubscribe');
});

it('ne joint pas un joueur désabonné entre la mise en file et l\'envoi', function () {
    $sms = ncSms();
    $player = ncPlayer();
    $campaign = ncCampaign(['status' => 'sent']);

    app(Notifications::class)->setOptIn($player, false);
    app(Notifications::class)->deliver($campaign->id, $player->id, app(SmsSender::class));

    expect($sms)->toHaveCount(0)
        ->and($campaign->refresh()->skipped_count)->toBe(1)
        ->and(DB::table('notification_deliveries')->count())->toBe(0); // et il ne consomme ni place ni budget
});

// --- Réglages, planification, purge ---

it('montre le budget de SMS de campagne dans les réglages, créé par la migration', function () {
    expect(app(Settings::class)->int('notifications.sms_per_day'))->toBe(500);

    $this->actingAs(ncMember(AdminRole::Admin), 'admin')->get('/admin/settings')->assertSee('SMS de campagne envoyés par tout le jeu');
});

it('planifie l\'envoi chaque minute', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'notifications:dispatch'));

    // Verrou de cinq minutes : un processus tué ne bloque pas la tâche une journée.
    expect($event?->expression)->toBe('* * * * *')->and($event->expiresAt)->toBe(5);
});

it('purge les envois après 90 jours', function () {
    $campaign = ncCampaign(['status' => 'sent']);
    foreach ([91 => 1, 89 => 2] as $daysAgo => $slot) {
        DB::table('notification_deliveries')->insert([
            'campaign_id' => $campaign->id, 'player_id' => ncPlayer()->id, 'channel' => 'sms', 'sent_on' => now()->subDays($daysAgo)->toDateString(),
            'slot' => $slot, 'status' => 'sent', 'created_at' => now()->subDays($daysAgo),
        ]);
    }

    $this->artisan('model:prune', ['--model' => [NotificationDelivery::class]])->assertSuccessful();

    expect(NotificationDelivery::count())->toBe(1)
        ->and(NotificationDelivery::sole()->created_at->gt(now()->subDays(90)))->toBeTrue();
});

// --- Relecture indépendante (groupe K) ---

it('refuse « Programmer » et « Envoyer maintenant » à qui n\'a pas le droit, même appelés sans passer par le bouton', function (string $action, string $status) {
    $this->actingAs(ncMember(), 'admin');
    $campaign = ncCampaign(['status' => $status]);
    $table = Livewire::test(ManageNotificationCampaigns::class)->instance()->getTable();

    $this->actingAs(ncMember(AdminRole::Support), 'admin');

    expect(fn () => $table->getAction($action)->record($campaign)->call())
        ->toThrow(fn (HttpException $refusal) => expect($refusal->getStatusCode())->toBe(403))
        ->and($campaign->refresh()->status)->toBe($status);
})->with([['schedule', 'draft'], ['send', 'scheduled']]);

it('laisse la campagne programmée si la mise en file échoue, et passe à la suivante', function () {
    ncPlayer();
    $first = ncCampaign(['status' => 'scheduled', 'scheduled_at' => '2027-01-03 11:58:00']);
    $second = ncCampaign(['title' => 'Seconde campagne', 'status' => 'scheduled', 'scheduled_at' => '2027-01-03 11:59:00']);
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('File injoignable.'));

    $this->artisan('notifications:dispatch')
        ->expectsOutputToContain('En attente : La saison Vodun commence (File injoignable.)')
        ->expectsOutputToContain('En attente : Seconde campagne (File injoignable.)')
        ->assertSuccessful();

    expect($first->refresh())->status->toBe('scheduled')->sent_at->toBeNull()
        ->and($second->refresh()->status)->toBe('scheduled')
        ->and(AuditLog::where('action', 'notification_campaign.sent')->count())->toBe(0);
});
