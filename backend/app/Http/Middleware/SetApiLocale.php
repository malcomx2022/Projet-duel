<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Accept-Language choisit la langue des réponses de l'API parmi les langues actives ; repli sur le français. */
class SetApiLocale
{
    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            // getPreferredLanguage renvoie la première de la liste quand rien ne correspond : fr en tête.
            $locales = array_unique(['fr', ...$this->activeLocales()]);
            app()->setLocale($request->getPreferredLanguage($locales));
        }

        return $next($request);
    }

    /**
     * Langues cochées dans Réglages, les mêmes qu'à l'inscription. Si la base et le cache sont en panne,
     * on retombe sur config/duel.php : le point de santé doit pouvoir répondre quand même.
     *
     * @return list<string>
     */
    private function activeLocales(): array
    {
        return rescue(fn () => $this->settings->get('locales'), report: false) ?? config('duel.locales');
    }
}
