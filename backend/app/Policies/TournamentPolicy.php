<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\Tournament;

/**
 * Module « Tournois » : ouvert au commercial et à l'administrateur (AdminRole::allows).
 * Lancer et clore à la main sont des secours de la tâche planifiée, réservés à l'administrateur, comme
 * activer et clore une saison. Un tournoi ouvert ne se modifie plus ; un tournoi qui a des inscrits ne se supprime pas.
 */
class TournamentPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('tournaments');
    }

    public function view(AdminUser $user, Tournament $tournament): bool
    {
        return $user->role->allows('tournaments');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('tournaments');
    }

    public function update(AdminUser $user, Tournament $tournament): bool
    {
        return $user->role->allows('tournaments') && $tournament->status === 'scheduled';
    }

    public function open(AdminUser $user, Tournament $tournament): bool
    {
        return $user->role === AdminRole::Admin && $tournament->status === 'scheduled';
    }

    public function close(AdminUser $user, Tournament $tournament): bool
    {
        return $user->role === AdminRole::Admin && $tournament->status === 'live';
    }

    public function delete(AdminUser $user, Tournament $tournament): bool
    {
        return $user->role->allows('tournaments') && $tournament->status === 'scheduled' && ! $tournament->entries()->exists();
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
