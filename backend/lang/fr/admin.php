<?php

// Libellés de l'administration, repris de demo/admin/index.html.
return [
    'roles' => [
        'admin' => 'Administrateur',
        'validator' => 'Valideur culturel',
        'sales' => 'Commercial',
        'support' => 'Support',
    ],
    'statuses' => [
        'invited' => 'Invité',
        'active' => 'Actif',
        'suspended' => 'Suspendu',
    ],
    // Thèmes des questions : codes de config/duel.php, libellés de la démo.
    'themes' => [
        'heritage' => 'Patrimoine',
        'history' => 'Histoire',
        'public_rites' => 'Rites publics',
        'languages' => 'Langues',
        'gastronomy' => 'Gastronomie',
        'music_arts' => 'Musique et arts',
        'geography' => 'Géographie',
    ],
    'groups' => [
        'steering' => 'Pilotage',
        'technical' => 'Technique',
    ],
    'audit' => [
        'label' => 'Journal',
        'description' => "Trace de toutes les actions faites dans l'administration, de la plus récente à la plus ancienne.",
        'date' => 'Date',
        'actor' => 'Auteur',
        'action' => 'Action',
        'system' => 'Système',
        // Le code d'action « admin_user.updated » se lit actions.admin_user.updated : un niveau par point.
        'actions' => [
            'admin_user' => [
                'created' => "Membre de l'équipe créé",
                'updated' => "Membre de l'équipe modifié",
                'deleted' => "Membre de l'équipe supprimé",
            ],
            'question' => [
                'imported' => 'Questions importées',
                'suspended' => 'Question remise à valider après signalements',
            ],
            'player' => [
                'staff_changed' => "Compte de l'équipe marqué ou démarqué",
            ],
            'setting' => [
                'created' => 'Réglage créé',
                'updated' => 'Réglage modifié',
                'deleted' => 'Réglage supprimé',
            ],
        ],
    ],
    'settings' => [
        'label' => 'Réglages',
        'description' => 'Règles du duel, seuils de qualité, langues et maintenance. Ces valeurs pilotent le jeu sans redéploiement.',
        'save' => 'Enregistrer les réglages',
        'saved' => 'Réglages enregistrés.',
        'sections' => [
            'duel' => 'Duel',
            'quality' => 'Qualité et anti-triche',
            'locales' => 'Langues',
            'features' => 'Fonctionnalités',
            'operations' => 'Exploitation',
        ],
        'fields' => [
            'duel_questions' => 'Questions par duel',
            'duel_seconds' => 'Temps par question',
            'duel_points' => 'Points par bonne réponse',
            'duel_bonus_max' => 'Bonus de rapidité maximal',
            'quality_rate_high' => 'Retrait si réussite supérieure à',
            'quality_rate_low' => 'Retrait si réussite inférieure à',
            'duel_min_ms' => 'Réponse ignorée pour le bonus sous',
            'notifications_per_day' => 'Notifications par joueur',
            'fr' => 'Français',
            'en' => 'Anglais',
            'features_trails' => 'Parcours payants',
            'features_purchases' => 'Achats dans le jeu',
            'features_tournaments' => 'Tournois en direct',
            'features_whatsapp_bot' => 'Robot de défi WhatsApp',
            'maintenance' => "Mode maintenance : le jeu affiche un message d'attente",
        ],
        'units' => [
            'questions' => 'questions',
            'seconds' => 'secondes',
            'points' => 'points',
            'percent' => '%',
            'milliseconds' => 'millisecondes',
            'per_day' => 'par jour',
        ],
        'help' => [
            'locales' => 'Les questions sans traduction restent masquées dans la langue concernée.',
            'features' => 'Une fonctionnalité désactivée disparaît du jeu sans redéploiement.',
        ],
    ],
    'team' => [
        'label' => 'Équipe et rôles',
        'member' => 'membre',
        'description' => "Comptes de l'équipe. Le rôle décide des modules visibles.",
        'invite' => 'Inviter un membre',
        'name' => 'Nom',
        'role' => 'Rôle',
        'email' => 'Adresse',
        'email_field' => 'Adresse électronique',
        'status' => 'Statut',
        'activate' => 'Activer',
        'reactivate' => 'Réactiver',
        'own_role' => 'Vous ne pouvez pas changer votre propre rôle.',
        'suspend' => 'Suspendre',
        'suspend_confirm' => 'Ce membre sera déconnecté et ne pourra plus entrer.',
        'activated' => 'Compte activé',
        'temporary_password' => 'Mot de passe provisoire, affiché une seule fois : :password. Le membre le change dans son profil et active la double authentification à la première connexion.',
        'suspended' => 'Compte suspendu',
    ],
];
