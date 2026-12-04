<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Événements de textbee (https://textbee.dev/docs/webhooks, lu le 4 décembre 2026). textbee répond 200 à l'envoi
 * même quand le téléphone passerelle n'a plus de crédit : seul MESSAGE_FAILED dit qu'un SMS n'est pas parti.
 * L'équipe en est alertée comme pour le plafond global des SMS (Log::alert).
 */
class SmsWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($this->signed($request), 400);

        $event = $request->json()->all();
        $key = (string) ($event['idempotencyKey'] ?? '');

        // textbee rejoue un envoi jusqu'à 30 jours, avec la même clé : une alerte par échec.
        if (($event['webhookEvent'] ?? '') === 'MESSAGE_FAILED' && ($key === '' || Cache::add("sms:webhook:{$key}", true, now()->addDays(31)))) {
            // Ni le texte (il porte le code de vérification) ni le numéro entier.
            Log::alert('SMS non envoyé par le téléphone passerelle textbee.', [
                'erreur' => $event['errorName'] ?? $event['errorCode'] ?? null,
                'detail' => $event['errorMessage'] ?? null,
                'numero' => PhoneNumber::mask((string) ($event['recipient'] ?? '')),
                'lot' => $event['smsBatchId'] ?? null,
                'appareil' => $event['deviceId'] ?? null,
            ]);
        }

        return response()->json(['data' => ['received' => true]]);
    }

    /** En-tête « X-Textbee-Signature: t=<secondes>,v1=<hex> », HMAC-SHA256 de « <t>.<corps brut> ». */
    private function signed(Request $request): bool
    {
        $secret = (string) config('sms.textbee.webhook_secret');
        // Sans secret, la signature se calculerait avec une clé vide que n'importe qui connaît.
        if ($secret === '') {
            return false;
        }

        parse_str(str_replace(',', '&', (string) $request->header('X-Textbee-Signature')), $parts);
        $t = $parts['t'] ?? '';
        $v1 = $parts['v1'] ?? '';

        return is_string($t) && ctype_digit($t) && is_string($v1) && abs(time() - (int) $t) <= 300
            && hash_equals(hash_hmac('sha256', $t.'.'.$request->getContent(), $secret), $v1);
    }
}
