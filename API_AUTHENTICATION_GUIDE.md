# Laravel Passport API Authentication Guide

## Overview

This API uses Laravel Passport with Client Credentials Grant for secure machine-to-machine authentication. Users can generate API credentials (client_id and client_secret) to access the API and create signatures for payload verification.

## Setup Complete ✅

### Installed Components:

- Laravel Passport v13.4.1
- OAuth2 Server with Client Credentials Grant
- API Client Management System
- Signature Generation & Verification

## Getting Started

### 1. Start Docker Containers

```powershell
# Rebuild with PHP 8.3
docker-compose build app

# Start all containers
docker-compose up -d

# Run migrations
docker-compose exec app php artisan migrate

# Install Passport (generates encryption keys)
docker-compose exec app php artisan passport:install

# Create a client credentials client (for testing)
docker-compose exec app php artisan passport:client --client
```

## API Endpoints

### Authentication Flow

#### Step 1: Create API Client (Web Dashboard)

**Endpoint:** `POST /api/clients`  
**Authentication:** Required (web session)  
**Description:** Generate client_id and client_secret for API access

**Request:**

```json
{
  "name": "My Application"
}
```

**Response:**

```json
{
  "success": true,
  "message": "API client created successfully",
  "data": {
    "client_id": "9c8e7f6d-5a4b-3c2d-1e0f-9a8b7c6d5e4f",
    "client_secret": "abcdef123456...secret",
    "signing_key": "xyz789...key",
    "name": "My Application",
    "created_at": "2025-11-27T13:00:00.000000Z"
  },
  "instructions": {
    "token_url": "http://localhost:8081/oauth/token",
    "grant_type": "client_credentials",
    "usage": "Use client_id and client_secret to obtain access tokens",
    "signing": "Use signing_key (not client_secret) to generate HMAC signatures"
  }
}
```

⚠️ **Important:**

- Save **both** `client_secret` and `signing_key` securely. They cannot be retrieved again!
- **`client_secret`** is for OAuth token generation (hashed in database)
- **`signing_key`** is for HMAC payload signatures (stored plain text)
- Never use `client_secret` for signatures - it's hashed and won't work!

#### Step 2: Get Access Token

**Endpoint:** `POST /oauth/token`  
**Authentication:** None (uses client credentials)  
**Description:** Exchange client credentials for an access token

**Request:**

```bash
curl -X POST http://localhost:8081/oauth/token \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "grant_type=client_credentials" \
  -d "client_id=YOUR_CLIENT_ID" \
  -d "client_secret=YOUR_CLIENT_SECRET" \
  -d "scope=*"
```

**Response:**

```json
{
  "token_type": "Bearer",
  "expires_in": 31536000,
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGc..."
}
```

#### Step 3: Use Access Token

**Authentication:** Bearer Token  
**Description:** Include the access token in all API requests

**Example:**

```bash
curl -X GET http://localhost:8081/api/user \
  -H "Authorization: Bearer YOUR_ACCESS_TOKEN" \
  -H "Accept: application/json"
```

### Client Management

#### List All Clients

**Endpoint:** `GET /api/clients`  
**Authentication:** Required (Bearer Token)

**Response:**

```json
{
  "success": true,
  "data": [
    {
      "id": "9c8e7f6d-5a4b-3c2d-1e0f-9a8b7c6d5e4f",
      "name": "My Application",
      "created_at": "2025-11-27T13:00:00.000000Z",
      "revoked": false
    }
  ]
}
```

#### Revoke Client

**Endpoint:** `DELETE /api/clients/{clientId}`  
**Authentication:** Required (Bearer Token)

**Response:**

```json
{
  "success": true,
  "message": "API client revoked successfully"
}
```

### Signature Generation & Verification

### Signature Generation & Verification

⚠️ **Security Best Practice:** The client secret is NEVER sent in API requests. The server retrieves it securely from the access token.

#### Generate Signature

**Endpoint:** `POST /api/signature/generate`  
**Authentication:** Required (Bearer Token)  
**Description:** Generate HMAC-SHA256 signature using your client's secret (retrieved from access token)

**Request:**

```json
{
  "payload": {
    "order_id": "12345",
    "amount": 100.5,
    "currency": "USD"
  }
}
```

**Response:**

