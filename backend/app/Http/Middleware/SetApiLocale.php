<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Accept-Language choisit la langue des réponses de l'API parmi celles du projet ; repli sur le français. */
class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            // getPreferredLanguage renvoie la première de la liste quand rien ne correspond : fr en tête.
            $locales = array_unique(['fr', ...config('duel.locales')]);
            app()->setLocale($request->getPreferredLanguage($locales));
        }

        return $next($request);
    }
}
