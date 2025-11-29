<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\KhaltiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class RefundController extends Controller
{
    protected $khaltiService;

    public function __construct(KhaltiService $khaltiService)
    {
        $this->khaltiService = $khaltiService;
    }

    /**
     * Process refund for a payment
     */
    public function store(Request $request, $paymentId): JsonResponse
    {
        try {
            Log::info('Refund request received', [
                'payment_id' => $paymentId,
                'request_data' => $request->all()
            ]);

            $validator = Validator::make($request->all(), [
                'amount' => 'required|numeric|min:1',
                'remarks' => 'required|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Find payment
            $payment = Payment::find($paymentId);

            if (!$payment) {
                Log::warning('Payment not found for refund', ['payment_id' => $paymentId]);
                return response()->json([
                    'success' => false,
                    'message' => 'Payment not found'
                ], 404);
            }

            Log::info('Payment found for refund', [
                'payment_id' => $payment->id,
                'status' => $payment->status,
                'amount' => $payment->amount
            ]);

            // Check if payment can be refunded
            if (!$payment->canBeRefunded()) {
                Log::warning('Payment cannot be refunded', [
                    'payment_id' => $payment->id,
                    'status' => $payment->status,
                    'is_completed' => $payment->isCompleted(),
                    'is_refunded' => $payment->isRefunded()
                ]);

                $message = match ($payment->status) {
                    'initiated' => 'Payment is not completed yet',
                    'failed' => 'Payment failed and cannot be refunded',
                    'refunded' => 'Payment has already been refunded',
                    default => 'Payment cannot be refunded'
                };

                return response()->json([
                    'success' => false,
                    'message' => $message
                ], 400);
            }

            // Validate refund amount
            if ($request->amount > $payment->amount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Refund amount cannot be greater than payment amount'
                ], 400);
            }

            // Process refund with Khalti service
            $refundData = [
                'pidx' => $payment->pidx,
                'amount' => $request->amount,
                'remarks' => $request->remarks,
            ];

            $refundResponse = $this->khaltiService->refundPayment($refundData);

            if (!$refundResponse['success']) {
                Log::error('Refund failed with Khalti service', [
                    'error' => $refundResponse['error'],
                    'payment_id' => $payment->id
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Refund failed',
                    'error' => $refundResponse['error']
                ], 400);
            }

            // Update payment with refund details
            $payment->update([
                'status' => 'refunded',
                'refund_pidx' => $refundResponse['data']['refund_pidx'] ?? null,
                'refund_remarks' => $request->remarks,
                'refunded_at' => now(),
                'khalti_response' => array_merge(
                    $payment->khalti_response ?? [],
                    ['refund' => $refundResponse['data']]
                ),
            ]);

            Log::info('Refund processed successfully', [
                'payment_id' => $payment->id,
                'refund_amount' => $request->amount
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Refund processed successfully',
                'data' => [
                    'payment_id' => $payment->id,
                    'refund_pidx' => $payment->refund_pidx,
                    'refund_amount' => $request->amount,
                    'original_amount' => $payment->amount,
                    'remarks' => $request->remarks,
                    'refunded_at' => $payment->refunded_at,
                    'status' => $payment->status,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Refund processing exception: ' . $e->getMessage(), [
                'payment_id' => $paymentId,
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal server error during refund processing',
                'error' => config('app.debug') ? $e->getMessage() : 'Please try again later'
            ], 500);
        }
    }
    /**
     * List refunds with pagination
     */
    public function index(Request $request): JsonResponse
    {
        $refunds = Payment::refunded()
            ->orderBy('refunded_at', 'desc')
            ->paginate($request->get('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => [
                'refunds' => $refunds->map(function ($payment) {
                    return [
                        'id' => $payment->id,
                        'purchase_order_id' => $payment->purchase_order_id,
                        'purchase_order_name' => $payment->purchase_order_name,
                        'amount' => $payment->amount,
                        'refund_amount' => $payment->amount, // Assuming full refund
                        'refund_pidx' => $payment->refund_pidx,
                        'refund_remarks' => $payment->refund_remarks,
                        'refunded_at' => $payment->refunded_at,
                        'customer_info' => $payment->customer_info,
                    ];
                }),
                'pagination' => [
                    'current_page' => $refunds->currentPage(),
                    'per_page' => $refunds->perPage(),
                    'total' => $refunds->total(),
                    'last_page' => $refunds->lastPage(),
                ]
            ]
        ]);
    }
}
