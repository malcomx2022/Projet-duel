<?php

namespace App\Services;

use App\Jobs\SendCampaignNotification;
use App\Models\NotificationCampaign;
use App\Models\Player;
use App\Models\PushSubscription;
use App\Push\PushSender;
use App\Sms\SmsSender;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Campagnes de notifications (lot 8, groupes I et J) : cible, envoi par une tâche par destinataire, plafond par joueur
 * et par jour tous canaux réunis, budget quotidien de SMS, accord du joueur et désabonnement, abonnement des appareils
 * à la notification du navigateur.
 *
 * Le SMS et la notification du navigateur s'envoient ; WhatsApp est hors du lot.
 * Le code de vérification du téléphone n'est pas une notification : ses plafonds (sms.*, PhoneVerification)
 * et ce budget ne se connaissent pas, une campagne ne prive jamais un joueur de son code.
 */
class Notifications
{
    public const TARGETS = ['all', 'inactive_7d', 'city', 'diaspora', 'trail_buyers'];

    /** Dans l'ordre de la démo. */
    public const CHANNELS = ['push', 'whatsapp', 'sms'];

    /** Les canaux qui partent réellement aujourd'hui. */
    public const SENDABLE = ['push', 'sms'];

    public function __construct(private Settings $settings) {}

    /**
     * Les joueurs que la campagne peut joindre : actifs, hors équipe, de la langue de la campagne. Par SMS : qui ont
     * donné leur accord et dont le téléphone est vérifié. Par notification du navigateur : qui ont au moins un
     * appareil abonné (l'autorisation donnée au navigateur vaut accord, constat 30). Relu à chaque envoi : un joueur
     * désabonné, suspendu ou supprimé depuis la mise en file n'est pas joint.
     *
     * @return Builder<Player>
     */
    public function audience(NotificationCampaign $campaign): Builder
    {
        $query = Player::query()->where('status', 'active')->where('is_staff', false)->where('locale', $campaign->locale);
        $query = $campaign->channel === 'push'
            ? $query->whereHas('pushSubscriptions')
            : $query->whereNotNull('notifications_opt_in_at')->whereNotNull('phone')->whereNotNull('phone_verified_at');

        return match ($campaign->target) {
            'all' => $query,
            // Actif : une question reçue dans les sept jours, comme le tableau de bord.
            'inactive_7d' => $query->whereNotExists(fn ($answers) => $answers->from('duel_answers')
                ->whereColumn('duel_answers.player_id', 'players.id')->where('duel_answers.served_at', '>=', now()->subDays(7))),
            'city' => $query->where('city', $campaign->target_city),
            'diaspora' => $query->whereIn('city', array_keys(array_filter(config('duel.cities'), fn (array $city) => $city['kind'] === 'diaspora'))),
            'trail_buyers' => $query->whereExists(fn ($purchases) => $purchases->from('trail_purchases')
                ->whereColumn('trail_purchases.buyer_id', 'players.id')->whereIn('trail_purchases.status', ['active', 'completed'])),
            default => $query->whereRaw('false'), // cible inconnue : personne
        };
    }

    /** @throws DomainException La campagne n'est plus un brouillon, ou c'est une campagne push sans clés VAPID */
    public function schedule(NotificationCampaign $campaign): void
    {
        // Revue fonctionnelle du 12 décembre : programmée sans clés, elle restait « Programmée » sans que personne le sache.
        if ($campaign->channel === 'push' && $this->pushKey() === null) {
            throw new DomainException(__('admin.notifications.refusals.push_not_configured'));
        }

        if (NotificationCampaign::whereKey($campaign->id)->where('status', 'draft')->update(['status' => 'scheduled']) === 0) {
            throw new DomainException(__('admin.notifications.refusals.not_draft'));
        }

        Audit::record('notification_campaign.scheduled', $campaign, null, [
            'title' => $campaign->title, 'scheduled_at' => $campaign->scheduled_at?->utc()->toIso8601ZuluString(),
        ]);
    }

