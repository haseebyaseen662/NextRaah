<?php

use App\Http\Controllers\Api\AdmissionEventController;
use App\Http\Controllers\Api\InternalIngestController;
use App\Http\Controllers\Api\RapidGatewayWebhookController;
use App\Http\Controllers\Api\SubscriberController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\UniversityController;
use App\Http\Middleware\EnsureIngestSecret;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('universities', [UniversityController::class, 'index']);
        Route::get('events', [AdmissionEventController::class, 'index']);
        Route::post('subscribers', [SubscriberController::class, 'store']);
        Route::get('subscriptions/status', [SubscriptionController::class, 'status']);
        Route::post('subscriptions/checkout', [SubscriptionController::class, 'checkout']);
        Route::post('webhooks/rapidgateway', RapidGatewayWebhookController::class);
    });

    Route::middleware(EnsureIngestSecret::class)->group(function () {
        Route::get('internal/targets', [InternalIngestController::class, 'targets']);
        Route::post('internal/ingest', [InternalIngestController::class, 'ingest']);
    });
});
