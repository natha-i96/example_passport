# Advanced API Security Implementation Guide

## 1. Rate Limiting with Redis

### Install Redis Package

```bash
docker-compose exec app composer require predis/predis
```

### Configure Rate Limiting Middleware

```php
// app/Http/Middleware/CustomThrottle.php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Redis;
use Illuminate\Http\Request;

class CustomThrottle
{
    public function handle(Request $request, Closure $next, $maxAttempts = 60, $decayMinutes = 1)
    {
        $key = $this->resolveRequestSignature($request);

        $attempts = Redis::incr($key);

        if ($attempts === 1) {
            Redis::expire($key, $decayMinutes * 60);
        }

        if ($attempts > $maxAttempts) {
            return response()->json([
                'message' => 'Too many requests',
                'retry_after' => Redis::ttl($key)
            ], 429)->header('Retry-After', Redis::ttl($key));
        }

        return $next($request);
    }

    protected function resolveRequestSignature(Request $request)
    {
        return sha1(
            $request->method() . '|' .
            $request->server('SERVER_NAME') . '|' .
            $request->path() . '|' .
            $request->ip()
        );
    }
}
```

## 2. Request Signing & Replay Protection

### Create Middleware

```php
// app/Http/Middleware/ValidateRequestSignature.php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ValidateRequestSignature
{
    public function handle(Request $request, Closure $next)
    {
        // Get headers
        $timestamp = $request->header('X-Timestamp');
        $nonce = $request->header('X-Nonce');
        $signature = $request->header('X-Signature');

        // Validate presence
        if (!$timestamp || !$nonce || !$signature) {
            return response()->json(['error' => 'Missing security headers'], 401);
        }

        // Validate timestamp (5 minute window)
        if (abs(time() - $timestamp) > 300) {
            return response()->json(['error' => 'Request expired'], 401);
        }

        // Check for replay attack
        $nonceKey = "nonce:{$nonce}";
        if (Cache::has($nonceKey)) {
            return response()->json(['error' => 'Duplicate request detected'], 401);
        }

        // Get client from token
        $token = $request->user()->token();
        $client = $token->client;

        // Build signature string
        $payload = json_encode($request->all());
        $signatureString = $timestamp . $nonce . $payload;
        $expectedSignature = hash_hmac('sha256', $signatureString, $client->signing_key);

        // Verify signature
        if (!hash_equals($expectedSignature, $signature)) {
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        // Store nonce for 10 minutes
        Cache::put($nonceKey, true, 600);

        return $next($request);
    }
}
```

### Client-Side Implementation

```php
// Generate secure request
$timestamp = time();
$nonce = \Illuminate\Support\Str::uuid()->toString();
$payload = json_encode(['order_id' => '12345', 'amount' => 100.50]);

$signatureString = $timestamp . $nonce . $payload;
$signature = hash_hmac('sha256', $signatureString, $signingKey);

$response = Http::withHeaders([
    'Authorization' => 'Bearer ' . $accessToken,
    'X-Timestamp' => $timestamp,
    'X-Nonce' => $nonce,
    'X-Signature' => $signature,
    'Content-Type' => 'application/json',
])->post('https://api.example.com/payments', json_decode($payload, true));
```

## 3. IP Whitelisting

### Create Middleware

```php
// app/Http/Middleware/RestrictIPAddress.php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RestrictIPAddress
{
    public function handle(Request $request, Closure $next)
    {
        // Get client from authenticated request
        $token = $request->user()->token();
        $client = $token->client;

        // Get allowed IPs for this client (from database or config)
        $allowedIPs = $client->allowed_ips ?? [];

        // If no restrictions, allow all
        if (empty($allowedIPs)) {
            return $next($request);
        }

        $clientIP = $request->ip();

        // Check if IP is in whitelist or matches CIDR range
        foreach ($allowedIPs as $allowedIP) {
            if ($this->ipMatches($clientIP, $allowedIP)) {
                return $next($request);
            }
        }

        // Log unauthorized access attempt
        \Log::channel('security')->warning('IP access denied', [
            'client_id' => $client->id,
            'ip' => $clientIP,
            'allowed_ips' => $allowedIPs,
        ]);

        return response()->json([
            'error' => 'Access denied from this IP address'
        ], 403);
    }

    protected function ipMatches($ip, $range)
    {
        // Direct match
        if ($ip === $range) {
            return true;
        }

        // CIDR notation check
        if (strpos($range, '/') !== false) {
            [$subnet, $bits] = explode('/', $range);
            $ip = ip2long($ip);
            $subnet = ip2long($subnet);
            $mask = -1 << (32 - $bits);
            $subnet &= $mask;
            return ($ip & $mask) == $subnet;
        }

        return false;
    }
}
```

### Migration to Add IP Whitelist

