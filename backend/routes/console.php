<?php

use Illuminate\Support\Facades\Schedule;

// Tâches planifiées. Elles ne tournent que si « php artisan schedule:run » est appelé chaque minute
// (conteneur des tâches planifiées, groupe E du lot 4).
// Chaque verrou withoutOverlapping a une durée (en minutes) : sans elle il dure 24 h, et un processus tué au
// redéploiement du conteneur des tâches bloquerait la tâche une journée.

// Toutes les quinze minutes plutôt qu'une fois à minuit : le passage de 00 h 00 à Cotonou active la saison
// du jour, et les suivants rattrapent un serveur qui aurait été arrêté à ce moment-là.
Schedule::command('seasons:activate-due')->everyFifteenMinutes()->withoutOverlapping(10);

// Sauvegarde de la base chaque nuit à 3 h, heure de Cotonou : l'heure la plus creuse du jeu.
Schedule::command('backup:run')->dailyAt('03:00')->timezone(config('duel.timezone'))->withoutOverlapping(60);

// Paiements restés en attente (lot 5) : relus chez l'agrégateur, puis abandonnés passé le délai des réglages.
Schedule::command('payments:expire')->everyFiveMinutes()->withoutOverlapping(10);

// Journal des appels des partenaires et envois des webhooks (lot 7) : purgés après 90 jours, après la sauvegarde.
Schedule::command('model:prune')->dailyAt('03:30')->timezone(config('duel.timezone'))->withoutOverlapping(60);

// Envois de webhook restés en attente (lot 7) : une tâche perdue (file vidée, processus tué) est remise en file.
Schedule::command('webhooks:sweep')->everyFifteenMinutes()->withoutOverlapping(5);

// Tournois (lot 8) : ouverture et clôture à l'heure dite. Chaque minute : un tournoi commence à l'heure annoncée.
// Verrou de cinq minutes, pas des vingt-quatre heures par défaut : un processus tué ne bloque pas la tâche une journée.
Schedule::command('tournaments:tick')->everyMinute()->withoutOverlapping(5);

// Campagnes de notifications (lot 8) : une campagne programmée part à la minute dite.
Schedule::command('notifications:dispatch')->everyMinute()->withoutOverlapping(5);
