<?php

use App\Http\Controllers\Api\V1\DuelPlayController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PlayerController;
use App\Http\Middleware\EnsurePlayerActive;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);
    Route::post('/players', [PlayerController::class, 'store'])->middleware('throttle:player-creation');

    // Le jeu : jeton d'un joueur non suspendu.
    Route::middleware(['auth:sanctum', EnsurePlayerActive::class])->group(function () {
        Route::get('/me', MeController::class);
        Route::get('/duels/{duel}/question', [DuelPlayController::class, 'question']);
        Route::post('/duels/{duel}/answers', [DuelPlayController::class, 'answer']);
    });
});