```php
// database/migrations/xxxx_add_allowed_ips_to_oauth_clients.php
Schema::table('oauth_clients', function (Blueprint $table) {
    $table->json('allowed_ips')->nullable()->after('signing_key');
});
```

## 4. Enhanced Audit Logging

### Create Audit Log Model

```php
// app/Models/AuditLog.php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = [
        'client_id',
        'user_id',
        'action',
        'resource_type',
        'resource_id',
        'ip_address',
        'user_agent',
        'request_data',
        'response_status',
        'response_data',
        'metadata',
        'performed_at',
    ];

    protected $casts = [
        'request_data' => 'array',
        'response_data' => 'array',
        'metadata' => 'array',
        'performed_at' => 'datetime',
    ];
}
```

### Migration

```php
// database/migrations/xxxx_create_audit_logs_table.php
Schema::create('audit_logs', function (Blueprint $table) {
    $table->id();
    $table->uuid('client_id')->nullable()->index();
    $table->unsignedBigInteger('user_id')->nullable()->index();
    $table->string('action')->index();
    $table->string('resource_type')->nullable()->index();
    $table->string('resource_id')->nullable()->index();
    $table->string('ip_address', 45);
    $table->string('user_agent', 500)->nullable();
    $table->json('request_data')->nullable();
    $table->integer('response_status')->nullable();
    $table->json('response_data')->nullable();
    $table->json('metadata')->nullable();
    $table->timestamp('performed_at');
    $table->timestamps();

    // Indexes for common queries
    $table->index(['client_id', 'performed_at']);
    $table->index(['action', 'performed_at']);
    $table->index('ip_address');
});
```

### Audit Middleware

```php
// app/Http/Middleware/AuditApiRequest.php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\AuditLog;

class AuditApiRequest
{
    public function handle(Request $request, Closure $next)
    {
        $startTime = microtime(true);

        $response = $next($request);

        $duration = microtime(true) - $startTime;

        // Get authenticated user/client
        $user = $request->user();
        $token = $user ? $user->token() : null;
        $client = $token ? $token->client : null;

        // Log the request
        AuditLog::create([
            'client_id' => $client?->id,
            'user_id' => $user?->id,
            'action' => $request->method() . ' ' . $request->path(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'request_data' => $this->sanitizeData($request->all()),
            'response_status' => $response->status(),
            'response_data' => $response->status() >= 400 ? json_decode($response->content(), true) : null,
            'metadata' => [
                'duration_ms' => round($duration * 1000, 2),
                'method' => $request->method(),
                'path' => $request->path(),
            ],
            'performed_at' => now(),
        ]);

        return $response;
    }

    protected function sanitizeData($data)
    {
        $sensitive = ['password', 'secret', 'token', 'api_key', 'signing_key'];

        array_walk_recursive($data, function (&$value, $key) use ($sensitive) {
            if (in_array(strtolower($key), $sensitive)) {
                $value = '***REDACTED***';
            }
        });

        return $data;
    }
}
```

## 5. Intrusion Detection System

### Create Detection Service

```php
// app/Services/IntrusionDetectionService.php
<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Notification;
use App\Notifications\SecurityAlertNotification;

class IntrusionDetectionService
{
    protected $thresholds = [
        'failed_auth' => 5,      // 5 failed attempts
        'rate_limit' => 10,      // 10 rate limit violations
        'invalid_signature' => 3, // 3 invalid signatures
    ];

    public function recordFailedAuth($clientId, $ip)
    {
        $key = "security:failed_auth:{$ip}:{$clientId}";
        $count = Redis::incr($key);
        Redis::expire($key, 3600); // 1 hour window

        if ($count >= $this->thresholds['failed_auth']) {
            $this->triggerAlert('failed_auth', $clientId, $ip, $count);
            $this->blockIP($ip, 3600); // Block for 1 hour
        }
    }

    public function recordRateLimitViolation($clientId, $ip)
    {
        $key = "security:rate_limit:{$ip}:{$clientId}";
        $count = Redis::incr($key);
        Redis::expire($key, 3600);

        if ($count >= $this->thresholds['rate_limit']) {
            $this->triggerAlert('rate_limit', $clientId, $ip, $count);
        }
    }

    public function recordInvalidSignature($clientId, $ip)
    {
        $key = "security:invalid_sig:{$ip}:{$clientId}";
        $count = Redis::incr($key);
        Redis::expire($key, 1800); // 30 minutes

        if ($count >= $this->thresholds['invalid_signature']) {
            $this->triggerAlert('invalid_signature', $clientId, $ip, $count);
            $this->blockIP($ip, 7200); // Block for 2 hours
        }
    }

    public function isIPBlocked($ip)
    {
        return Redis::exists("security:blocked_ip:{$ip}");
    }

    protected function blockIP($ip, $duration)
    {
        Redis::setex("security:blocked_ip:{$ip}", $duration, json_encode([
            'blocked_at' => now()->toISOString(),
            'expires_at' => now()->addSeconds($duration)->toISOString(),
        ]));

        \Log::channel('security')->error('IP blocked', [
            'ip' => $ip,
            'duration' => $duration,
        ]);
    }

    protected function triggerAlert($type, $clientId, $ip, $count)
    {
        \Log::channel('security')->critical("Security alert: {$type}", [
            'client_id' => $clientId,
            'ip' => $ip,
            'count' => $count,
            'timestamp' => now()->toISOString(),
        ]);

        // Send Slack notification
        if (config('services.slack.security_webhook')) {
            Notification::route('slack', config('services.slack.security_webhook'))
                ->notify(new SecurityAlertNotification($type, $clientId, $ip, $count));
        }
    }
}
```

