<?php

namespace App\Policies;

use App\Models\AdminUser;
use App\Models\Sponsor;

/** Module « Sponsors » : ouvert au commercial et à l'administrateur (AdminRole::allows). Aucun sponsor ne se supprime. */
class SponsorPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('sponsors');
    }

    public function view(AdminUser $user, Sponsor $sponsor): bool
    {
        return $user->role->allows('sponsors');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('sponsors');
    }

    public function update(AdminUser $user, Sponsor $sponsor): bool
    {
        return $user->role->allows('sponsors');
    }

    public function sign(AdminUser $user, Sponsor $sponsor): bool
    {
        return $user->role->allows('sponsors') && $sponsor->status === 'prospect';
    }

    public function markPaid(AdminUser $user, Sponsor $sponsor): bool
    {
        return $user->role->allows('sponsors') && $sponsor->status === 'signed';
    }

    public function delete(AdminUser $user, Sponsor $sponsor): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
