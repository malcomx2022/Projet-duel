<?php

namespace App\Services;

use App\Jobs\SendCampaignNotification;
use App\Models\NotificationCampaign;
use App\Models\Player;
use App\Sms\SmsSender;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Campagnes de notifications (lot 8, groupe I) : cible, envoi par une tâche par destinataire, plafond par joueur
 * et par jour, budget quotidien de SMS, accord du joueur et désabonnement.
 *
 * Seul le SMS s'envoie : la notification du navigateur arrive au groupe J, WhatsApp est hors du lot.
 * Le code de vérification du téléphone n'est pas une notification : ses plafonds (sms.*, PhoneVerification)
 * et ce budget ne se connaissent pas, une campagne ne prive jamais un joueur de son code.
 */
class Notifications
{
    public const TARGETS = ['all', 'inactive_7d', 'city', 'diaspora', 'trail_buyers'];

    /** Dans l'ordre de la démo. */
    public const CHANNELS = ['push', 'whatsapp', 'sms'];

    /** Les canaux qui partent réellement aujourd'hui. */
    public const SENDABLE = ['sms'];

    public function __construct(private Settings $settings) {}

    /**
     * Les joueurs que la campagne peut joindre : actifs, hors équipe, de la langue de la campagne, qui ont donné
     * leur accord et dont le téléphone est vérifié. Relu à chaque envoi : un joueur désabonné, suspendu ou
     * supprimé depuis la mise en file n'est pas joint.
     *
     * @return Builder<Player>
     */
    public function audience(NotificationCampaign $campaign): Builder
    {
        $query = Player::query()
            ->where('status', 'active')->where('is_staff', false)->where('locale', $campaign->locale)
            ->whereNotNull('notifications_opt_in_at')->whereNotNull('phone')->whereNotNull('phone_verified_at');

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

    /** @throws DomainException La campagne n'est plus un brouillon */
    public function schedule(NotificationCampaign $campaign): void
    {
        if (NotificationCampaign::whereKey($campaign->id)->where('status', 'draft')->update(['status' => 'scheduled']) === 0) {
            throw new DomainException(__('admin.notifications.refusals.not_draft'));
        }

        Audit::record('notification_campaign.scheduled', $campaign, null, [
            'title' => $campaign->title, 'scheduled_at' => $campaign->scheduled_at?->utc()->toIso8601ZuluString(),
        ]);
    }

    /**
     * Envoie la campagne : une tâche en file par destinataire. Elle ne part qu'une fois : son statut se relit
     * sous verrou. Au-delà du budget de SMS du jour, les destinataires restants ne sont pas mis en file.
     *
     * @param  bool  $manual  « Envoyer maintenant » refuse une cible vide ; la tâche planifiée la marque envoyée, à zéro
     *
     * @throws DomainException Déjà envoyée, canal qui ne s'envoie pas encore, ou cible vide
     */
    public function send(NotificationCampaign $campaign, bool $manual = true): NotificationCampaign
    {
        [$campaign, $queued] = DB::transaction(function () use ($campaign, $manual): array {
            $campaign = NotificationCampaign::lockForUpdate()->findOrFail($campaign->id);

            if ($campaign->status === 'sent') {
                throw new DomainException(__('admin.notifications.refusals.already_sent'));
            }
            if (! in_array($campaign->channel, self::SENDABLE, true)) {
                throw new DomainException(__('admin.notifications.refusals.channel'));
            }

            // ponytail: tous les identifiants en mémoire et une mise en file dans la requête ; une tâche de
            // répartition par tranches si une cible dépasse quelques dizaines de milliers de joueurs.
            $ids = $this->audience($campaign)->orderBy('id')->pluck('id');
            if ($ids->isEmpty() && $manual) {
                throw new DomainException(__('admin.notifications.refusals.empty'));
            }

            // Ce contrôle arrête la campagne tôt et le dit ; celui qui fait foi est dans claim(), à chaque envoi.
            $queued = $ids->take($this->smsLeft($this->today()));
            $campaign->forceFill([
                'status' => 'sent', 'sent_at' => now(), 'recipients_count' => $ids->count(), 'skipped_count' => $ids->count() - $queued->count(),
            ])->saveQuietly();

            Audit::record('notification_campaign.sent', $campaign, null, [
                'title' => $campaign->title, 'target' => $campaign->target, 'target_city' => $campaign->target_city,
                'channel' => $campaign->channel, 'recipients' => $ids->count(), 'over_budget' => $campaign->skipped_count,
            ]);

            return [$campaign, $queued];
        });

        foreach ($queued as $playerId) {
            SendCampaignNotification::dispatch($campaign->id, $playerId);
        }

        return $campaign;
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
                $done[] = __('admin.notifications.tick_refused', ['title' => $campaign->title, 'reason' => $refusal->getMessage()]);
            }
        }

        return $done;
    }

    /** L'envoi à un joueur, appelé par la tâche en file. Sauté et compté : plus joignable, au plafond, budget épuisé. */
    public function deliver(int $campaignId, string $playerId, SmsSender $sender): void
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

        $sender->send($player->phone, $campaign->message.' '.__('sms.unsubscribe', ['url' => $this->unsubscribeUrl($player)], $campaign->locale));

        DB::table('notification_deliveries')->where('id', $delivery->id)->update(['status' => 'sent']);
        NotificationCampaign::whereKey($campaignId)->increment('sent_count');
    }

    /** L'accord du joueur, donné ou retiré dans le jeu (PATCH /me). La date du premier accord se garde. */
    public function setOptIn(Player $player, bool $optIn): void
    {
        $player->forceFill(['notifications_opt_in_at' => $optIn ? ($player->notifications_opt_in_at ?? now()) : null])->save();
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
            // ponytail: un verrou par jour pour tous les SMS de campagne, tenu le temps d'une insertion
            // (l'envoi au fournisseur se fait hors de lui) ; un compteur atomique si le débit le demande.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["notifications:sms:{$day}"]);
            if ($this->smsLeft($day) === 0) {
                return null;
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
