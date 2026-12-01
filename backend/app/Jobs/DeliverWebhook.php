<?php

namespace App\Jobs;

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Rules\PublicHttpsUrl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Une tentative d'envoi d'un événement à un webhook (lot 7) : signe, envoie, puis clôt ou replanifie.
 * Cinq tentatives au plus ; vingt envois abandonnés de suite désactivent le webhook. Seul le code reçu est gardé.
 */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    /** Secondes d'attente avant les tentatives 2 à 5 : 5 min, 30 min, 4 h, 19 h. */
    public const RETRY_AFTER = [300, 1800, 14400, 68400];

    public const MAX_CONSECUTIVE_FAILURES = 20;

    /** Secondes pendant lesquelles une tâche garde la tentative qu'elle a prise : bien plus que les 5 secondes d'un envoi. */
    public const CLAIM_SECONDS = 120;

    /** Les reprises sont les nôtres, comptées en base : la file ne rejoue rien d'elle-même. */
    public int $tries = 1;

    public function __construct(public string $deliveryId) {}

    public function handle(): void
    {
        // Une seule tâche prend la tentative, et pas avant son heure : l'heure repoussée sert de verrou. Une tâche
        // en double (envoi remis en file par le balayage, puis tâche d'origine retrouvée) ne prend rien et n'envoie
        // rien ; de même si l'envoi est déjà livré, abandonné ou purgé. Si le processus meurt pendant l'envoi,
        // le balayage (Webhooks::requeueStale) le reprend.
        $taken = WebhookDelivery::whereKey($this->deliveryId)->where('next_attempt_at', '<=', now())
            ->update(['next_attempt_at' => now()->addSeconds(self::CLAIM_SECONDS)]);

        if ($taken === 0) {
            return;
        }

        $delivery = WebhookDelivery::with('webhook')->findOrFail($this->deliveryId);
        $webhook = $delivery->webhook;

        // Désactivé depuis la mise en file : l'envoi s'arrête là, sans compter d'échec.
        if (! $webhook->enabled) {
            $delivery->forceFill(['next_attempt_at' => null])->save();

            return;
        }

        $status = $this->send($webhook, $delivery);
        $delivered = $status !== null && $status >= 200 && $status < 300;
        $attempt = $delivery->attempt + 1;
        $retryIn = $delivered ? null : (self::RETRY_AFTER[$attempt - 1] ?? null);

        $delivery->forceFill([
            'attempt' => $attempt,
            'status_code' => $status,
            'delivered_at' => $delivered ? now() : null,
            'next_attempt_at' => $retryIn === null ? null : now()->addSeconds($retryIn),
        ])->save();

        if ($delivered) {
            $webhook->forceFill(['consecutive_failures' => 0, 'last_delivery_at' => now()])->save();

            return;
        }

        // Un échec ne compte qu'à l'abandon de l'envoi : une panne d'une minute, reprise ensuite, ne coupe rien.
        // ponytail: compteur relu puis écrit sans verrou ; deux abandons simultanés peuvent n'en compter qu'un.
        $failures = $webhook->consecutive_failures + ($retryIn === null ? 1 : 0);
        $webhook->forceFill(['consecutive_failures' => $failures, 'last_delivery_at' => now()]
            + ($failures >= self::MAX_CONSECUTIVE_FAILURES ? ['enabled' => false, 'disabled_reason' => 'failures'] : []))->save();

        if ($retryIn !== null && $webhook->enabled) {
            self::dispatch($delivery->id)->delay($retryIn);
        } elseif ($retryIn !== null) {
            $delivery->forceFill(['next_attempt_at' => null])->save();
        }
    }

    /** @return int|null Le code reçu ; nul sans réponse en 5 secondes, ou si l'adresse n'est plus publique */
    public function send(Webhook $webhook, WebhookDelivery $delivery): ?int
    {
        // Rejoué à chaque envoi : un nom peut changer d'adresse après la déclaration.
        $addresses = PublicHttpsUrl::addresses($webhook->url);
        if ($addresses === []) {
            return null;
        }

        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $at = now()->timestamp;
        $host = trim((string) parse_url($webhook->url, PHP_URL_HOST), '[]');
        $port = parse_url($webhook->url, PHP_URL_PORT) ?? 443;
        // La connexion va aux adresses qui viennent d'être jugées, pas à une seconde résolution du nom.
        $pinned = implode(',', array_map(fn (string $ip) => str_contains($ip, ':') ? "[{$ip}]" : $ip, $addresses));

        try {
            return Http::timeout(5)
                ->withoutRedirecting()
                // « stream » : seul le code est lu, un corps énorme ne remplit pas la mémoire.
                ->withOptions(['stream' => true, 'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$pinned}"]]])
                ->withHeaders([
                    'X-DuelBenin-Event' => $delivery->event,
                    'X-DuelBenin-Delivery' => $delivery->id,
                    'X-DuelBenin-Signature' => "t={$at},v1=".hash_hmac('sha256', "{$at}.{$body}", $webhook->secret),
                ])
                ->withBody($body, 'application/json')
                ->post($webhook->url)
                ->status();
        } catch (Throwable) {
            return null; // pas de réponse : un échec comme un autre, la raison ne se garde pas
        }
    }
}