### Use in Middleware

```php
// app/Http/Middleware/BlockMaliciousRequests.php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\IntrusionDetectionService;

class BlockMaliciousRequests
{
    protected $ids;

    public function __construct(IntrusionDetectionService $ids)
    {
        $this->ids = $ids;
    }

    public function handle(Request $request, Closure $next)
    {
        $ip = $request->ip();

        // Check if IP is blocked
        if ($this->ids->isIPBlocked($ip)) {
            return response()->json([
                'error' => 'Access denied. Your IP has been temporarily blocked due to suspicious activity.'
            ], 403);
        }

        return $next($request);
    }
}
```

## 6. Encrypted Database Fields

### Install Package

```bash
docker-compose exec app composer require spatie/laravel-encrypted-eloquent
```

### Use in Model

```php
// app/Models/Client.php (extend Passport Client)
<?php

namespace App\Models;

use Laravel\Passport\Client as PassportClient;
use Spatie\EncryptedEloquent\EncryptedModel;

class Client extends PassportClient
{
    use EncryptedModel;

    protected $encryptable = [
        'signing_key',
        'allowed_ips',
    ];
}
```

## 7. Security Headers Middleware

```php
// app/Http/Middleware/SecurityHeaders.php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        $response->headers->set('Content-Security-Policy', "default-src 'self'");
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');

        // API-specific headers
        $response->headers->set('X-API-Version', config('app.api_version', 'v1'));
        $response->headers->set('X-RateLimit-Limit', '60');

        return $response;
    }
}
```

## 8. Register All Middleware

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware) {
    $middleware->api([
        \App\Http\Middleware\SecurityHeaders::class,
        \App\Http\Middleware\BlockMaliciousRequests::class,
    ]);

    $middleware->alias([
        'audit' => \App\Http\Middleware\AuditApiRequest::class,
        'verify.signature' => \App\Http\Middleware\ValidateRequestSignature::class,
        'ip.restrict' => \App\Http\Middleware\RestrictIPAddress::class,
    ]);
})
```

## 9. Monitoring Dashboard Queries

```php
// Get failed authentication attempts
AuditLog::where('action', 'LIKE', '%auth%')
    ->where('response_status', 401)
    ->where('performed_at', '>=', now()->subDay())
    ->get();

// Get most active clients
AuditLog::select('client_id', DB::raw('count(*) as request_count'))
    ->groupBy('client_id')
    ->orderByDesc('request_count')
    ->limit(10)
    ->get();

// Get geographic distribution
AuditLog::select('ip_address', DB::raw('count(*) as count'))
    ->where('performed_at', '>=', now()->subWeek())
    ->groupBy('ip_address')
    ->get();

// Detect anomalies (requests from new IPs)
$client = Client::find($clientId);
$normalIPs = AuditLog::where('client_id', $clientId)
    ->where('performed_at', '>=', now()->subMonth())
    ->distinct('ip_address')
    ->pluck('ip_address');

$recentIPs = AuditLog::where('client_id', $clientId)
    ->where('performed_at', '>=', now()->subHour())
    ->distinct('ip_address')
    ->pluck('ip_address');

$newIPs = $recentIPs->diff($normalIPs);
```

## 10. Production Checklist

- [ ] Enable HTTPS/TLS 1.3
- [ ] Configure rate limiting
- [ ] Enable audit logging
- [ ] Set up monitoring alerts
- [ ] Implement IP whitelisting
- [ ] Enable request signing
- [ ] Configure Redis for caching
- [ ] Set up log aggregation (ELK, Splunk)
- [ ] Enable database encryption
- [ ] Configure backup strategy
- [ ] Set up WAF (Cloudflare, AWS WAF)
- [ ] Implement DDoS protection
- [ ] Configure security headers
- [ ] Set up intrusion detection
- [ ] Schedule security audits
- [ ] Document incident response plan
- [ ] Train team on security procedures
- [ ] Implement key rotation schedule