    /**
     * Envoie la campagne : une tâche en file par destinataire. Elle ne part qu'une fois : son statut se relit
     * sous verrou. La mise en file se fait dans la transaction : si elle échoue, la campagne n'est pas marquée
     * « Envoyée » et repart ; une tâche déjà partie retrouve sa place (claim), personne n'est joint deux fois.
     * Au-delà du budget de SMS du jour, les destinataires restants d'une campagne par SMS ne sont pas
     * mis en file ; la notification du navigateur ne coûte rien et ne connaît pas ce budget.
     *
     * @param  bool  $manual  « Envoyer maintenant » refuse une cible vide ; la tâche planifiée la marque envoyée, à zéro
     *
     * @throws DomainException Déjà envoyée, canal qui ne s'envoie pas encore, clés VAPID absentes, ou cible vide
     */
    public function send(NotificationCampaign $campaign, bool $manual = true): NotificationCampaign
    {
        return DB::transaction(function () use ($campaign, $manual): NotificationCampaign {
            $campaign = NotificationCampaign::lockForUpdate()->findOrFail($campaign->id);

            if ($campaign->status === 'sent') {
                throw new DomainException(__('admin.notifications.refusals.already_sent'));
            }
            if (! in_array($campaign->channel, self::SENDABLE, true)) {
                throw new DomainException(__('admin.notifications.refusals.channel'));
            }
            $push = $campaign->channel === 'push';
            if ($push && $this->pushKey() === null) {
                throw new DomainException(__('admin.notifications.refusals.push_not_configured'));
            }

            // ponytail: tous les identifiants en mémoire et une mise en file dans la requête ; une tâche de
            // répartition par tranches si une cible dépasse quelques dizaines de milliers de joueurs.
            $ids = $this->audience($campaign)->orderBy('id')->pluck('id');
            if ($ids->isEmpty() && $manual) {
                throw new DomainException(__('admin.notifications.refusals.'.($push ? 'empty_push' : 'empty')));
            }

            // Ce contrôle arrête la campagne tôt et le dit ; celui qui fait foi est dans claim(), à chaque envoi.
            $queued = $push ? $ids : $ids->take($this->smsLeft($this->today()));
            $campaign->forceFill([
                'status' => 'sent', 'sent_at' => now(), 'recipients_count' => $ids->count(), 'skipped_count' => $ids->count() - $queued->count(),
            ])->saveQuietly();

            Audit::record('notification_campaign.sent', $campaign, null, [
                'title' => $campaign->title, 'target' => $campaign->target, 'target_city' => $campaign->target_city,
                'channel' => $campaign->channel, 'recipients' => $ids->count(), 'over_budget' => $campaign->skipped_count,
            ]);

            foreach ($queued as $playerId) {
                SendCampaignNotification::dispatch($campaign->id, $playerId);
            }

            return $campaign;
        });
    }

    /**
     * Envoie les campagnes programmées dont l'heure est venue. Appelée chaque minute (notifications:dispatch).
     *
     * @return list<string> Ce qui a été fait, pour la sortie de la commande
     */
    public function dispatchDue(): array
    {
        $done = [];

        foreach (NotificationCampaign::where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('id')->get() as $campaign) {
            try {
                $sent = $this->send($campaign, manual: false);
                $done[] = __('admin.notifications.tick_sent', ['title' => $sent->title, 'count' => $sent->recipients_count]);
            } catch (DomainException $refusal) {
                $done[] = $message = __('admin.notifications.tick_refused', ['title' => $campaign->title, 'reason' => $refusal->getMessage()]);
                // La sortie de la commande se perd dans le planificateur : niveau erreur, pour que l'équipe le sache.
                Log::error("Campagne {$message}");
            } catch (Throwable $failure) {
                // Une panne (file injoignable…) n'arrête pas les campagnes suivantes : celle-ci reste programmée et repart.
                report($failure);
                $done[] = __('admin.notifications.tick_refused', ['title' => $campaign->title, 'reason' => $failure->getMessage()]);
            }
        }

        return $done;
    }

