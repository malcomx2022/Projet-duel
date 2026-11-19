<?php

namespace App\Http\Middleware;

use App\Exceptions\FeatureDisabled;
use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ferme les points d'accès d'une fonctionnalité coupée dans les réglages (trails, purchases, tournaments,
 * whatsapp_bot). S'emploie sur une route ou un groupe : ->middleware('feature:trails').
 * Une fonctionnalité inconnue ou absente des réglages est fermée : rien ne s'ouvre par oubli.
 */
class EnsureFeatureEnabled
{
    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (! ($this->settings->get('features', [])[$feature] ?? false)) {
            throw new FeatureDisabled($feature);
        }

        return $next($request);
    }
}
