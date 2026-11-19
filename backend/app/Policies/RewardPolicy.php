<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\Reward;

/** Module « Lots » : ouvert au commercial et à l'administrateur (AdminRole::allows). Aucun lot ne se supprime. */
class RewardPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('rewards');
    }

    public function view(AdminUser $user, Reward $reward): bool
    {
        return $user->role->allows('rewards');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('rewards');
    }

    // Une fois attribué, le lot ne change plus de saison ni de condition : la règle qui l'a donné doit rester lisible.
    public function update(AdminUser $user, Reward $reward): bool
    {
        return $user->role->allows('rewards') && $reward->status === 'to_assign';
    }

    public function assign(AdminUser $user, Reward $reward): bool
    {
        return $user->role->allows('rewards') && $reward->status === 'to_assign';
    }

    // Reprendre un lot à son gagnant : l'administrateur seul, et seulement tant que le lot n'est pas remis.
    public function unassign(AdminUser $user, Reward $reward): bool
    {
        return $user->role === AdminRole::Admin && $reward->status === 'assigned';
    }

    public function deliver(AdminUser $user, Reward $reward): bool
    {
        return $user->role->allows('rewards') && $reward->status === 'assigned';
    }

    public function delete(AdminUser $user, Reward $reward): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
