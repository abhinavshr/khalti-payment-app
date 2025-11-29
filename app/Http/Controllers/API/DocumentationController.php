<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class DocumentationController extends Controller
{
    public function index(): JsonResponse
    {
        $documentation = [
            'api' => [
                'name' => 'Khalti Payment API',
                'version' => '1.0.0',
                'base_url' => config('app.url') . '/api',
            ],
            'endpoints' => [
                'payments' => [
                    'POST /api/payments/initiate' => [
                        'description' => 'Initialize a new payment',
                        'parameters' => [
                            'amount' => 'required|numeric|min:10',
                            'purchase_order_name' => 'required|string',
                            'customer_name' => 'optional|string',
                            'customer_email' => 'optional|email',
                            'customer_phone' => 'optional|string',
                            'return_url' => 'optional|url',
                        ],
                        'response' => [
                            'payment_url' => 'Khalti payment page URL',
                            'pidx' => 'Khalti payment identifier',
                            'purchase_order_id' => 'Your order identifier',
                        ],
                    ],
                    'POST /api/payments/verify' => [
                        'description' => 'Verify payment after Khalti callback',
                        'parameters' => [
                            'token' => 'required|string',
                            'pidx' => 'required|string',
                        ],
                    ],
                    'GET /api/payments' => [
                        'description' => 'List all payments with pagination',
                        'query_parameters' => [
                            'status' => 'optional|initiated,completed,failed,refunded',
                            'per_page' => 'optional|numeric',
                            'from_date' => 'optional|date',
                            'to_date' => 'optional|date',
                        ],
                    ],
                    'GET /api/payments/{id}' => [
                        'description' => 'Get payment details',
                    ],
                ],
                'refunds' => [
                    'POST /api/refunds/{paymentId}' => [
                        'description' => 'Process refund for a payment',
                        'parameters' => [
                            'amount' => 'required|numeric',
                            'remarks' => 'required|string',
                        ],
                    ],
                    'GET /api/refunds' => [
                        'description' => 'List all refunds',
                    ],
                ],
            ],
        ];

        return response()->json($documentation);
    }
}
