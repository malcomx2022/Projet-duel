<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\ApiRequestLog;

/** Journal des appels : lecture seule, réservée au rôle admin. */
class ApiRequestLogPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function view(AdminUser $user, ApiRequestLog $log): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function create(AdminUser $user): bool
    {
        return false;
    }

    public function update(AdminUser $user, ApiRequestLog $log): bool
    {
        return false;
    }

    public function delete(AdminUser $user, ApiRequestLog $log): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
