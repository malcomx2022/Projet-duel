<?php

use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PlayerController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/players', [PlayerController::class, 'store'])->middleware('throttle:player-creation');
    Route::get('/me', MeController::class)->middleware('auth:sanctum');
});