    /**
     * L'envoi à un joueur, appelé par la tâche en file. Sauté et compté : plus joignable, au plafond, budget de SMS
     * épuisé, ou plus aucun appareil abonné.
     */
    public function deliver(int $campaignId, string $playerId, SmsSender $sender, ?PushSender $push = null): void
    {
        if (! $campaign = NotificationCampaign::find($campaignId)) {
            return;
        }

        $player = $this->audience($campaign)->find($playerId);
        $delivery = $player ? $this->claim($campaign, $player) : null;

        if ($delivery === null) {
            NotificationCampaign::whereKey($campaignId)->increment('skipped_count');

            return;
        }
        if ($delivery->status === 'sent') {
            return; // tâche rejouée après un envoi abouti
        }

        if ($campaign->channel !== 'push') {
            $sender->send($player->phone, $campaign->message.' '.__('sms.unsubscribe', ['url' => $this->unsubscribeUrl($player)], $campaign->locale));
        } elseif (! $this->push($campaign, $player, $push ?? app(PushSender::class))) {
            // Tous ses abonnements étaient morts : il n'a rien reçu, sa place du jour est rendue.
            // ponytail: une place rendue sous une place plus haute (plafond à 2 ou plus) laisse un trou que le joueur
            // ne reprend pas ce jour-là ; numéroter par la première place libre si le plafond monte.
            DB::table('notification_deliveries')->where('id', $delivery->id)->delete();
            NotificationCampaign::whereKey($campaignId)->increment('skipped_count');

            return;
        }

        DB::table('notification_deliveries')->where('id', $delivery->id)->update(['status' => 'sent']);
        NotificationCampaign::whereKey($campaignId)->increment('sent_count');
    }

    /** L'accord du joueur, donné ou retiré dans le jeu (PATCH /me). La date du premier accord se garde. */
    public function setOptIn(Player $player, bool $optIn): void
    {
        $player->forceFill(['notifications_opt_in_at' => $optIn ? ($player->notifications_opt_in_at ?? now()) : null])->save();
    }

    /** La clé publique VAPID que la PWA donne au navigateur pour s'abonner (GET /me), ou rien si les clés ne sont pas configurées. */
    public function pushKey(): ?string
    {
        $vapid = config('push.vapid');

        return $vapid['subject'] && $vapid['public_key'] && $vapid['private_key']
            ? rtrim(strtr($vapid['public_key'], '+/', '-_'), '=')
            : null;
    }

    /**
     * Abonne un appareil du joueur (POST /push-subscriptions). L'adresse est unique : l'appareil qui se réabonne,
     * ou qui change de compte, met sa ligne à jour, et le nouveau joueur la prend.
     *
     * @param  array{p256dh: string, auth: string}  $keys
     */
    public function subscribeDevice(Player $player, string $endpoint, array $keys): void
    {
        PushSubscription::upsert(
            [['player_id' => $player->id, 'endpoint' => $this->endpoint($endpoint), 'p256dh' => $keys['p256dh'], 'auth' => $keys['auth']]],
            ['endpoint'], ['player_id', 'p256dh', 'auth', 'updated_at'],
        );

        // Au-delà de la borne, les appareils les plus anciens du joueur sont retirés.
        $kept = $player->pushSubscriptions()->orderByDesc('updated_at')->orderByDesc('id')->limit(config('push.max_per_player'))->pluck('id');
        $player->pushSubscriptions()->whereNotIn('id', $kept)->delete();
    }

    /** Retire un appareil du joueur (DELETE /push-subscriptions), jamais celui d'un autre. */
    public function unsubscribeDevice(Player $player, string $endpoint): void
    {
        $player->pushSubscriptions()->where('endpoint', $this->endpoint($endpoint))->delete();
    }

    /** L'hôte en minuscules : la même adresse écrite autrement reste la même ligne, à l'abonnement comme au retrait. */
    private function endpoint(string $endpoint): string
    {
        return preg_replace_callback('#^https://[^/]+#i', fn (array $origin): string => strtolower($origin[0]), $endpoint);
    }

    /** Le lien à la fin de chaque SMS : la PWA y lit le jeton et appelle POST /notifications/unsubscribe. */
    public function unsubscribeUrl(Player $player): string
    {
        return rtrim(config('duel.frontend_url'), '/')."/#/stop?t={$player->id}.{$this->sign($player->id)}";
    }

    /** Désabonnement par le lien, sans connexion. Un jeton faux ou inconnu ne fait rien et ne se distingue pas. */
    public function unsubscribe(string $token): void
    {
        [$playerId, $signature] = array_pad(explode('.', $token, 2), 2, '');

        if (hash_equals($this->sign($playerId), $signature)) {
            Player::whereKey($playerId)->update(['notifications_opt_in_at' => null]);
        }
    }

