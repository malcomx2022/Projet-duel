<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\Webhook;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Webhooks sortants. L'envoi des événements arrive au groupe E du lot 7. */
class Webhooks
{
    public const MAX_PER_KEY = 10;

    /**
     * Webhook déclaré par un partenaire : il naît désactivé, un administrateur le relit et l'active.
     *
     * @param  list<string>  $events
     * @return array{0: Webhook, 1: string} le webhook, et son secret de signature à rendre une seule fois
     *
     * @throws ConflictHttpException La clé a déjà ses dix webhooks
     */
    public function register(ApiKey $key, string $url, array $events): array
    {
        // ponytail: compte sans verrou, deux déclarations au même instant peuvent passer à onze ; verrouiller la clé si cela compte.
        if ($key->webhooks()->count() >= self::MAX_PER_KEY) {
            throw new ConflictHttpException;
        }

        $secret = 'whsec_'.Str::random(40);
        $webhook = new Webhook(['url' => $url, 'events' => array_values($events), 'enabled' => false, 'api_key_id' => $key->id]);
        $webhook->secret = $secret;
        $webhook->save();

        return [$webhook, $secret];
    }
}
