<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    /**
     * Example: Create a payment order
     * Requires client credentials authentication
     */
    public function createPayment(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'currency' => 'required|string|size:3',
            'order_id' => 'required|string',
            'callback_url' => 'nullable|url',
        ]);

        // Your payment processing logic here
        $payment = [
            'payment_id' => 'PAY_' . uniqid(),
            'order_id' => $request->order_id,
            'amount' => $request->amount,
            'currency' => strtoupper($request->currency),
            'status' => 'pending',
            'created_at' => now()->toISOString(),
            'callback_url' => $request->callback_url,
        ];

        // Generate signature for the response
        $signature = $this->generateResponseSignature($payment, $request->user()->secret ?? '');

        return response()->json([
            'success' => true,
            'data' => $payment,
            'signature' => $signature
        ], 201);
    }

    /**
     * Example: Get payment status
     */
    public function getPaymentStatus(Request $request, $paymentId)
    {
        // Your payment status lookup logic here
        $payment = [
            'payment_id' => $paymentId,
            'status' => 'completed',
            'amount' => 100.50,
            'currency' => 'USD',
            'updated_at' => now()->toISOString(),
        ];

        return response()->json([
            'success' => true,
            'data' => $payment
        ]);
    }

    /**
     * Example: Webhook simulation - send payment notification
     */
    public function sendWebhook(Request $request, $paymentId)
    {
        $request->validate([
            'callback_url' => 'required|url',
            'client_secret' => 'required|string',
        ]);

        $payload = [
            'event' => 'payment.completed',
            'payment_id' => $paymentId,
            'amount' => 100.50,
            'currency' => 'USD',
            'status' => 'completed',
            'timestamp' => time(),
        ];

        // Generate signature for webhook
        $signature = hash_hmac('sha256', json_encode($payload), $request->client_secret);

        // In production, you would actually send this to the callback_url
        return response()->json([
            'success' => true,
            'message' => 'Webhook would be sent to: ' . $request->callback_url,
            'payload' => $payload,
            'signature' => $signature,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Signature' => $signature,
                'X-Signature-Algorithm' => 'sha256',
            ]
        ]);
    }

    /**
     * Generate HMAC signature for response data
     */
    private function generateResponseSignature(array $data, string $secret): string
    {
        return hash_hmac('sha256', json_encode($data), $secret);
    }
}
