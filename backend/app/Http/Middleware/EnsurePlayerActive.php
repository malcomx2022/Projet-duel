<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un joueur suspendu garde son jeton mais ne joue plus : 403 sur tous les points d'accès du jeu. */
class EnsurePlayerActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->status === 'suspended', 403);

        return $next($request);
    }
}
