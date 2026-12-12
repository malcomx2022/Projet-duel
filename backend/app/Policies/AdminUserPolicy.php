<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Models\AdminUser;

/** Module « Équipe et rôles » : réservé au rôle admin. Aucun compte ne se supprime, il se suspend. */
class AdminUserPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function view(AdminUser $user, AdminUser $member): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function create(AdminUser $user): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function update(AdminUser $user, AdminUser $member): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function activate(AdminUser $user, AdminUser $member): bool
    {
        return $user->role === AdminRole::Admin && $member->status !== AdminStatus::Active;
    }

    // On ne se suspend pas soi-même : le panneau garderait sinon un compte admin de moins sans retour possible.
    public function suspend(AdminUser $user, AdminUser $member): bool
    {
        return $user->role === AdminRole::Admin && $member->status === AdminStatus::Active && $member->isNot($user);
    }

    // Pour soi-même, le profil suffit ; et un administrateur ne se coupe pas l'accès par erreur.
    public function resetAccess(AdminUser $user, AdminUser $member): bool
    {
        return $user->role === AdminRole::Admin && $member->status === AdminStatus::Active && $member->isNot($user);
    }

    public function delete(AdminUser $user, AdminUser $member): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
