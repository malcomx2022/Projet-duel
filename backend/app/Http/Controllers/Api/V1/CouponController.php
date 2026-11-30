<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Coupons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    /** POST /coupons/{code}/redeem : 201 à la première utilisation, 200 si le même joueur rejoue la demande. */
    public function __invoke(Request $request, string $code, Coupons $coupons): JsonResponse
    {
        [$redemption, $created] = $coupons->redeem($request->user(), $code);
        $coupon = $redemption->coupon->load('translations', 'merchant');

        return response()->json(['data' => [
            'code' => $coupon->code,
            'merchant' => $coupon->merchant->name,
            'discount' => $coupon->discountIn(app()->getLocale()),
            'redeemed_at' => $redemption->created_at->utc()->toIso8601ZuluString(),
            'control' => $redemption->control_code,
        ]], $created ? 201 : 200);
    }
}