```json
{
  "success": true,
  "signature": "a3f5b2c8d9e7f1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d7e8f9a0b1c2d3e4f5a6",
  "algorithm": "sha256",
  "payload": "{\"order_id\":\"12345\",\"amount\":100.5,\"currency\":\"USD\"}"
}
```

#### Verify Signature

**Endpoint:** `POST /api/signature/verify`  
**Authentication:** Required (Bearer Token)  
**Description:** Verify a signature against a payload using your client's secret

**Request:**

```json
{
  "payload": {
    "order_id": "12345",
    "amount": 100.5,
    "currency": "USD"
  },
  "signature": "a3f5b2c8d9e7f1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d7e8f9a0b1c2d3e4f5a6"
}
```

**Response:**

```json
{
  "success": true,
  "valid": true,
  "message": "Signature is valid"
}
```

## Integration Examples

### PHP Example

```php
<?php

// Step 1: Get Access Token
$ch = curl_init('http://localhost:8081/oauth/token');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'grant_type' => 'client_credentials',
    'client_id' => 'YOUR_CLIENT_ID',
    'client_secret' => 'YOUR_CLIENT_SECRET',
    'scope' => '*'
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$response = json_decode(curl_exec($ch), true);
$accessToken = $response['access_token'];
curl_close($ch);

// Step 2: Make API Request
$ch = curl_init('http://localhost:8081/api/user');
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $accessToken,
    'Accept: application/json'
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$userData = json_decode(curl_exec($ch), true);
curl_close($ch);

// Step 3: Generate Signature for Webhooks (use signing_key, NOT client_secret)
$payload = ['order_id' => '12345', 'amount' => 100.50];
$signature = hash_hmac('sha256', json_encode($payload), 'YOUR_SIGNING_KEY');
```

### JavaScript/Node.js Example

```javascript
const axios = require("axios");

// Step 1: Get Access Token
async function getAccessToken() {
  const response = await axios.post(
    "http://localhost:8081/oauth/token",
    new URLSearchParams({
      grant_type: "client_credentials",
      client_id: "YOUR_CLIENT_ID",
      client_secret: "YOUR_CLIENT_SECRET",
      scope: "*",
    })
  );
  return response.data.access_token;
}

// Step 2: Make API Request
async function getUser() {
  const token = await getAccessToken();
  const response = await axios.get("http://localhost:8081/api/user", {
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: "application/json",
    },
  });
  return response.data;
}

// Step 3: Generate Signature (use signing_key, NOT client_secret)
const crypto = require("crypto");
function generateSignature(payload, signingKey) {
  return crypto
    .createHmac("sha256", signingKey)
    .update(JSON.stringify(payload))
    .digest("hex");
}
```

### Python Example

```python
import requests
import hmac
import hashlib
import json

# Step 1: Get Access Token
def get_access_token(client_id, client_secret):
    response = requests.post('http://localhost:8081/oauth/token', data={
        'grant_type': 'client_credentials',
        'client_id': client_id,
        'client_secret': client_secret,
        'scope': '*'
    })
    return response.json()['access_token']

# Step 2: Make API Request
def get_user(access_token):
    headers = {
        'Authorization': f'Bearer {access_token}',
        'Accept': 'application/json'
    }
    response = requests.get('http://localhost:8081/api/user', headers=headers)
    return response.json()

# Step 3: Generate Signature (use signing_key, NOT client_secret)
def generate_signature(payload, signing_key):
    payload_json = json.dumps(payload, separators=(',', ':'))
    signature = hmac.new(
        signing_key.encode(),
        payload_json.encode(),
        hashlib.sha256
    ).hexdigest()
    return signature
    ).hexdigest()
    return signature
```

## Security Best Practices

### 1. Understanding Two Separate Keys

**🔑 Client Secret (for OAuth2 authentication):**

- Used **only** to obtain access tokens from `/oauth/token`
- **Hashed** (bcrypt) when stored in database
- Cannot be used for HMAC signatures (hashing is one-way)
- Think of it like a password

**🔐 Signing Key (for HMAC signatures):**

- Used to generate/verify HMAC-SHA256 signatures
- Stored as **plain text** in database (must be retrievable)
- Used for webhook verification and data integrity
- Think of it like an API signature key

**Why Two Keys?**

- OAuth2 requires hashing secrets for security (prevents exposure if DB is compromised)
- HMAC requires plain text keys to work (symmetric encryption)
- Separating them follows security best practices

### 2. Protect Both Keys

