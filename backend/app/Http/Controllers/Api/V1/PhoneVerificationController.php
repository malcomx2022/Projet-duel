<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmPhoneCodeRequest;
use App\Http\Requests\RequestPhoneCodeRequest;
use App\Http\Resources\PlayerResource;
use App\Services\Analytics;
use App\Services\PhoneNumber;
use App\Services\PhoneVerification;
use Illuminate\Http\JsonResponse;

class PhoneVerificationController extends Controller
{
    /** Envoie un code par SMS. La réponse ne répète jamais le numéro en entier. */
    public function store(RequestPhoneCodeRequest $request, PhoneVerification $verification): JsonResponse
    {
        $phone = $verification->request($request->user(), $request->validated('phone'), $request->ip());

        return response()->json([
            'data' => ['phone' => PhoneNumber::mask($phone), 'expires_in' => PhoneVerification::MINUTES * 60],
        ], 202);
    }

    /** Vérifie le code. Si le numéro était celui d'un autre compte, le joueur le retrouve et reçoit son jeton. */
    public function confirm(ConfirmPhoneCodeRequest $request, PhoneVerification $verification, Analytics $analytics): JsonResponse
    {
        $result = $verification->confirm($request->user(), $request->validated('code'));

        $analytics->track('phone_verified', $result['player']->id, ['recovered' => $result['recovered']]);

        return response()->json([
            'data' => [
                'player' => new PlayerResource($result['player']),
                'token' => $result['token'],
                'recovered' => $result['recovered'],
            ],
        ]);
    }
}
