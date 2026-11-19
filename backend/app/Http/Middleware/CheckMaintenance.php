<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/** Le réglage « maintenance » ferme l'API du jeu. Le point de santé reste ouvert pour la surveillance. */
class CheckMaintenance
{
    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*') && ! $request->is('api/v1/health') && $this->settings->get('maintenance', false)) {
            throw new ServiceUnavailableHttpException;
        }

        return $next($request);
    }
}
