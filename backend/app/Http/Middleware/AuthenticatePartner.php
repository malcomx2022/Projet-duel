<?php

namespace App\Http\Middleware;

use App\Models\ApiRequestLog;
use App\Services\ApiKeys;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Authentifie un partenaire par sa clé d'API : ->middleware('partner:trails:read').
 * Clé absente, inconnue ou révoquée : 401. Quota de la clé dépassé : 429. Portée manquante : 403.
 * La clé reconnue est dans $request->attributes->get('api_key').
 *
 * Le journal des appels s'écrit après la réponse, et seulement pour les appels passés sous le quota :
 * une clé qui insiste au-delà n'écrit rien en base.
 */
class AuthenticatePartner
{
    public function __construct(private ApiKeys $keys) {}

    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $key = $this->keys->find($request->bearerToken()) ?? throw new AuthenticationException;

        $bucket = 'partner:'.$key->id;
        if (RateLimiter::tooManyAttempts($bucket, $key->quota_per_minute)) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($bucket));
        }
        RateLimiter::hit($bucket, 60);

        $request->attributes->set('api_key', $key);
        $request->attributes->set('api_key_started', microtime(true));

        abort_unless($key->allows($scope), 403);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $key = $request->attributes->get('api_key')) {
            return;
        }

        ApiRequestLog::create([
            'api_key_id' => $key->id,
            'method' => $request->method(),
            'path' => '/'.$request->path(), // sans les paramètres : ils n'ont pas à être gardés
            'status_code' => $response->getStatusCode(),
            'duration_ms' => (int) round((microtime(true) - $request->attributes->get('api_key_started')) * 1000),
            'ip' => $request->ip(),
        ]);

        // Une écriture par minute au plus, sans passer par le modèle : ni journal, ni « modifié le ».
        if (! $key->last_used_at?->gt(now()->subMinute())) {
            DB::table('api_keys')->where('id', $key->id)->update(['last_used_at' => now()]);
        }
    }
}
