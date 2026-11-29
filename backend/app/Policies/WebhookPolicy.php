<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\Webhook;

/** Webhooks sortants : rôle admin seul, pour tout. */
class WebhookPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function view(AdminUser $user, Webhook $webhook): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function create(AdminUser $user): bool
    {
        return $user->role === AdminRole::Admin;
    }

    /** Modifier, tester, activer, désactiver. */
    public function update(AdminUser $user, Webhook $webhook): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function delete(AdminUser $user, Webhook $webhook): bool
    {
        return $user->role === AdminRole::Admin;
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
