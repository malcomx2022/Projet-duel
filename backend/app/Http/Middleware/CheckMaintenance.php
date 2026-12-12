<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Le réglage « maintenance » ferme l'API du jeu. Le point de santé reste ouvert pour la surveillance,
 * et le désabonnement des campagnes aussi : le lien d'un SMS déjà parti doit toujours aboutir. Le règlement et
 * l'information sur les données personnelles restent lisibles, et les webhooks entrants sont reçus.
 */
class CheckMaintenance
{
    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Revue fonctionnelle du 12 décembre : les webhooks entrants (paiement, échec d'un SMS) passent aussi. Refusés,
        // ils seraient renvoyés puis abandonnés par l'agrégateur, et l'état d'un paiement ne se rattraperait qu'à l'expiration.
        if ($request->is('api/*') && ! $request->is('api/v1/health', 'api/v1/notifications/unsubscribe', 'api/v1/legal/*', 'api/v1/webhooks/*') && $this->settings->get('maintenance', false)) {
            throw new ServiceUnavailableHttpException;
        }

        return $next($request);
    }
}
