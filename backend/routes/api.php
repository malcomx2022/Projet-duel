<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PlayerController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);
    Route::post('/players', [PlayerController::class, 'store'])->middleware('throttle:player-creation');
    Route::get('/me', MeController::class)->middleware('auth:sanctum');
});
