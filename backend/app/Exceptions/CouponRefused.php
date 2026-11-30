<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Un coupon ne peut pas être utilisé. 403 : phone_unverified, scan_required. 409 : exhausted, expired, suspended,
 * already_used. La raison part dans « details.reason » (ApiExceptionRenderer) : la PWA choisit son message d'après elle.
 */
class CouponRefused extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $reason)
    {
        parent::__construct("Coupon refusé : {$reason}");
    }
}
