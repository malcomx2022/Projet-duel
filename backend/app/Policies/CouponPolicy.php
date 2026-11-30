<?php

namespace App\Policies;

use App\Models\AdminUser;
use App\Models\Coupon;

/** Coupons : commercial et administrateur (AdminRole::allows). Un coupon déjà utilisé ne se supprime pas. */
class CouponPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return $user->role->allows('coupons');
    }

    public function view(AdminUser $user, Coupon $coupon): bool
    {
        return $user->role->allows('coupons');
    }

    public function create(AdminUser $user): bool
    {
        return $user->role->allows('coupons');
    }

    /** Modifier, suspendre, réactiver. */
    public function update(AdminUser $user, Coupon $coupon): bool
    {
        return $user->role->allows('coupons');
    }

    public function delete(AdminUser $user, Coupon $coupon): bool
    {
        return $user->role->allows('coupons') && ! $coupon->redemptions()->exists();
    }

    public function deleteAny(AdminUser $user): bool
    {
        return false;
    }
}
