<?php

use App\Http\Controllers\API\PaymentController;
use App\Http\Controllers\API\RefundController;
use App\Http\Controllers\API\DirectPaymentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'message' => 'Khalti Payment API',
        'version' => '1.0.0',
        'status' => 'active'
    ]);
});

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now(),
        'service' => 'Khalti Payment API'
    ]);
});

// Customer Initiated Payments (Redirect to Khalti)
Route::prefix('payments')->group(function () {
    Route::post('/initiate', [PaymentController::class, 'initiate']);
    Route::post('/verify', [PaymentController::class, 'verify']);
    Route::get('/', [PaymentController::class, 'index']);
    Route::get('/{id}', [PaymentController::class, 'show']);
    Route::get('/{id}/status', [PaymentController::class, 'status']);
    Route::get('/order/{purchaseOrderId}', [PaymentController::class, 'getByPurchaseOrder']);
});

// Direct Payments (Merchant Initiated with PIN)
Route::prefix('direct-payments')->group(function () {
    Route::post('/process', [DirectPaymentController::class, 'processDirectPayment']);
});

// Refund Routes
Route::prefix('refunds')->group(function () {
    Route::post('/{paymentId}', [RefundController::class, 'store']);
    Route::get('/', [RefundController::class, 'index']);
});

Route::fallback(function () {
    return response()->json([
        'success' => false,
        'message' => 'Endpoint not found'
    ], 404);
});

// Temporary route to test Khalti connection
Route::get('/test-khalti-connection', function () {
    try {
        $khaltiService = app(\App\Services\KhaltiService::class);
        $connectionTest = $khaltiService->testConnection();

        return response()->json([
            'success' => true,
            'connection_test' => $connectionTest,
            'environment' => [
                'khalti_base_url' => config('khalti.base_url'),
                'secret_key_prefix' => substr(config('khalti.secret_key'), 0, 10) . '...',
                'public_key_prefix' => substr(config('khalti.public_key'), 0, 10) . '...',
            ]
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'error' => $e->getMessage()
        ], 500);
    }
});