- Never commit client secrets or signing keys to version control
- Store both in environment variables or secure vaults (AWS Secrets Manager, HashiCorp Vault)
- Rotate keys regularly (recommended: every 90 days)
- Use different keys for different environments (dev/staging/prod)
- Implement key versioning for zero-downtime rotation
- Audit key access and usage logs

### 3. Use HTTPS in Production

- All API requests must use HTTPS (TLS 1.2 or higher)
- Never send credentials over HTTP
- Implement HTTP Strict Transport Security (HSTS)
- Use valid SSL certificates from trusted CA
- Enable certificate pinning for mobile apps
- Implement Perfect Forward Secrecy (PFS)

### 4. Token Management

- Store access tokens securely (encrypted storage, secure cookies, httpOnly)
- Implement token refresh logic before expiration
- Revoke tokens when no longer needed
- Set appropriate token expiration times (shorter for sensitive operations)
- Implement token blacklisting for compromised tokens
- Use short-lived tokens (15-60 minutes) with refresh tokens
- Clear tokens on logout or session end

### 5. Signature Verification

- Always verify signatures on incoming webhooks
- Use constant-time comparison (`hash_equals()`) to prevent timing attacks
- Include timestamp in payload to prevent replay attacks (validate within 5 minutes)
- Include nonce/request ID to prevent duplicate processing
- Validate payload structure before processing
- Log signature verification failures for security monitoring

### 6. Rate Limiting & Throttling

```php
// Example: Implement rate limiting in routes
Route::middleware(['auth:api', 'throttle:60,1'])->group(function () {
    // 60 requests per minute per user
});

Route::middleware(['throttle:10,1'])->group(function () {
    // 10 token requests per minute per IP
    Route::post('/oauth/token');
});
```

**Best Practices:**

- Implement rate limiting on all endpoints (especially `/oauth/token`)
- Use different limits for authenticated vs unauthenticated requests
- Return `429 Too Many Requests` with `Retry-After` header
- Implement exponential backoff for repeated violations
- Monitor for distributed attacks across multiple IPs
- Use Redis or Memcached for distributed rate limiting

### 7. IP Whitelisting & Geolocation

```php
// Example: Restrict API access to specific IPs
$allowedIPs = ['192.168.1.100', '10.0.0.0/8'];
if (!in_array($request->ip(), $allowedIPs)) {
    abort(403, 'Access denied from this IP');
}

// Example: Block requests from high-risk countries
$blockedCountries = ['XX', 'YY'];
if (in_array(geoip($request->ip())->country, $blockedCountries)) {
    abort(403, 'Access denied from your location');
}
```

**Recommendations:**

- Implement IP whitelisting for sensitive operations
- Use geolocation to detect anomalous access patterns
- Allow users to configure IP restrictions per client
- Log all access attempts with IP and location data

### 8. Request Signing & Replay Protection

```php
// Server-side: Validate timestamp and nonce
$timestamp = $request->header('X-Timestamp');
$nonce = $request->header('X-Nonce');

// Reject if older than 5 minutes
if (abs(time() - $timestamp) > 300) {
    abort(401, 'Request expired');
}

// Reject if nonce already used (check Redis/cache)
if (Cache::has("nonce:{$nonce}")) {
    abort(401, 'Duplicate request');
}

// Store nonce for 10 minutes
Cache::put("nonce:{$nonce}", true, 600);
```

**Implementation:**

- Include timestamp in every request
- Use nonce/UUID to prevent replay attacks
- Implement idempotency keys for POST/PUT requests
- Verify signature includes timestamp and nonce
- Reject requests older than threshold (5 minutes)

### 9. Input Validation & Sanitization

```php
// Example: Strict validation rules
$request->validate([
    'amount' => 'required|numeric|min:0.01|max:999999.99',
    'currency' => 'required|string|size:3|in:USD,EUR,GBP',
    'order_id' => 'required|string|max:50|regex:/^[a-zA-Z0-9_-]+$/',
    'callback_url' => 'nullable|url|max:255|regex:/^https:\/\//',
]);

// Sanitize output
return response()->json([
    'order_id' => htmlspecialchars($order->id, ENT_QUOTES, 'UTF-8'),
    'amount' => number_format($order->amount, 2, '.', ''),
]);
```

**Best Practices:**

