<?php

namespace App\Http\Middleware;

use App\Exceptions\FeatureDisabled;
use App\Services\Endpoints;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Applique le réglage du point d'accès (module « Points d'accès ») : 503 endpoint_disabled s'il est coupé,
 * 429 au-delà de sa limite par minute. Posé sur toutes les routes de l'API (alias « endpoint »).
 *
 * Les limites du code (throttle:game, création de joueur…) restent : celle-ci s'y ajoute, la plus basse l'emporte.
 * Il passe avant l'authentification : la limite se compte par jeton présenté sur une route authentifiée,
 * par adresse sur une route publique (un jeton inventé n'y ouvre pas de compteur neuf).
 */
class EnforceEndpointSetting
{
    public function __construct(private Endpoints $endpoints) {}

    public function handle(Request $request, Closure $next): Response
    {
        $method = $request->isMethod('HEAD') ? 'GET' : $request->method();
        $path = '/'.$request->route()->uri();
        $setting = $this->endpoints->for($method, $path);

        if (! $setting['enabled']) {
            throw new FeatureDisabled("{$method} {$path}");
        }

        if ($setting['limit']) {
            $authenticated = preg_grep('/^(auth:|partner:)/', array_filter($request->route()->gatherMiddleware(), 'is_string')) !== [];
            $bucket = "endpoint:{$method} {$path}:".sha1(($authenticated ? $request->bearerToken() : null) ?? (string) $request->ip());

            if (RateLimiter::tooManyAttempts($bucket, $setting['limit'])) {
                throw new TooManyRequestsHttpException(RateLimiter::availableIn($bucket));
            }
            RateLimiter::hit($bucket, 60);
        }

        return $next($request);
    }
}
