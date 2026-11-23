<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);

    // Service-to-service only (X-Service-Token): the outbox of the other services
    // publishes its domain events here. Never exposed to the front-end.
    Route::middleware('service')->prefix('internal')->group(function () {
        Route::post('/events', [EventController::class, 'store']);
    });
});
