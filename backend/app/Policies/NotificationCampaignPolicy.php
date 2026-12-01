<?php

namespace App\Policies;

use App\Models\AdminUser;
use App\Models\NotificationCampaign;

/**
 * Module « Notifications » : commercial et administrateur (AdminRole::allows).
 * Une campagne envoyée ne se modifie plus et ne se supprime pas.
 */
class NotificationCampaignPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('notifications');
    }

    public function view(AdminUser $user, NotificationCampaign $campaign): bool
    {
        return $user->role->allows('notifications');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('notifications');
    }

    public function update(AdminUser $user, NotificationCampaign $campaign): bool
    {
        return $user->role->allows('notifications') && $campaign->status !== 'sent';
    }

    /** « Programmer » : d'un brouillon. */
    public function schedule(AdminUser $user, NotificationCampaign $campaign): bool
    {
        return $user->role->allows('notifications') && $campaign->status === 'draft';
    }

    /** « Envoyer maintenant » : d'une campagne programmée, comme la démo. */
    public function send(AdminUser $user, NotificationCampaign $campaign): bool
    {
        return $user->role->allows('notifications') && $campaign->status === 'scheduled';
    }

    public function delete(AdminUser $user, NotificationCampaign $campaign): bool
    {
        return $user->role->allows('notifications') && $campaign->status !== 'sent';
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
