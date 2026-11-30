<?php

namespace App\Exceptions;

use App\Payments\GatewayUnavailable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Met toute erreur de l'API au format du projet : { "error": { "code", "message", "details" } }. */
class ApiExceptionRenderer
{
    // Codes stables de docs/contexte-projet.md
    private const CODES = [
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        429 => 'rate_limited',
        503 => 'maintenance',
    ];

    public static function render(Throwable $e): ?JsonResponse
    {
        [$status, $code, $details, $headers] = match (true) {
            $e instanceof AuthenticationException => [401, 'unauthenticated', null, []],
            $e instanceof ValidationException => [422, 'validation_failed', $e->errors(), []],
            $e instanceof DuelInProgress => [409, 'conflict', ['duel_id' => $e->duelId], []],
            $e instanceof CouponRefused => [$e->status, self::CODES[$e->status], ['reason' => $e->reason], []],
            $e instanceof GatewayUnavailable => [502, 'payment_provider_unavailable', null, []],
            $e instanceof FeatureDisabled => [503, 'endpoint_disabled', ['feature' => $e->feature], []],
            $e instanceof HttpExceptionInterface => [
                $e->getStatusCode(),
                self::CODES[$e->getStatusCode()] ?? 'http_error',
                null,
                $e->getHeaders(), // garde Retry-After sur un 429
            ],
            default => [500, 'server_error', null, []],
        };

        // En développement, une erreur inattendue garde la trace détaillée de Laravel.
        if ($status === 500 && config('app.debug')) {
            return null;
        }

        return response()->json([
            'error' => ['code' => $code, 'message' => __("errors.{$code}"), 'details' => $details],
        ], $status, $headers);
    }
}
