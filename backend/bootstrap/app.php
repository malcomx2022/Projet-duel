<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\CheckMaintenance;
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
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Sans jeton, l'API répond 401 en JSON, même si le client n'envoie pas Accept: application/json.
        // Par défaut Laravel chercherait une route « login », qui n'existe pas ici.
        // Globaux, donc avant le routage : une route inconnue de l'API répond elle aussi
        // dans la langue du client, et 503 en maintenance.
        $middleware->append([SetApiLocale::class, CheckMaintenance::class]);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/admin/login');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // L'API ne répond qu'en JSON, au format d'erreur du projet.
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*')
            ? ApiExceptionRenderer::render($e)
            : null);
    })->create();
