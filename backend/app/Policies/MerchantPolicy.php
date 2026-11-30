<?php

namespace App\Policies;

use App\Models\AdminUser;
use App\Models\Merchant;

/** Commerçants et QR : commercial et administrateur (AdminRole::allows). Un commerce déjà scanné, ou qui a des coupons, ne se supprime pas. */
class MerchantPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('merchants');
    }

    public function view(AdminUser $user, Merchant $merchant): bool
    {
        return $user->role->allows('merchants');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('merchants');
    }

    /** Modifier, activer, remplacer le jeton du QR. */
    public function update(AdminUser $user, Merchant $merchant): bool
    {
        return $user->role->allows('merchants');
    }

    public function delete(AdminUser $user, Merchant $merchant): bool
    {
        return $user->role->allows('merchants') && ! $merchant->scans()->exists() && ! $merchant->coupons()->exists();
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
