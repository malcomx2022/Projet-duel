<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    /** Ouvre un paiement : 201, ou 200 quand la même clé d'idempotence rejoue la même demande. */
    public function store(StorePaymentRequest $request, Payments $payments): JsonResponse
    {
        [$payment, $created] = $payments->start(
            $request->user(),
            $request->validated('product'),
            $request->validated('idempotency_key'),
        );

        return response()->json(['data' => (new PaymentResource($payment))->resolve($request)], $created ? 201 : 200);
    }

    /** Où en est le paiement, pour le retour de la page de l'agrégateur. Réservé au payeur. */
    public function show(Request $request, Payment $payment, Payments $payments): JsonResponse
    {
        abort_unless($payment->player_id === $request->user()->id, 404);

        return response()->json(['data' => (new PaymentResource($payments->refresh($payment)))->resolve($request)]);
    }
}
