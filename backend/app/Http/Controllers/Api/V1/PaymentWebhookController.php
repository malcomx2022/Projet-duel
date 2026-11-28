<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Payments\InvalidWebhookSignature;
use App\Payments\PaymentGateway;
use App\Payments\TransactionNotFound;
use App\Services\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Confirmation de l'agrégateur. Pas de jeton : la signature fait foi. Le corps ne sert qu'à savoir quelle
 * transaction relire ; le statut appliqué est celui que l'agrégateur donne quand on l'interroge.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentGateway $gateway, Payments $payments): JsonResponse
    {
        abort_unless($provider === $gateway->name(), 404);

        try {
            $reference = $gateway->webhookReference($request->getContent(), $request->header($gateway->signatureHeader()));
        } catch (InvalidWebhookSignature) {
            abort(400);
        }

        // Lu par « État du système » : la preuve que l'agrégateur nous joint.
        Cache::forever('payments:last_webhook_at', now()->toIso8601String());

        // Transaction inconnue de nous, ou événement sans transaction : 200 quand même, sinon l'agrégateur
        // réessaie puis désactive le webhook. Une panne de l'agrégateur pendant la relecture répond 502 : il réessaiera.
        $payment = $reference === '' ? null : Payment::where('provider', $provider)->where('provider_reference', $reference)->first();
        if ($payment) {
            try {
                $payments->sync($payment);
            } catch (TransactionNotFound) {
                // L'agrégateur ne connaît plus la transaction (supprimée) : un 502 serait renvoyé sans fin,
                // jusqu'à faire désactiver le webhook. La tâche d'expiration classera le paiement.
            }
        }

        return response()->json(['data' => ['received' => true]]);
    }
}
