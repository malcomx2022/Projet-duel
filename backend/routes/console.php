<?php

use Illuminate\Support\Facades\Schedule;

// Tâches planifiées. Elles ne tournent que si « php artisan schedule:run » est appelé chaque minute
// (conteneur des tâches planifiées, groupe E du lot 4).

// Toutes les quinze minutes plutôt qu'une fois à minuit : le passage de 00 h 00 à Cotonou active la saison
// du jour, et les suivants rattrapent un serveur qui aurait été arrêté à ce moment-là.
Schedule::command('seasons:activate-due')->everyFifteenMinutes()->withoutOverlapping();

// Sauvegarde de la base chaque nuit à 3 h, heure de Cotonou : l'heure la plus creuse du jeu.
Schedule::command('backup:run')->dailyAt('03:00')->timezone(config('duel.timezone'))->withoutOverlapping();

// Paiements restés en attente (lot 5) : relus chez l'agrégateur, puis abandonnés passé le délai des réglages.
Schedule::command('payments:expire')->everyFiveMinutes()->withoutOverlapping();
