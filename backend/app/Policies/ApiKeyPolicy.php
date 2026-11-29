<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\ApiKey;

/** Clés d'API : rôle admin seul. Une clé ne se supprime pas, elle se révoque ; révoquée, elle ne se touche plus. */
class ApiKeyPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function view(AdminUser $user, ApiKey $key): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function create(AdminUser $user): bool
    {
        return $user->role === AdminRole::Admin;
    }

    /** Modifier, régénérer, révoquer. */
    public function update(AdminUser $user, ApiKey $key): bool
    {
        return $user->role === AdminRole::Admin && ! $key->isRevoked();
    }

    public function delete(AdminUser $user, ApiKey $key): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
