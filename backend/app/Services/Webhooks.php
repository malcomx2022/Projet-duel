<?php

namespace App\Services;

use App\Jobs\DeliverWebhook;
use App\Models\ApiKey;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Webhooks sortants : déclaration par un partenaire, et mise en file des événements du jeu. */
class Webhooks
{
    public const MAX_PER_KEY = 10;

    /**
     * Retard, en secondes, au-delà duquel un envoi en attente est tenu pour perdu. « next_attempt_at » porte déjà
     * l'intervalle de reprise (0, 5 min, 30 min, 4 h ou 19 h) : une tâche normalement en file part à cette heure,
     * à l'attente de la file près, et une reprise pas encore due n'est donc jamais « en retard ». Quinze minutes
     * couvrent une file chargée et la prise d'une tentative en cours (DeliverWebhook::CLAIM_SECONDS, 2 min).
     */
    public const STALE_AFTER = 900;

    /** Événements qui ne partent qu'aux webhooks du sponsor concerné, ou à ceux sans sponsor. */
    private const SPONSOR_SCOPED = ['reward.assigned'];

    /**
     * Webhook déclaré par un partenaire : il naît désactivé, un administrateur le relit et l'active.
     * Sans clé, c'est l'équipe qui le crée dans l'administration : il naît activé, sans plafond.
     *
     * @param  list<string>  $events
     * @return array{0: Webhook, 1: string} le webhook, et son secret de signature à rendre une seule fois
     *
     * @throws ConflictHttpException La clé a déjà ses dix webhooks
     */
    public function register(?ApiKey $key, string $url, array $events): array
    {
        // ponytail: compte sans verrou, deux déclarations au même instant peuvent passer à onze ; verrouiller la clé si cela compte.
        if ($key && $key->webhooks()->count() >= self::MAX_PER_KEY) {
            throw new ConflictHttpException;
        }

        $secret = 'whsec_'.Str::random(40);
        $webhook = new Webhook(['url' => $url, 'events' => array_values($events), 'enabled' => $key === null, 'api_key_id' => $key?->id]);
        $webhook->secret = $secret;
        $webhook->save();

        return [$webhook, $secret];
    }

    /** Remplace le secret de signature (fuite, départ d'un prestataire) : l'ancien cesse de signer aussitôt. */
    public function rotateSecret(Webhook $webhook): string
    {
        $webhook->secret = $secret = 'whsec_'.Str::random(40);
        $webhook->save();

        return $secret;
    }

    /**
     * Bouton « Tester » de l'administration : un événement « ping », envoyé tout de suite, une seule fois.
     * Un échec n'est ni repris ni compté : il ne désactive rien.
     *
     * @return int|null Le code reçu ; nul sans réponse, ou si l'adresse n'est pas publique
     */
    public function test(Webhook $webhook): ?int
    {
        $delivery = (new WebhookDelivery)->forceFill(['webhook_id' => $webhook->id, 'event' => 'ping', 'payload' => [
            'id' => (string) Str::ulid(), 'event' => 'ping', 'created_at' => now()->utc()->toIso8601ZuluString(), 'data' => [],
        ]]);
        $delivery->save();

        $status = (new DeliverWebhook($delivery->id))->send($webhook, $delivery);

        $delivery->forceFill(['attempt' => 1, 'status_code' => $status, 'delivered_at' => $status >= 200 && $status < 300 ? now() : null])->save();
        $webhook->forceFill(['last_delivery_at' => now()])->save();
        Audit::record('webhook.tested', $webhook, null, ['url' => $webhook->url, 'status_code' => $status]);

        return $status;
    }

    /**
     * Un événement du jeu : un envoi par webhook activé qui y est abonné, remis à la file d'attente.
     * Tout se passe après la transaction en cours, et rien ne remonte : un webhook ne casse jamais le jeu.
     *
     * @param  array<string, mixed>  $data  Aucune donnée de joueur (voir docs/plans/lot-7.md, « Webhooks sortants »)
     */
    public function dispatch(string $event, array $data, ?int $sponsorId = null): void
    {
        $payload = ['id' => (string) Str::ulid(), 'event' => $event, 'created_at' => now()->utc()->toIso8601ZuluString(), 'data' => $data];

        DB::afterCommit(fn () => rescue(function () use ($event, $payload, $sponsorId) {
            // Jamais vers un webhook dont la clé est révoquée, même réactivé : le partenaire est parti (revue des écrans).
            $targets = Webhook::where('enabled', true)->whereJsonContains('events', $event)
                ->whereDoesntHave('apiKey', fn (Builder $key) => $key->whereNotNull('revoked_at'))
                // Revue fonctionnelle du 12 décembre : le partenaire d'un sponsor ne voit pas les lots des autres sponsors.
                ->when(in_array($event, self::SPONSOR_SCOPED, true), fn (Builder $query) => $query->whereDoesntHave('apiKey', fn (Builder $key) => $key
                    ->whereNotNull('sponsor_id')->when($sponsorId, fn (Builder $key) => $key->where('sponsor_id', '!=', $sponsorId))))
                ->pluck('id');

            foreach ($targets as $id) {
                $delivery = (new WebhookDelivery)->forceFill(['webhook_id' => $id, 'event' => $event, 'payload' => $payload, 'next_attempt_at' => now()]);
                $delivery->save();

                DeliverWebhook::dispatch($delivery->id);
            }
        }));
    }

    /**
     * Balayage : remet en file les envois en attente dont la tâche s'est perdue (file vidée, processus tué).
     * Ne sont pas repris : un envoi livré ou abandonné, ni celui d'un webhook désactivé ou d'une clé révoquée.
     * Si la tâche d'origine n'était que retardée, elle ne double rien : DeliverWebhook ne laisse qu'une tâche
     * prendre une tentative.
     *
     * @return int Le nombre d'envois remis en file
     */
    public function requeueStale(): int
    {
        $limit = now()->subSeconds(self::STALE_AFTER);
        $requeued = 0;

        // ponytail: lecture sans index sur next_attempt_at (table purgée à 90 jours) ; index partiel si elle grossit.
        $late = WebhookDelivery::where('next_attempt_at', '<', $limit)
            ->whereHas('webhook', fn (Builder $webhook) => $webhook->where('enabled', true)
                ->whereDoesntHave('apiKey', fn (Builder $key) => $key->whereNotNull('revoked_at')))
            ->pluck('id');

        foreach ($late as $id) {
            // Sous condition : une tâche qui vient de prendre l'envoi garde la main. L'heure remise à maintenant
            // évite de le remettre en file à chaque passage tant que la file est arrêtée : une fois par STALE_AFTER.
            if (WebhookDelivery::whereKey($id)->where('next_attempt_at', '<', $limit)->update(['next_attempt_at' => now()]) === 1) {
                DeliverWebhook::dispatch($id);
                $requeued++;
            }
        }

        return $requeued;
    }
}
