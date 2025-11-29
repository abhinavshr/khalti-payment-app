<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class KhaltiService
{
    protected $secretKey;
    protected $publicKey;
    protected $baseUrl;
    protected $useMock;

    public function __construct()
    {
        $this->secretKey = config('khalti.secret_key');
        $this->publicKey = config('khalti.public_key');
        $this->baseUrl = config('khalti.base_url', 'https://dev.khalti.com/api/v2');

        $this->useMock = empty($this->secretKey) ||
            $this->secretKey === 'test_secret_key_your_khalti_secret' ||
            app()->environment('local');

        Log::info('Khalti Service Initialized', [
            'environment' => $this->useMock ? 'MOCK' : 'LIVE',
            'base_url' => $this->baseUrl
        ]);
    }

    /**
     * Initialize payment with Khalti or Mock
     */
    public function initiatePayment(array $paymentData)
    {
        if ($this->useMock) {
            return $this->mockInitiatePayment($paymentData);
        }

        try {
            Log::info('Khalti: Initiating payment', [
                'purchase_order_id' => $paymentData['purchase_order_id'],
                'amount' => $paymentData['amount']
            ]);

            $payload = [
                'return_url' => $paymentData['return_url'] ?? url('/api/payments/verify'),
                'website_url' => config('app.url', 'http://localhost:8000'),
                'amount' => (int) ($paymentData['amount'] * 100),
                'purchase_order_id' => $paymentData['purchase_order_id'],
                'purchase_order_name' => $paymentData['purchase_order_name'],
            ];

            if (isset($paymentData['customer_info']) && is_array($paymentData['customer_info'])) {
                $payload['customer_info'] = $paymentData['customer_info'];
            }

            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => 'Key ' . $this->secretKey,
                    'Content-Type' => 'application/json',
                ])->post($this->baseUrl . '/epayment/initiate/', $payload);

            $statusCode = $response->status();
            $responseData = $response->json();

            if ($response->successful()) {
                if (isset($responseData['pidx'])) {
                    return [
                        'success' => true,
                        'data' => $responseData
                    ];
                } else {
                    return [
                        'success' => false,
                        'error' => 'Invalid response: missing pidx',
                        'response' => $responseData
                    ];
                }
            } else {
                $errorMessage = $this->getErrorMessage($responseData, $statusCode);
                return [
                    'success' => false,
                    'error' => $errorMessage,
                    'status_code' => $statusCode
                ];
            }
        } catch (\Exception $e) {
            Log::error('Khalti Service Exception: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Payment service unavailable: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Mock payment initiation
     */
    private function mockInitiatePayment(array $paymentData)
    {
        Log::info('MOCK: Initiating payment', $paymentData);

        sleep(1);

        $mockResponse = [
            'pidx' => 'mock_pidx_' . Str::random(16),
            'payment_url' => $this->baseUrl . '/mock/payment?token=mock_token_' . Str::random(20),
            'expires_at' => now()->addHours(24)->toISOString(),
            'expires_in' => 86400,
            'fee_amount' => $paymentData['amount'] * 0.034,
            'total_amount' => $paymentData['amount'] * 100,
            'amount' => $paymentData['amount'] * 100,
            'transaction_id' => 'mock_txn_' . Str::random(10),
        ];

        Log::info('MOCK: Payment initiated successfully', ['pidx' => $mockResponse['pidx']]);

        return [
            'success' => true,
            'data' => $mockResponse
        ];
    }

    /**
     * Verify payment
     */
    public function verifyPayment(string $token)
    {
        if ($this->useMock) {
            return $this->mockVerifyPayment($token);
        }

        try {
            Log::info('Khalti: Verifying payment');

            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => 'Key ' . $this->secretKey,
                    'Content-Type' => 'application/json',
                ])->post($this->baseUrl . '/payment/verify/', [
                    'token' => $token,
                ]);

            $statusCode = $response->status();
            $responseData = $response->json();

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $responseData
                ];
            } else {
                $errorMessage = $this->getErrorMessage($responseData, $statusCode);
                return [
                    'success' => false,
                    'error' => $errorMessage,
                    'status_code' => $statusCode
                ];
            }
        } catch (\Exception $e) {
            Log::error('Khalti Verification Exception: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Verification service unavailable: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Mock payment verification
     */
    private function mockVerifyPayment(string $token)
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
        ];

        Log::info('MOCK: Payment verified successfully');

        return [
            'success' => true,
            'data' => $mockResponse
        ];
    }

    /**
     * Test connection
     */
    public function testConnection()
    {
        if ($this->useMock) {
            return $this->mockTestConnection();
        }

        try {
            $payload = [
                'return_url' => 'http://localhost:8000/api/payments/verify',
                'website_url' => 'http://localhost:8000',
                'amount' => 1000,
                'purchase_order_id' => 'test_connection_' . time(),
                'purchase_order_name' => 'Connection Test',
            ];

            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Key ' . $this->secretKey,
                    'Content-Type' => 'application/json',
                ])->post($this->baseUrl . '/epayment/initiate/', $payload);

            $statusCode = $response->status();
            $isConnected = $statusCode !== 401;

            return [
                'connected' => $isConnected,
                'status_code' => $statusCode,
                'environment' => 'SANDBOX',
                'message' => $isConnected ? 'Sandbox connection successful' : 'Invalid credentials'
            ];
        } catch (\Exception $e) {
            return [
                'connected' => false,
                'error' => $e->getMessage(),
                'environment' => 'SANDBOX'
            ];
        }
    }

    /**
     * Mock connection test
     */
    private function mockTestConnection()
    {
        Log::info('MOCK: Testing connection');

        return [
            'connected' => true,
            'status_code' => 200,
            'environment' => 'MOCK',
            'message' => 'Mock service connected successfully'
        ];
    }

    /**
     * Extract error message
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

        return match ($statusCode) {
            400 => 'Bad request',
            401 => 'Invalid credentials',
            403 => 'Forbidden',
            404 => 'Endpoint not found',
            422 => 'Validation failed',
            429 => 'Too many requests',
            500 => 'Internal server error',
            default => 'Request failed (Status: ' . $statusCode . ')'
        };
    }

    /**
     * Refund payment
     */
    public function refundPayment(array $refundData)
    {
        try {
            Log::info('KhaltiService: Processing refund', $refundData);

            if ($this->useMock) {
                return $this->mockRefundPayment($refundData);
            }

            $payload = [
                'pidx' => $refundData['pidx'],
                'amount' => $refundData['amount'] * 100, // Convert to paisa
                'remarks' => $refundData['remarks'] ?? 'Refund request',
            ];

            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => 'Key ' . $this->secretKey,
                    'Content-Type' => 'application/json',
                ])->post($this->baseUrl . '/payment/refund/', $payload);

            $statusCode = $response->status();
            $responseData = $response->json();

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $responseData
                ];
            } else {
                $errorMessage = $this->getErrorMessage($responseData, $statusCode);
                return [
                    'success' => false,
                    'error' => $errorMessage,
                    'status_code' => $statusCode
                ];
            }
        } catch (\Exception $e) {
            Log::error('KhaltiService: Refund Exception - ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Refund service unavailable: ' . $e->getMessage()
            ];
        }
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
            'refund_pidx' => 'mock_refund_' . \Illuminate\Support\Str::random(16),
            'amount' => $refundData['amount'] * 100,
            'total_amount' => $refundData['amount'] * 100,
            'status' => 'Refunded',
            'transaction_id' => 'mock_refund_txn_' . \Illuminate\Support\Str::random(10),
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
}
