<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ApiClientController;
use App\Http\Controllers\Api\PaymentController;

// Protected routes - require authentication
Route::middleware('auth:api')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // API Client Management
    // Route::post('/clients', [ApiClientController::class, 'createClient']);
    Route::get('/clients', [ApiClientController::class, 'listClients']);
    Route::delete('/clients/{clientId}', [ApiClientController::class, 'revokeClient']);

    // Signature operations (now require authentication - no secret needed)
    Route::post('/signature/generate', [ApiClientController::class, 'generateSignature']);
    Route::post('/signature/verify', [ApiClientController::class, 'verifySignature']);

    // Payment API Examples
    Route::post('/payments', [PaymentController::class, 'createPayment']);
    Route::get('/payments/{paymentId}', [PaymentController::class, 'getPaymentStatus']);
    Route::post('/payments/{paymentId}/webhook', [PaymentController::class, 'sendWebhook']);
});

Route::post('/clients', [ApiClientController::class, 'createClient']);
