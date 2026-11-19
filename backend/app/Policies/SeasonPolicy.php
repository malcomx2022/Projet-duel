<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\Season;

/**
 * Module « Saisons » : ouvert au commercial et à l'administrateur (AdminRole::allows).
 * Activer et clore touchent tous les joueurs : l'administrateur seul. Aucune saison ne se supprime.
 */
class SeasonPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('seasons');
    }

    public function view(AdminUser $user, Season $season): bool
    {
        return $user->role->allows('seasons');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('seasons');
    }

    // Une saison terminée ne bouge plus : son classement est figé. Une saison active pilote le tirage des
    // questions par son événement : comme l'activer ou la clore, la modifier revient à l'administrateur.
    public function update(AdminUser $user, Season $season): bool
    {
        return match ($season->status) {
            'closed' => false,
            'active' => $user->role === AdminRole::Admin,
            default => $user->role->allows('seasons'),
        };
    }

    public function schedule(AdminUser $user, Season $season): bool
    {
        return $user->role->allows('seasons') && $season->status === 'draft';
    }

    public function activate(AdminUser $user, Season $season): bool
    {
        return $user->role === AdminRole::Admin && $season->status === 'scheduled';
    }

    public function close(AdminUser $user, Season $season): bool
    {
        return $user->role === AdminRole::Admin && $season->status === 'active';
    }

    public function delete(AdminUser $user, Season $season): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
