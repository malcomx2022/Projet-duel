<?php

return [

    // Pilote d'envoi des SMS : « log », « textbee », « twilio » ou « infobip ». Changer de fournisseur, c'est
    // changer SMS_DRIVER et poser ses identifiants dans l'environnement du serveur, jamais dans le dépôt.
    // « log » écrit le message dans le journal de l'application : développement et tests seulement, refusé en production.
    'driver' => env('SMS_DRIVER', 'log'),

    // textbee.dev : un téléphone Android sert de passerelle, avec sa propre carte SIM.
    'textbee' => [
        'base_url' => env('TEXTBEE_BASE_URL', 'https://api.textbee.dev/api/v1'),
        'api_key' => env('TEXTBEE_API_KEY', ''),
        // Vide : textbee prend l'appareil par défaut du compte.
        'device_id' => env('TEXTBEE_DEVICE_ID', ''),
        // Secret de signature du webhook MESSAGE_FAILED, 20 caractères au moins : openssl rand -hex 32.
        'webhook_secret' => env('TEXTBEE_WEBHOOK_SECRET', ''),
    ],

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID', ''),
        'auth_token' => env('TWILIO_AUTH_TOKEN', ''),
        // Numéro ou nom d'expéditeur validé chez Twilio.
        'from' => env('TWILIO_FROM', ''),
    ],

    'infobip' => [
        // L'adresse propre au compte, donnée dans le tableau de bord d'Infobip (https://xxxxx.api.infobip.com).
        'base_url' => env('INFOBIP_BASE_URL', ''),
        'api_key' => env('INFOBIP_API_KEY', ''),
        'from' => env('INFOBIP_FROM', ''),
    ],

];