- Validate all inputs (type, format, range, length)
- Use whitelists instead of blacklists
- Sanitize user-provided data before storage
- Escape output data to prevent XSS
- Reject unexpected fields in JSON payloads
- Implement content-type validation

### 10. Webhook Security

```php
// Enhanced webhook signature with metadata
$payload = [
    'event' => 'payment.success',
    'data' => $paymentData,
    'timestamp' => time(),
    'webhook_id' => Str::uuid(),
];

$toSign = json_encode($payload) . $timestamp . $webhookId;
$signature = hash_hmac('sha256', $toSign, $signingKey);

// Send with security headers
$headers = [
    'Content-Type: application/json',
    'X-Signature: ' . $signature,
    'X-Timestamp: ' . $timestamp,
    'X-Webhook-ID: ' . $webhookId,
    'User-Agent: YourAPI/1.0',
];
```

**Webhook Best Practices:**

- Use HTTPS for webhook URLs only
- Implement retry logic with exponential backoff (3-5 attempts)
- Sign entire payload including timestamp
- Implement webhook event logging
- Allow webhook URL verification before activation
- Support webhook secret rotation
- Provide webhook testing/replay functionality
- Implement webhook delivery status dashboard

### 11. Monitoring & Alerting

```php
// Example: Log security events
Log::channel('security')->warning('Failed authentication attempt', [
    'client_id' => $clientId,
    'ip' => $request->ip(),
    'user_agent' => $request->userAgent(),
    'timestamp' => now(),
]);

// Example: Real-time alerts
if ($failedAttempts > 5) {
    Notification::route('slack', env('SECURITY_SLACK_WEBHOOK'))
        ->notify(new SuspiciousActivityDetected($clientId, $request->ip()));
}
```

**Implement:**

- Log all authentication attempts (success and failures)
- Monitor for brute force attacks (failed login patterns)
- Alert on unusual activity (geographic anomalies, time patterns)
- Track API usage patterns per client
- Monitor rate limit violations
- Set up real-time alerts (Slack, PagerDuty, email)
- Implement automated IP blocking for repeated violations
- Create security dashboards for visualization

### 12. Encryption at Rest

```php
// Example: Encrypt sensitive data in database
use Illuminate\Support\Facades\Crypt;

// Store encrypted
$client->signing_key = Crypt::encryptString($signingKey);

// Retrieve decrypted
$signingKey = Crypt::decryptString($client->signing_key);
```

**Recommendations:**

- Encrypt signing keys in database
- Use Laravel's encryption for sensitive fields
- Implement application-level encryption (AES-256)
- Store encryption keys in secure key management system
- Rotate encryption keys periodically
- Enable database encryption at rest (MySQL/PostgreSQL features)

### 13. Scope & Permission Management

```php
// Example: Define granular scopes
Passport::tokensCan([
    'payments:read' => 'View payments',
    'payments:create' => 'Create payments',
    'payments:refund' => 'Refund payments',
    'webhooks:manage' => 'Manage webhooks',
    'reports:read' => 'Access reports',
]);

// Protect routes with specific scopes
Route::middleware(['auth:api', 'scopes:payments:create'])->group(function () {
    Route::post('/payments', [PaymentController::class, 'create']);
});
```

**Best Practices:**

- Implement granular scopes (read, write, delete per resource)
- Follow principle of least privilege
- Allow users to select scopes during client creation
- Display scope permissions clearly in UI
- Audit scope usage regularly
- Implement scope inheritance and dependencies

### 14. Audit Logging & Compliance

```php
// Example: Comprehensive audit log
AuditLog::create([
    'client_id' => $client->id,
    'user_id' => $user->id,
    'action' => 'payment.created',
    'resource_type' => 'Payment',
    'resource_id' => $payment->id,
    'ip_address' => $request->ip(),
    'user_agent' => $request->userAgent(),
    'request_data' => $request->except(['password', 'secret']),
    'response_status' => 201,
    'metadata' => ['amount' => $payment->amount],
]);
```

**Compliance Requirements:**

- Log all API access (who, what, when, where)
- Store logs immutably (append-only)
- Retain logs per compliance requirements (PCI DSS: 1 year minimum)
- Implement log anonymization for GDPR
- Provide audit trail export for compliance
- Monitor for suspicious patterns automatically
- Implement tamper-proof logging

### 15. Security Headers

