<?php

return [

    // Agrégateur de paiement. « fake » simule l'agrégateur en mémoire : tests et développement seulement,
    // il est refusé en production. « fedapay » arrive au groupe B du lot 5 ; ses clés viendront de
    // l'environnement du serveur, jamais du dépôt.
    'driver' => env('PAYMENT_DRIVER', 'fake'),

    // Catalogue : ce qu'un joueur peut payer. Le montant est lu ici, jamais dans la requête du client.
    // « production » à false : l'article est refusé en production.
    // Le lot 5 ne vend rien : un seul article d'essai. Les parcours s'ajoutent au lot 6.
    'products' => [
        'test_item' => ['amount' => 100, 'currency' => 'XOF', 'production' => false],
    ],

];