    /**
     * La notification part à tous les appareils du joueur. Un abonnement que le service de push ne connaît plus
     * (404, 410) est supprimé. Faux si aucun appareil ne l'a reçue parce que tous étaient morts.
     *
     * @throws Throwable Aucun appareil joint et au moins un envoi en échec : la tâche est rejouée
     */
    private function push(NotificationCampaign $campaign, Player $player, PushSender $sender): bool
    {
        $payload = json_encode(['title' => $campaign->title, 'body' => $campaign->message, 'url' => '/'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sent = 0;
        $failure = null;

        foreach ($player->pushSubscriptions as $subscription) {
            try {
                if ($sender->send($subscription, $payload)) {
                    $subscription->forceFill(['last_used_at' => now()])->save();
                    $sent++;
                } else {
                    $subscription->delete();
                }
            } catch (Throwable $e) {
                // ponytail: dès qu'un appareil a reçu, l'échec d'un autre est perdu (rejouer la tâche notifierait deux
                // fois le premier) ; une ligne par appareil dans notification_deliveries si cela se voit.
                $failure = $e;
            }
        }

        if ($sent === 0 && $failure) {
            throw $failure;
        }

        return $sent > 0;
    }

    /**
     * Prend la place du jour du joueur pour cette campagne, ou rien s'il est au plafond ou si le budget est épuisé.
     * Une tâche rejouée retrouve sa place. Le plafond tient par l'index unique (joueur, jour, place) :
     * deux campagnes simultanées qui visent la même place, la base n'en garde qu'une.
     */
    private function claim(NotificationCampaign $campaign, Player $player): ?object
    {
        return DB::transaction(function () use ($campaign, $player): ?object {
            $mine = fn () => DB::table('notification_deliveries')->where('campaign_id', $campaign->id)->where('player_id', $player->id)->first();
            if ($existing = $mine()) {
                return $existing;
            }

            $day = $this->today();
            // Le budget ne concerne que le SMS : une notification du navigateur ne le lit ni ne le consomme.
            if ($campaign->channel === 'sms') {
                // ponytail: un verrou par jour pour tous les SMS de campagne, tenu le temps d'une insertion
                // (l'envoi au fournisseur se fait hors de lui) ; un compteur atomique si le débit le demande.
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ["notifications:sms:{$day}"]);
                if ($this->smsLeft($day) === 0) {
                    return null;
                }
            }

            $cap = $this->settings->int('notifications.per_day');
            for ($try = 0; $try <= $cap; $try++) {
                // Tous canaux réunis : la place se compte sans regarder le canal.
                $taken = DB::table('notification_deliveries')->where('player_id', $player->id)->where('sent_on', $day)->count();
                if ($taken >= $cap) {
                    return null;
                }

                DB::table('notification_deliveries')->insertOrIgnore([
                    'campaign_id' => $campaign->id, 'player_id' => $player->id, 'channel' => $campaign->channel,
                    'sent_on' => $day, 'slot' => $taken + 1, 'status' => 'pending', 'created_at' => now(),
                ]);
                if ($existing = $mine()) {
                    return $existing;
                }
            }

            return null;
        });
    }

    /** SMS de campagne encore permis aujourd'hui, toutes campagnes réunies. */
    private function smsLeft(string $day): int
    {
        return max(0, $this->settings->int('notifications.sms_per_day')
            - DB::table('notification_deliveries')->where('sent_on', $day)->where('channel', 'sms')->count());
    }

    /** Le jour du plafond et du budget est celui de Cotonou. */
    private function today(): string
    {
        return now(config('duel.timezone'))->toDateString();
    }

    /** Signature liée à la clé de l'application (72 bits : courte, le lien part dans un SMS) : le lien ne se fabrique pas à partir d'un identifiant de joueur. */
    private function sign(string $playerId): string
    {
        return substr(strtr(base64_encode(hash_hmac('sha256', "unsubscribe:{$playerId}", (string) config('app.key'), true)), '+/', '-_'), 0, 12);
    }
}
