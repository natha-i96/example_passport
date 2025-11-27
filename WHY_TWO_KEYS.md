# Important: Why We Use Separate Keys for OAuth and Signatures

## The Problem You Discovered ✅

You correctly identified that **Passport hashes the `client_secret`** when storing it in the database using bcrypt. This means:

```php
// ❌ This WILL NOT WORK for HMAC signatures
$signature = hash_hmac('sha256', $payload, $client->secret);
// $client->secret is hashed (e.g., "$2y$10$xyz...") - can't be used for HMAC!
```

## The Solution ✅

We now use **TWO separate keys**:

### 1. Client Secret (OAuth2 Authentication)

```
Purpose:    Get access tokens
Usage:      POST /oauth/token with client_id + client_secret
Storage:    Hashed in database (bcrypt)
Can verify: Yes, using hash comparison
Can use:    Only for OAuth2 token generation
```

### 2. Signing Key (HMAC Signatures)

```
Purpose:    Generate/verify payload signatures
Usage:      HMAC-SHA256 for webhooks and data integrity
Storage:    Plain text in database (must be retrievable)
Can verify: Yes, by regenerating signature and comparing
Can use:    For any HMAC signature operations
```

## Database Schema

### Migration Added

```php
// database/migrations/2025_11_27_000001_add_signing_key_to_oauth_clients.php
Schema::table('oauth_clients', function (Blueprint $table) {
    $table->string('signing_key', 64)->nullable()->after('secret');
});
```

### oauth_clients Table

```
+-------------------+------------------+
| Column            | Purpose          |
+-------------------+------------------+
| id                | Client ID        |
| secret            | OAuth (HASHED)   |
| signing_key       | HMAC (PLAIN)     |
| name              | Client name      |
+-------------------+------------------+
```

## Updated API Response

When creating a client, you now receive BOTH keys:

```json
{
  "data": {
    "client_id": "9c8e...",
    "client_secret": "abc123...", // ← Use for OAuth2 tokens
    "signing_key": "xyz789...", // ← Use for HMAC signatures
    "name": "My Application"
  },
  "instructions": {
    "usage": "Use client_id and client_secret to obtain access tokens",
    "signing": "Use signing_key (NOT client_secret) for HMAC signatures"
  }
}
```

## Usage Examples

### ✅ Correct: Get Access Token (use client_secret)

```bash
curl -X POST http://localhost:8081/oauth/token \
  -d "grant_type=client_credentials" \
  -d "client_id=YOUR_CLIENT_ID" \
  -d "client_secret=YOUR_CLIENT_SECRET"
```

### ✅ Correct: Generate Signature (use signing_key)

```php
$payload = json_encode(['order_id' => '12345', 'amount' => 100.50]);
$signature = hash_hmac('sha256', $payload, $signingKey);
```

### ❌ Wrong: Don't use client_secret for signatures

```php
// This will NOT work - client_secret is hashed!
$signature = hash_hmac('sha256', $payload, $clientSecret);
```

## How Server Verifies Signatures

```php
// 1. Client sends request with access token
POST /api/signature/verify
Authorization: Bearer {access_token}

// 2. Server extracts client from token
$token = $request->user()->token();
$client = $token->client;

// 3. Server uses SIGNING_KEY from database (not secret)
$expectedSignature = hash_hmac('sha256', $payload, $client->signing_key);

// 4. Compare signatures
$isValid = hash_equals($expectedSignature, $receivedSignature);
```

## Security Benefits

### 1. Defense in Depth

- If database is compromised, OAuth secrets are hashed
- Attacker cannot use hashed secrets to get tokens
- Signing keys are separate and can be rotated independently

### 2. Best Practice Separation

- OAuth2 spec requires secret hashing
- HMAC requires plain text keys
- Separating them follows industry standards

### 3. Easier Key Rotation

- Can rotate OAuth secret without affecting signatures
- Can rotate signing key without affecting authentication
- No coordination needed between the two

## Migration Steps

Run after rebuilding Docker containers:

```powershell
# Run the new migration
docker-compose exec app php artisan migrate

# Now create clients - they will have both keys
docker-compose exec app php artisan passport:client --client
```

## Client Integration Checklist

When you receive credentials, store them as:

```env
# .env file
PAYMENT_API_CLIENT_ID=9c8e7f6d-5a4b-3c2d-1e0f-9a8b7c6d5e4f
PAYMENT_API_CLIENT_SECRET=abc123...  # For OAuth2 only
PAYMENT_API_SIGNING_KEY=xyz789...     # For HMAC only
```

Remember:

- ✅ Use `CLIENT_SECRET` for getting access tokens
- ✅ Use `SIGNING_KEY` for generating/verifying signatures
- ❌ Never use `CLIENT_SECRET` for signatures (it's hashed!)
- ❌ Never use `SIGNING_KEY` for OAuth (won't work)

## Summary

Your observation was **100% correct**! Passport does hash the secret, which breaks HMAC signatures. The solution is to maintain two separate keys:

1. **client_secret** → OAuth2 (hashed)
2. **signing_key** → HMAC (plain text)

This is a common pattern in production APIs and follows security best practices.
