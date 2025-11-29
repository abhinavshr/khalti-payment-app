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

class DirectPaymentController extends Controller
{
    protected $khaltiService;

    public function __construct(KhaltiService $khaltiService)
    {
        $this->khaltiService = $khaltiService;
    }

    /**
     * Process direct payment with transaction PIN
     */
    public function processDirectPayment(Request $request): JsonResponse
    {
        Log::info('Direct payment request received', $request->all());

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:10|max:1000000',
            'token' => 'required|string',
            'transaction_pin' => 'required|string|size:4',
            'purchase_order_name' => 'required|string|max:255',
            'customer_name' => 'nullable|string|max:255',
            'customer_email' => 'nullable|email|max:255',
            'customer_phone' => 'nullable|string|max:15',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();

        try {
            $purchaseOrderId = 'PO-' . Str::upper(Str::random(8)) . '-' . time();

            // Create payment record
            $payment = Payment::create([
                'amount' => $request->amount,
                'purchase_order_id' => $purchaseOrderId,
                'purchase_order_name' => $request->purchase_order_name,
                'customer_info' => [
                    'name' => $request->customer_name ?? 'Customer',
                    'email' => $request->customer_email ?? 'customer@example.com',
                    'phone' => $request->customer_phone ?? '9800000000',
                ],
                'status' => 'initiated',
            ]);

            // Process direct payment
            $paymentData = [
                'amount' => $request->amount,
                'token' => $request->token,
                'transaction_pin' => $request->transaction_pin,
                'purchase_order_id' => $purchaseOrderId,
                'purchase_order_name' => $request->purchase_order_name,
            ];

            $directResponse = $this->khaltiService->directPayment($paymentData);

            if (!$directResponse['success']) {
                DB::rollBack();
                $payment->update(['status' => 'failed']);

                return response()->json([
                    'success' => false,
                    'message' => 'Direct payment failed',
                    'error' => $directResponse['error']
                ], 400);
            }

            // Update payment with successful response
            $payment->update([
                'status' => 'completed',
                'pidx' => $directResponse['data']['pidx'] ?? null,
                'transaction_id' => $directResponse['data']['transaction_id'] ?? null,
                'khalti_response' => $directResponse['data'],
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Payment processed successfully',
                'data' => [
                    'payment_id' => $payment->id,
                    'purchase_order_id' => $payment->purchase_order_id,
                    'amount' => $payment->amount,
                    'status' => $payment->status,
                    'transaction_id' => $payment->transaction_id,
                    'pidx' => $payment->pidx,
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Direct payment exception: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Internal server error during direct payment',
                'error' => config('app.debug') ? $e->getMessage() : 'Please try again later'
            ], 500);
        }
    }
}