```php
// Example: Add security headers to API responses
return response()->json($data)->withHeaders([
    'X-Content-Type-Options' => 'nosniff',
    'X-Frame-Options' => 'DENY',
    'X-XSS-Protection' => '1; mode=block',
    'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
    'Content-Security-Policy' => "default-src 'self'",
    'Referrer-Policy' => 'strict-origin-when-cross-origin',
    'Permissions-Policy' => 'geolocation=(), microphone=(), camera=()',
]);
```

### 16. Incident Response Plan

**Prepare for security incidents:**

- Document key revocation procedures
- Create runbooks for common security incidents
- Maintain emergency contact list
- Implement automated incident response workflows
- Conduct regular security drills
- Have rollback procedures ready
- Maintain security incident log
- Define SLAs for incident response

### 17. Regular Security Audits

**Conduct periodic reviews:**

- Perform penetration testing quarterly
- Review and rotate API keys every 90 days
- Audit user permissions and access logs monthly
- Update dependencies regularly (check for CVEs)
- Scan code for security vulnerabilities (SAST/DAST)
- Review third-party integrations security
- Conduct security training for developers

### 18. API Versioning & Deprecation

```php
// Example: Version your API
Route::prefix('v1')->group(function () {
    Route::post('/payments', [PaymentController::class, 'create']);
});

// Sunset header for deprecated endpoints
return response()->json($data)->header(
    'Sunset',
    'Sat, 31 Dec 2025 23:59:59 GMT'
);
```

**Best Practices:**

- Version API endpoints (v1, v2)
- Maintain backward compatibility
- Provide deprecation notices in advance (6-12 months)
- Include Sunset header for deprecated endpoints
- Document migration paths clearly
- Support multiple versions simultaneously
- Always verify signatures on incoming webhooks
- Use constant-time comparison to prevent timing attacks
- Include timestamp in payload to prevent replay attacks

### 5. Rate Limiting

- Implement rate limiting on token endpoint
- Monitor for suspicious activity
- Use API keys with appropriate scopes

## Webhook Integration

### Sending Webhooks with Signature

```php
// Server-side: Generate signature
$payload = [
    'event' => 'payment.success',
    'order_id' => '12345',
    'amount' => 100.50,
    'timestamp' => time()
];

$signature = hash_hmac('sha256', json_encode($payload), $clientSecret);

// Send webhook
$ch = curl_init('https://client-webhook-url.com/webhook');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'X-Signature: ' . $signature
]);
curl_exec($ch);
```

### Receiving Webhooks with Signature Verification

```php
// Client-side: Verify signature
$receivedPayload = file_get_contents('php://input');
$receivedSignature = $_SERVER['HTTP_X_SIGNATURE'];

$expectedSignature = hash_hmac('sha256', $receivedPayload, $yourClientSecret);

if (hash_equals($expectedSignature, $receivedSignature)) {
    // Signature is valid, process webhook
    $data = json_decode($receivedPayload, true);
    // Process the data...
} else {
    // Invalid signature, reject webhook
    http_response_code(401);
    echo 'Invalid signature';
}
```

## Troubleshooting

### Common Issues

#### 1. "Unauthenticated" Error

- Ensure access token is included in Authorization header
- Check token hasn't expired
- Verify Bearer token format: `Bearer YOUR_TOKEN`

#### 2. "Invalid Client" Error

- Verify client_id and client_secret are correct
- Check client hasn't been revoked
- Ensure client exists in database

#### 3. Signature Verification Fails

- Ensure payload is JSON encoded without spaces
- Use exact same payload order for verification
- Check secret key is correct
- Use constant-time comparison

## Database Tables

Passport creates the following tables:

- `oauth_clients` - API clients
- `oauth_access_tokens` - Active access tokens
- `oauth_refresh_tokens` - Refresh tokens
- `oauth_auth_codes` - Authorization codes
- `oauth_personal_access_clients` - Personal access clients

## Support & Documentation

- Laravel Passport Docs: https://laravel.com/docs/12.x/passport
- OAuth2 Specification: https://oauth.net/2/
- JWT Tokens: https://jwt.io/

## Next Steps

1. Rebuild Docker containers with PHP 8.3
2. Run migrations to create Passport tables
3. Install Passport to generate encryption keys
4. Create first API client via Artisan command
5. Test token generation and API access
6. Implement client management UI in your dashboard
7. Add rate limiting and monitoring
8. Configure token lifetimes in AppServiceProvider
