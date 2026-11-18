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
    'groups' => [
        'technical' => 'Technique',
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
        'suspend' => 'Suspendre',
        'suspend_confirm' => 'Ce membre sera déconnecté et ne pourra plus entrer.',
        'activated' => 'Compte activé',
        'temporary_password' => 'Mot de passe provisoire, affiché une seule fois : :password. Le membre le change dans son profil et active la double authentification à la première connexion.',
        'suspended' => 'Compte suspendu',
    ],
];
