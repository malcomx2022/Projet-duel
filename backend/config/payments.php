<?php

return [

    // Agrégateur de paiement. « fake » simule l'agrégateur en mémoire : tests et développement seulement,
    // il est refusé en production, et ses transactions ne vivent que dans un processus : il ne sert pas à essayer
    // le jeu à la main. « fedapay » passe par la bibliothèque officielle.
    'driver' => env('PAYMENT_DRIVER', 'fake'),

    // Clés de FedaPay : dans l'environnement du serveur, jamais dans le dépôt. Bac à sable seulement pour l'instant.
    'fedapay' => [
        'secret_key' => env('FEDAPAY_SECRET_KEY', ''),
        'webhook_secret' => env('FEDAPAY_WEBHOOK_SECRET', ''),
        'environment' => env('FEDAPAY_ENVIRONMENT', 'sandbox'),
    ],

    // Catalogue : ce qu'un joueur peut payer. Le montant est lu ici, jamais dans la requête du client.
    // « production » à false : l'article est refusé en production.
    // Le lot 5 ne vend rien : un seul article d'essai. Les parcours s'ajoutent au lot 6.
    'products' => [
        'test_item' => ['amount' => 100, 'currency' => 'XOF', 'production' => false],
    ],

];
