<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\Player;

/**
 * Module « Joueurs » : ouvert au support et à l'administrateur (AdminRole::allows). Lecture seule,
 * sauf suspendre et réactiver. Marquer un compte de l'équipe écarte des classements et des lots :
 * l'administrateur seul, comme la commande players:staff.
 */
class PlayerPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('players');
    }

    public function view(AdminUser $user, Player $player): bool
    {
        return $user->role->allows('players');
    }

    public function create(AdminUser $user): bool
    {
        return false;
    }

    public function update(AdminUser $user, Player $player): bool
    {
        return false;
    }

    public function suspend(AdminUser $user, Player $player): bool
    {
        return $user->role->allows('players') && $player->status === 'active';
    }

    public function reactivate(AdminUser $user, Player $player): bool
    {
        return $user->role->allows('players') && $player->status === 'suspended';
    }

    public function markStaff(AdminUser $user, Player $player): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function delete(AdminUser $user, Player $player): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
