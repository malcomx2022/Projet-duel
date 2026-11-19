<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un membre dont le mot de passe est provisoire n'ouvre aucun module : il est renvoyé vers son profil.
 * Restent ouverts le profil, l'activation de la double authentification et la déconnexion (routes auth.*).
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('admin');

        if ($user === null || $user->password_changed_at !== null || $request->routeIs('filament.admin.auth.*')) {
            return $next($request);
        }

        Notification::make()->title(__('admin.team.password_required'))->warning()->send();

        return redirect()->to(Filament::getProfileUrl());
    }
}
