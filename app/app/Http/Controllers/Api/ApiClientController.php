<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Laravel\Passport\ClientRepository;
use Illuminate\Support\Facades\Auth;

class ApiClientController extends Controller
{
    /**
     * Create a new API client for the authenticated user.
     * This will generate client_id and client_secret for API access.
     */
    public function createClient(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $user = Auth::user();

        // Create a client credentials grant client using Passport Client model
        $client = new \Laravel\Passport\Client();
        // $client->user_id = $user->id ?? random_int(1, 1000000);
        $client->name = $request->name;
        $client->secret = \Illuminate\Support\Str::random(40);
        // $client->redirect = '';
        $client->personal_access_client = false;
        $client->password_client = false;
        $client->revoked = false;

        // Generate a separate signing key for HMAC signatures (not hashed)
        $signingKey = \Illuminate\Support\Str::random(64);
        $client->signing_key = $signingKey;

        $client->save();

        // Store the plain secret before it's hashed
        $plainSecret = $client->secret;

        return response()->json([
            'success' => true,
            'message' => 'API client created successfully',
            'data' => [
                'client_id' => $client->id,
                'client_secret' => $plainSecret,
                'signing_key' => $signingKey,
                'name' => $client->name,
                'created_at' => $client->created_at,
            ],
            'instructions' => [
                'token_url' => url('/oauth/token'),
                'grant_type' => 'client_credentials',
                'usage' => 'Use client_id and client_secret to obtain access tokens',
                'signing' => 'Use signing_key (not client_secret) to generate HMAC signatures for payload verification'
            ]
        ], 201);
    }

    /**
     * List all API clients for the authenticated user.
     */
    public function listClients(Request $request)
    {
        $user = Auth::user();

        $clients = $user->clients()
            ->where('password_client', false)
            ->where('personal_access_client', false)
            ->get()
            ->map(function ($client) {
                return [
                    'id' => $client->id,
                    'name' => $client->name,
                    'created_at' => $client->created_at,
                    'revoked' => $client->revoked,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $clients
        ]);
    }

    /**
     * Revoke (delete) an API client.
     */
    public function revokeClient(Request $request, $clientId)
    {
        $user = Auth::user();

        $client = $user->clients()->find($clientId);

        if (!$client) {
            return response()->json([
                'success' => false,
                'message' => 'Client not found'
            ], 404);
        }

        $client->delete();

        return response()->json([
            'success' => true,
            'message' => 'API client revoked successfully'
        ]);
    }

    /**
     * Generate signature for payload verification.
     * Uses the authenticated client's secret (retrieved from access token).
     */
    public function generateSignature(Request $request)
    {
        $request->validate([
            'payload' => 'required|array',
        ]);

        // Get the authenticated client from the access token
        $token = $request->user()->token();
        $client = $token->client;

        if (!$client) {
            return response()->json([
                'success' => false,
                'message' => 'Client not found'
            ], 404);
        }

        if (!$client->signing_key) {
            return response()->json([
                'success' => false,
                'message' => 'Signing key not configured for this client'
            ], 400);
        }

        $payload = json_encode($request->payload);
        $signature = hash_hmac('sha256', $payload, $client->signing_key);

        return response()->json([
            'success' => true,
            'signature' => $signature,
            'algorithm' => 'sha256',
            'payload' => $payload
        ]);
    }

    /**
     * Verify signature for incoming webhook/API requests.
     * Uses the authenticated client's secret (retrieved from access token).
     */
    public function verifySignature(Request $request)
    {
        $request->validate([
            'payload' => 'required|array',
            'signature' => 'required|string',
        ]);

        // Get the authenticated client from the access token
        $token = $request->user()->token();
        $client = $token->client;

        if (!$client) {
            return response()->json([
                'success' => false,
                'message' => 'Client not found'
            ], 404);
        }

        if (!$client->signing_key) {
            return response()->json([
                'success' => false,
                'message' => 'Signing key not configured for this client'
            ], 400);
        }

        $payload = json_encode($request->payload);
        $expectedSignature = hash_hmac('sha256', $payload, $client->signing_key);

        $isValid = hash_equals($expectedSignature, $request->signature);

        return response()->json([
            'success' => true,
            'valid' => $isValid,
            'message' => $isValid ? 'Signature is valid' : 'Signature is invalid'
        ]);
    }
}
