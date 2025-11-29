<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MockKhaltiService
{
    protected $isSandbox;

    public function __construct()
    {
        $this->isSandbox = config('khalti.base_url', '') === 'https://dev.khalti.com/api/v2';
        Log::info('Mock Khalti Service Initialized', ['mode' => $this->isSandbox ? 'SANDBOX' : 'MOCK']);
    }

    /**
     * Mock payment initiation
     */
    public function initiatePayment(array $paymentData)
    {
        Log::info('MOCK: Initiating payment', $paymentData);

        sleep(1);

        $mockResponse = [
            'pidx' => 'mock_pidx_' . Str::random(16),
            'payment_url' => 'https://dev.khalti.com/mock/payment?token=mock_token_' . Str::random(20),
            'expires_at' => now()->addHours(24)->toISOString(),
            'expires_in' => 86400,
            'fee_amount' => $paymentData['amount'] * 0.034,
            'total_amount' => $paymentData['amount'] * 100,
            'amount' => $paymentData['amount'] * 100,
            'transaction_id' => 'mock_txn_' . Str::random(10),
            'refunded' => false,
        ];

        Log::info('MOCK: Payment initiated successfully', ['pidx' => $mockResponse['pidx']]);

        return [
            'success' => true,
            'data' => $mockResponse
        ];
    }

    /**
     * Mock payment verification
     */
    public function verifyPayment(string $token)
    {
        Log::info('MOCK: Verifying payment', ['token' => $token]);

        sleep(1);

        $mockResponse = [
            'pidx' => 'mock_pidx_' . Str::random(16),
            'total_amount' => 100000,
            'status' => 'Completed',
            'transaction_id' => 'mock_txn_' . Str::random(10),
            'fee' => 340,
            'refunded' => false,
            'created_at' => now()->toISOString(),
            'amount' => 100000,
        ];

        Log::info('MOCK: Payment verified successfully', ['status' => 'Completed']);

        return [
            'success' => true,
            'data' => $mockResponse
        ];
    }

    /**
     * Mock refund
     */
    public function refundPayment(array $refundData)
    {
        Log::info('MOCK: Processing refund', $refundData);

        sleep(1);

        $mockResponse = [
            'pidx' => $refundData['pidx'],
            'refund_pidx' => 'mock_refund_' . Str::random(16),
            'amount' => $refundData['amount'] * 100,
            'total_amount' => $refundData['amount'] * 100,
            'status' => 'Refunded',
            'transaction_id' => 'mock_refund_txn_' . Str::random(10),
            'created_at' => now()->toISOString(),
        ];

        return [
            'success' => true,
            'data' => $mockResponse
        ];
    }

    /**
     * Mock connection test
     */
    public function testConnection()
    {
        Log::info('MOCK: Testing connection');

        return [
            'connected' => true,
            'status_code' => 200,
            'environment' => 'MOCK',
            'message' => 'Mock service connected successfully',
            'note' => 'This is a mock service for development. Use real Khalti credentials for production.'
        ];
    }

    /**
     * Mock refund payment
     */
    private function mockRefundPayment(array $refundData)
    {
        Log::info('MOCK: Processing refund', $refundData);

        // Simulate API delay
        sleep(1);

        $mockResponse = [
            'pidx' => $refundData['pidx'],
            'refund_pidx' => 'mock_refund_' . Str::random(16),
            'amount' => $refundData['amount'] * 100,
            'total_amount' => $refundData['amount'] * 100,
            'status' => 'Refunded',
            'transaction_id' => 'mock_refund_txn_' . Str::random(10),
            'created_at' => now()->toISOString(),
        ];

        Log::info('MOCK: Refund processed successfully', [
            'refund_pidx' => $mockResponse['refund_pidx']
        ]);

        return [
            'success' => true,
            'data' => $mockResponse
        ];
    }

    /**
     * Extract error message from Khalti response
     */
    private function getErrorMessage(array $responseData, int $statusCode): string
    {
        if (isset($responseData['detail'])) {
            return $responseData['detail'];
        }

        if (isset($responseData['error_key'])) {
            return $responseData['error_key'];
        }

        if (isset($responseData['message'])) {
            return $responseData['message'];
        }

        if (isset($responseData['error'])) {
            return is_array($responseData['error']) ?
                json_encode($responseData['error']) :
                $responseData['error'];
        }

        return match ($statusCode) {
            400 => 'Bad request - please check your refund data',
            401 => 'Unauthorized - invalid secret key',
            403 => 'Forbidden - access denied',
            404 => 'Refund endpoint not found',
            422 => 'Validation failed - invalid refund data',
            429 => 'Too many requests - please try again later',
            500 => 'Internal server error at payment gateway',
            503 => 'Refund service temporarily unavailable',
            default => 'Refund failed (Status: ' . $statusCode . ')'
        };
    }
}
