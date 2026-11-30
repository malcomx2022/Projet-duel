<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ScanQrRequest;
use App\Services\Merchants;
use Illuminate\Http\JsonResponse;

class QrController extends Controller
{
    /** POST /qr/{code}/scan : le joueur est chez le commerçant. Rend le commerce et ses coupons en cours. */
    public function __invoke(ScanQrRequest $request, string $code, Merchants $merchants): JsonResponse
    {
        $merchant = $merchants->scan($request->user(), $code, $request->validated('token'));

        return response()->json(['data' => [
            'merchant' => ['name' => $merchant->name, 'city' => $merchant->city, 'featured' => $merchant->tier === 'featured'],
            // Les coupons arrivent au groupe D du lot 8 : la liste est vide d'ici là.
            'coupons' => [],
        ]]);
    }
}
