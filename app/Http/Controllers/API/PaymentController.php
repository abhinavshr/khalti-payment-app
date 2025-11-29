<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\KhaltiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    protected $khaltiService;

    public function __construct(KhaltiService $khaltiService)
    {
        $this->khaltiService = $khaltiService;
    }

    /**
     * List all payments with pagination
     */
    public function index(Request $request): JsonResponse
    {
        try {
            Log::info('Fetching payments list', $request->all());

            $query = Payment::query();

            // Filter by status
            if ($request->has('status') && !empty($request->status)) {
                $query->where('status', $request->status);
            }

            // Filter by date range
            if ($request->has('from_date') && !empty($request->from_date)) {
                $query->where('created_at', '>=', $request->from_date);
            }

            if ($request->has('to_date') && !empty($request->to_date)) {
                $query->where('created_at', '<=', $request->to_date);
            }

            $perPage = $request->get('per_page', 15);
            $payments = $query->orderBy('created_at', 'desc')
                ->paginate($perPage);

            $formattedPayments = $payments->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'pidx' => $payment->pidx,
                    'amount' => $payment->amount,
                    'formatted_amount' => $payment->formatted_amount,
                    'status' => $payment->status,
                    'purchase_order_id' => $payment->purchase_order_id,
                    'purchase_order_name' => $payment->purchase_order_name,
                    'customer_name' => $payment->customer_info['name'] ?? 'N/A',
                    'created_at' => $payment->created_at,
                    'updated_at' => $payment->updated_at,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'payments' => $formattedPayments,
                    'pagination' => [
                        'current_page' => $payments->currentPage(),
                        'per_page' => $payments->perPage(),
                        'total' => $payments->total(),
                        'last_page' => $payments->lastPage(),
                        'from' => $payments->firstItem(),
                        'to' => $payments->lastItem(),
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching payments: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payments',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get payment details
     */
    public function show($id): JsonResponse
    {
        try {
            Log::info('Fetching payment details', ['payment_id' => $id]);

            $payment = Payment::find($id);

            if (!$payment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment not found'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $this->formatPaymentResponse($payment)
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching payment: ' . $e->getMessage(), [
                'payment_id' => $id,
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment details',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Check payment status - Fixed version
     */
    public function status($id): JsonResponse
    {
        try {
            Log::info('Checking payment status', ['payment_id' => $id]);

            $payment = Payment::find($id);

            if (!$payment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment not found'
                ], 404);
            }

            // Build response data safely
            $responseData = [
                'payment_id' => $payment->id,
                'purchase_order_id' => $payment->purchase_order_id,
                'status' => $payment->status,
                'amount' => $payment->amount,
            ];

            // Safely handle formatted_amount
            if (method_exists($payment, 'getFormattedAmountAttribute') && isset($payment->formatted_amount)) {
                $responseData['formatted_amount'] = $payment->formatted_amount;
            } else {
                // Fallback if accessor doesn't exist
                $responseData['formatted_amount'] = 'NPR ' . number_format((float)$payment->amount, 2);
            }

            // Safely handle dates
            try {
                $responseData['created_at'] = $payment->created_at ? $payment->created_at->toISOString() : null;
            } catch (\Exception $e) {
                $responseData['created_at'] = $payment->created_at;
            }

            try {
                $responseData['updated_at'] = $payment->updated_at ? $payment->updated_at->toISOString() : null;
            } catch (\Exception $e) {
                $responseData['updated_at'] = $payment->updated_at;
            }

            return response()->json([
                'success' => true,
                'data' => $responseData
            ]);
        } catch (\Exception $e) {
            Log::error('Error checking payment status: ' . $e->getMessage(), [
                'payment_id' => $id,
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to check payment status',
                'error' => $e->getMessage(),
                'debug_info' => 'Check the formatted_amount accessor in Payment model'
            ], 500);
        }
    }

    /**
     * Get payment by purchase order ID
     */
    public function getByPurchaseOrder($purchaseOrderId): JsonResponse
    {
        try {
            Log::info('Fetching payment by purchase order ID', ['purchase_order_id' => $purchaseOrderId]);

            $payment = Payment::where('purchase_order_id', $purchaseOrderId)->first();

            if (!$payment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment not found for this purchase order ID'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $payment->id,
                    'pidx' => $payment->pidx,
                    'transaction_id' => $payment->transaction_id,
                    'amount' => $payment->amount,
                    'formatted_amount' => 'NPR ' . number_format((float)$payment->amount, 2),
                    'status' => $payment->status,
                    'purchase_order_id' => $payment->purchase_order_id,
                    'purchase_order_name' => $payment->purchase_order_name,
                    'customer_info' => $payment->customer_info,
                    'created_at' => (string) $payment->created_at,
                    'updated_at' => (string) $payment->updated_at,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching payment by purchase order ID: ' . $e->getMessage(), [
                'purchase_order_id' => $purchaseOrderId,
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Initialize a new payment
     */
    public function initiate(Request $request): JsonResponse
    {
        Log::info('Payment initiation request received', $request->all());

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:10|max:1000000',
            'purchase_order_name' => 'required|string|max:255',
            'customer_name' => 'nullable|string|max:255',
            'customer_email' => 'nullable|email|max:255',
            'customer_phone' => 'nullable|string|max:15',
            'return_url' => 'nullable|url',
        ]);

        if ($validator->fails()) {
            Log::warning('Payment initiation validation failed', $validator->errors()->toArray());

            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();

        try {
            $purchaseOrderId = 'PO-' . Str::upper(Str::random(8)) . '-' . time();

            $paymentData = [
                'amount' => floatval($request->amount),
                'purchase_order_id' => $purchaseOrderId,
                'purchase_order_name' => $request->purchase_order_name,
                'return_url' => $request->return_url ?? config('app.url') . '/api/payments/verify',
                'customer_info' => [
                    'name' => $request->customer_name ?? 'Customer',
                    'email' => $request->customer_email ?? 'customer@example.com',
                    'phone' => $request->customer_phone ?? '9800000000',
                ],
            ];

            Log::info('Creating payment record', $paymentData);

            // Create payment record
            $payment = Payment::create([
                'amount' => $paymentData['amount'],
                'purchase_order_id' => $paymentData['purchase_order_id'],
                'purchase_order_name' => $paymentData['purchase_order_name'],
                'customer_info' => $paymentData['customer_info'],
                'status' => 'initiated',
            ]);

            Log::info('Payment record created', ['payment_id' => $payment->id]);

            // Initialize payment with Khalti
            $khaltiResponse = $this->khaltiService->initiatePayment($paymentData);

            Log::info('Khalti service raw response', $khaltiResponse);

            // Safely check response structure
            if (!isset($khaltiResponse['success'])) {
                Log::error('Invalid response structure from KhaltiService', $khaltiResponse);

                DB::rollBack();
                $payment->update(['status' => 'failed']);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid response from payment service',
                    'debug' => 'Service returned unexpected response format'
                ], 500);
            }

            if (!$khaltiResponse['success']) {
                DB::rollBack();
                $payment->update(['status' => 'failed']);

                $errorResponse = [
                    'success' => false,
                    'message' => 'Payment initiation failed',
                    'error' => $khaltiResponse['error'] ?? 'Unknown error occurred'
                ];

                // Add debug info if available
                if (isset($khaltiResponse['status_code'])) {
                    $errorResponse['status_code'] = $khaltiResponse['status_code'];
                }

                return response()->json($errorResponse, 400);
            }

            // Success case - update payment with Khalti response
            $khaltiData = $khaltiResponse['data'] ?? [];

            $payment->update([
                'pidx' => $khaltiData['pidx'] ?? null,
                'payment_url' => $khaltiData['payment_url'] ?? null,
                'khalti_response' => $khaltiData,
            ]);

            DB::commit();

            Log::info('Payment initiated successfully', [
                'payment_id' => $payment->id,
                'pidx' => $payment->pidx
            ]);

            $responseData = [
                'success' => true,
                'message' => 'Payment initiated successfully',
                'data' => [
                    'payment_id' => $payment->id,
                    'purchase_order_id' => $payment->purchase_order_id,
                    'amount' => $payment->amount,
                    'status' => $payment->status,
                    'created_at' => $payment->created_at,
                ]
            ];

            // Add payment URL and pidx if available
            if ($payment->payment_url) {
                $responseData['data']['payment_url'] = $payment->payment_url;
            }
            if ($payment->pidx) {
                $responseData['data']['pidx'] = $payment->pidx;
            }

            return response()->json($responseData, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Payment initiation exception: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal server error during payment initiation',
                'error' => config('app.debug') ? $e->getMessage() : 'Please try again later'
            ], 500);
        }
    }

    /**
     * Verify payment after Khalti callback
     */
    public function verify(Request $request): JsonResponse
    {
        Log::info('Payment verification request received', $request->all());

        $validator = Validator::make($request->all(), [
            'token' => 'required|string',
            'pidx' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // Find payment by pidx
            $payment = Payment::where('pidx', $request->pidx)->first();

            if (!$payment) {
                Log::warning('Payment not found for verification', ['pidx' => $request->pidx]);
                return response()->json([
                    'success' => false,
                    'message' => 'Payment not found'
                ], 404);
            }

            if ($payment->isCompleted()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Payment already verified',
                    'data' => $this->formatPaymentResponse($payment)
                ]);
            }

            // Verify payment with Khalti
            $verificationResponse = $this->khaltiService->verifyPayment($request->token);

            Log::info('Khalti verification response', $verificationResponse);

            // Safely check response structure
            if (!isset($verificationResponse['success'])) {
                Log::error('Invalid response structure from Khalti verification', $verificationResponse);
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid response from verification service'
                ], 500);
            }

            if (!$verificationResponse['success']) {
                $payment->update(['status' => 'failed']);

                return response()->json([
                    'success' => false,
                    'message' => 'Payment verification failed',
                    'error' => $verificationResponse['error'] ?? 'Unknown verification error'
                ], 400);
            }

            $verificationData = $verificationResponse['data'];

            // Check for different success status formats from Khalti/mock
            $isCompleted = false;

            if (isset($verificationData['state']['name']) && $verificationData['state']['name'] === 'Completed') {
                $isCompleted = true;
            } elseif (isset($verificationData['status']) && $verificationData['status'] === 'Completed') {
                $isCompleted = true;
            }

            if ($isCompleted) {
                $payment->update([
                    'status' => 'completed',
                    'transaction_id' => $verificationData['transaction_id'] ?? null,
                    'fee' => isset($verificationData['fee']) ? $verificationData['fee'] / 100 : null,
                    'token' => $request->token,
                    'khalti_response' => array_merge(
                        $payment->khalti_response ?? [],
                        ['verification' => $verificationData]
                    ),
                ]);

                Log::info('Payment verified successfully', ['payment_id' => $payment->id]);

                return response()->json([
                    'success' => true,
                    'message' => 'Payment verified successfully',
                    'data' => $this->formatPaymentResponse($payment)
                ]);
            }

            // If not completed, mark as failed
            $payment->update(['status' => 'failed']);

            return response()->json([
                'success' => false,
                'message' => 'Payment verification failed - payment not completed',
                'data' => $verificationData
            ], 400);
        } catch (\Exception $e) {
            Log::error('Payment verification exception: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal server error during payment verification',
                'error' => config('app.debug') ? $e->getMessage() : 'Please try again later'
            ], 500);
        }
    }


    /**
     * Format payment response
     */
    private function formatPaymentResponse(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'pidx' => $payment->pidx,
            'transaction_id' => $payment->transaction_id,
            'amount' => $payment->amount,
            'formatted_amount' => $payment->formatted_amount,
            'fee' => $payment->fee,
            'status' => $payment->status,
            'purchase_order_id' => $payment->purchase_order_id,
            'purchase_order_name' => $payment->purchase_order_name,
            'customer_info' => $payment->customer_info,
            'payment_url' => $payment->payment_url,
            'refunded_at' => $payment->refunded_at,
            'created_at' => $payment->created_at,
            'updated_at' => $payment->updated_at,
        ];
    }
}
