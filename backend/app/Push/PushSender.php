<?php

namespace App\Push;

use App\Models\PushSubscription;

/** Envoi d'une notification du navigateur. Deux mises en œuvre : Web Push en vrai, une liste en mémoire dans les tests. */
interface PushSender
{
    /**
     * @param  string  $payload  Le JSON lu par le service worker de la PWA (frontend/public/push-sw.js)
     * @return bool Faux si l'abonnement n'existe plus (404 ou 410 du service de push) : il est à supprimer
     *
     * @throws \RuntimeException Tout autre refus, ou service injoignable : l'envoi peut être retenté
     */
    public function send(PushSubscription $subscription, string $payload): bool;
}
