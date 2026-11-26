<?php

return [

    // Pilote d'envoi des SMS. « log » écrit le message dans le journal de l'application : développement et tests
    // seulement, il est refusé en production. Le pilote du fournisseur s'ajoutera ici quand il sera choisi ;
    // ses identifiants viendront de l'environnement du serveur, jamais du dépôt.
    'driver' => env('SMS_DRIVER', 'log'),

];
