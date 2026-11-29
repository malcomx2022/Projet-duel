<?php

namespace App\Policies;

use App\Models\AdminUser;
use App\Models\Trail;

/** Module « Parcours » : ouvert au commercial et à l'administrateur (AdminRole::allows). Aucun parcours ne se supprime. */
class TrailPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('trails');
    }

    public function view(AdminUser $user, Trail $trail): bool
    {
        return $user->role->allows('trails');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('trails');
    }

    public function update(AdminUser $user, Trail $trail): bool
    {
        return $user->role->allows('trails');
    }

    public function publish(AdminUser $user, Trail $trail): bool
    {
        return $user->role->allows('trails') && $trail->status === Trail::DRAFT;
    }

    public function unpublish(AdminUser $user, Trail $trail): bool
    {
        return $user->role->allows('trails') && $trail->status === Trail::PUBLISHED;
    }

    public function delete(AdminUser $user, Trail $trail): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
