<?php

return [

    // Villes proposées au joueur : celles de demo/jeu/index.html (décision du 18 novembre 2026).
    // Le pays du joueur et la ligue (home ou diaspora) se déduisent de la ville.
    'cities' => [
        'Cotonou' => ['country' => 'BJ', 'kind' => 'home'],
        'Ouidah' => ['country' => 'BJ', 'kind' => 'home'],
        'Porto-Novo' => ['country' => 'BJ', 'kind' => 'home'],
        'Abomey-Calavi' => ['country' => 'BJ', 'kind' => 'home'],
        'Abomey' => ['country' => 'BJ', 'kind' => 'home'],
        'Parakou' => ['country' => 'BJ', 'kind' => 'home'],
        'Lagos' => ['country' => 'NG', 'kind' => 'diaspora'],
        'Abidjan' => ['country' => 'CI', 'kind' => 'diaspora'],
        'Paris' => ['country' => 'FR', 'kind' => 'diaspora'],
        'Montréal' => ['country' => 'CA', 'kind' => 'diaspora'],
    ],

    // Adresse publique de la PWA, pour le lien de défi.
    'frontend_url' => env('DUEL_FRONTEND_URL', 'http://localhost:5173'),

    // Édition du jeu : seules les questions de ce pays sont tirées. Les éditions pays (Duel Togo…) le changeront.
    'country' => 'BJ',

    // Les jours du jeu (validité d'une question, défi du jour) se comptent à l'heure de Cotonou.
    'timezone' => 'Africa/Porto-Novo',

    'locales' => ['fr', 'en'],

    // Thèmes des questions, ceux de demo/admin/index.html. Libellés dans lang/fr/admin.php (themes).
    'themes' => ['heritage', 'history', 'public_rites', 'languages', 'gastronomy', 'music_arts', 'geography'],

    // Événements d'une question ou d'une saison, ceux de demo/admin/index.html. Sans événement : « Permanent ».
    // Libellés dans lang/fr/admin.php (events).
    // Les quatre derniers : saisons 2027 sans fête attitrée (docs/contexte-projet.md, « Saisons 2027 »).
    'events' => ['vodun_days', 'masks_festival', 'gaani', 'national_day', 'nonvitcha', 'kingdoms', 'languages_proverbs', 'back_to_school', 'music_diaspora'],

    // Signalements de questions par joueur et par jour.
    'reports_per_day' => (int) env('DUEL_REPORTS_PER_DAY', 5),

    // Requêtes par joueur et par minute sur les routes du jeu. Large : le suivi d'un duel en fait une toutes
    // les deux secondes ; la limite arrête un script, pas un joueur.
    'requests_per_minute' => (int) env('DUEL_REQUESTS_PER_MINUTE', 240),

    // Créations de comptes par adresse IP et par heure. Large exprès : un opérateur mobile fait sortir des milliers
    // de joueurs par la même adresse, et un lien de défi partagé sur WhatsApp en amène beaucoup d'un coup
    // (revue du 9 décembre ; 30 auparavant). La limite arrête un script qui crée des comptes à la chaîne.
    'player_creation_per_hour' => (int) env('DUEL_PLAYER_CREATION_PER_HOUR', 300),

    // Jours de conservation du journal des appels des partenaires et des envois des webhooks (lot 7).
    'api_log_keep_days' => 90,

];
