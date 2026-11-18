<?php

use App\Models\AdminUser;

/*
 * Une seule garde à session : l'équipe, pour le panneau /admin.
 * Les joueurs n'ont pas de mot de passe : ils passent par un jeton Sanctum (auth:sanctum).
 */
return [

    'defaults' => [
        'guard' => 'admin',
        'passwords' => 'admin_users',
    ],

    'guards' => [
        'admin' => [
            'driver' => 'session',
            'provider' => 'admin_users',
        ],
    ],

    'providers' => [
        'admin_users' => [
            'driver' => 'eloquent',
            'model' => AdminUser::class,
        ],
    ],

    // Réinitialisation par courriel non livrée au lot 1 : la table password_reset_tokens n'existe pas encore.
    'passwords' => [
        'admin_users' => [
            'provider' => 'admin_users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => 10800,

];
