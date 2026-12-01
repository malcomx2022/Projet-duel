<?php

namespace App\Push;

use App\Models\PushSubscription;
use GuzzleHttp\Client;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use RuntimeException;

/**
 * Web Push par minishlink/web-push : charge chiffrée pour l'appareil (RFC 8291), requête signée par les clés VAPID
 * de l'environnement (config/push.php). Sans clés, le constructeur de la bibliothèque refuse : une campagne push
 * est arrêtée avant, dans Notifications::send.
 */
class WebPushSender implements PushSender
{
    /** Une notification de campagne non remise au bout d'un jour ne l'est plus : le plafond est quotidien. */
    private const TTL = 86400;

    private ?WebPush $webPush = null;

    /**
     * @param  ClientInterface|null  $client  Remplacé dans les tests ; sinon Guzzle, sans redirection suivie, et
     *                                        5 s par appel : dix appareils (push.max_per_player) tiennent sous les 60 s de Horizon
     */
    public function __construct(private ?ClientInterface $client = null) {}

    public function send(PushSubscription $subscription, string $payload): bool
    {
        // L'adresse vient du client : elle a été bornée aux services de push connus à l'abonnement
        // (StorePushSubscriptionRequest), et une redirection vers un autre hôte n'est pas suivie.
        $this->webPush ??= new WebPush(
            ['VAPID' => [
                'subject' => (string) config('push.vapid.subject'),
                'publicKey' => (string) config('push.vapid.public_key'),
                'privateKey' => (string) config('push.vapid.private_key'),
            ]],
            ['TTL' => self::TTL],
            $this->client ?? new Client(['allow_redirects' => false, 'connect_timeout' => 5, 'timeout' => 5]),
        );

        $report = $this->webPush->sendOneNotification(new Subscription(
            $subscription->endpoint, $subscription->p256dh, $subscription->auth, 'aes128gcm',
        ), $payload);

        if ($report->isSuccess()) {
            return true;
        }
        if ($report->isSubscriptionExpired()) {
            return false;
        }

        // Le statut seul : le motif de la bibliothèque peut porter l'adresse de l'appareil, qui n'a rien à faire au journal.
        throw new RuntimeException('Notification refusée par le service de push ('.($report->getResponse()?->getStatusCode() ?? 'injoignable').').');
    }
}
