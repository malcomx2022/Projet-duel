<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Exceptions\CouponRefused;
use App\Http\Middleware\AuthenticatePartner;
use App\Http\Middleware\CheckMaintenance;
use App\Http\Middleware\EnforceEndpointSetting;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsurePlayerActive;
use App\Http\Middleware\SetApiLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Autorisation des canaux privés : /api/v1/broadcasting/auth, avec le jeton du joueur, comme le reste du jeu.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api/v1',
        'middleware' => ['api', EnforceEndpointSetting::class, 'auth:sanctum', EnsurePlayerActive::class],
    ])
    ->withMiddleware(function (Middleware $middleware) {
        // Sans jeton, l'API répond 401 en JSON, même si le client n'envoie pas Accept: application/json.
        // Par défaut Laravel chercherait une route « login », qui n'existe pas ici.
        // Globaux, donc avant le routage : une route inconnue de l'API répond elle aussi
        // dans la langue du client, et 503 en maintenance.
        $middleware->append([SetApiLocale::class, CheckMaintenance::class]);

        // « feature:trails » sur une route : 503 endpoint_disabled tant que la fonctionnalité est coupée dans les réglages.
        // « partner:trails:read » : clé d'API d'un partenaire, avec la portée demandée (lot 7).
        // « endpoint » : réglage du point d'accès (coupé, limite par minute), sur toutes les routes de l'API.
        $middleware->alias([
            'feature' => EnsureFeatureEnabled::class,
            'partner' => AuthenticatePartner::class,
            'endpoint' => EnforceEndpointSetting::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/admin/login');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Un coupon refusé est une réponse normale au joueur, pas une erreur : elle n'irait qu'encombrer l'alerte d'équipe.
        $exceptions->dontReport(CouponRefused::class);

        // L'API ne répond qu'en JSON, au format d'erreur du projet.
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*')
            ? ApiExceptionRenderer::render($e)
            : null);
    })->create();
