<?php

return [

    // Clés VAPID de la notification du navigateur (lot 8) : dans l'environnement du serveur, jamais dans le dépôt
    // ni en base. Une paire se crée une fois (Minishlink\WebPush\VAPID::createVapidKeys()) et ne change plus :
    // la changer invalide tous les abonnements. Le sujet est une adresse « mailto: » ou « https:// » que le
    // service de push peut joindre. Sans les trois valeurs, le jeu ne propose pas la notification du navigateur.
    'vapid' => [
        'subject' => env('VAPID_SUBJECT', ''),
        'public_key' => env('VAPID_PUBLIC_KEY', ''),
        'private_key' => env('VAPID_PRIVATE_KEY', ''),
    ],

    // Les seuls hôtes vers lesquels le serveur accepte d'envoyer : l'adresse d'un abonnement vient du client,
    // et le serveur y fait une requête. Chrome et Android (FCM), Firefox, Edge, Safari. « * » : un sous-domaine.
    'hosts' => [
        'fcm.googleapis.com',
        '*.push.services.mozilla.com',
        '*.notify.windows.com',
        '*.push.apple.com',
    ],

    // Appareils gardés par joueur : au-delà, les plus anciens sont retirés. Borne le nombre de requêtes
    // qu'un seul compte peut faire partir à chaque campagne.
    'max_per_player' => 10,

];
