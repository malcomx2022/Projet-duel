<?php

// Sauvegarde de la base (commande backup:run, module « État du système »).
// Les fichiers vont sur le disque « backups » de config/filesystems.php.
return [

    // Durée de conservation, sur le serveur comme sur la copie extérieure.
    'keep_days' => 30,

    // Disque de la copie hors du serveur (« s3 », avec les variables AWS_*). Vide : pas de copie,
    // et le module « État du système » le signale.
    'offsite_disk' => env('BACKUP_OFFSITE_DISK'),

    // Au-delà, la dernière sauvegarde est jugée trop ancienne : la quotidienne a manqué.
    'stale_hours' => 26,

    // Au-delà, la file d'attente est jugée engorgée.
    'queue_warning' => 1000,
];
