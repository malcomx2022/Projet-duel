<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\ApiEndpointSetting;

/** Points d'accès : rôle admin seul. Les lignes viennent de « api:sync-endpoints » : ni création, ni suppression. */
class ApiEndpointSettingPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function view(AdminUser $user, ApiEndpointSetting $setting): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function create(AdminUser $user): bool
    {
        return false;
    }

    /** Régler le rôle et la limite, activer, désactiver. */
    public function update(AdminUser $user, ApiEndpointSetting $setting): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function delete(AdminUser $user, ApiEndpointSetting $setting): bool
    {
        return false;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
