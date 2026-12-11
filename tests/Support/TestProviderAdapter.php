<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Tenancy\TenantIntegration;
use App\Services\Settlement\ProviderAdapter;
use App\Services\Settlement\ProviderVerificationFailed;
use App\Services\Settlement\VerifiedProviderEvent;
use Illuminate\Support\Facades\Crypt;

/**
 * TEST ONLY. A stand-in provider contract used because no real provider contract or sandbox credential was
 * supplied: HMAC-SHA256 over "{timestamp}.{raw body}" with the integration's encrypted webhook secret, sent as
 * X-Test-Timestamp / X-Test-Signature, and a timestamp tolerance. Registered into config at runtime by tests;
 * never referenced from application code or config files.
 */
final class TestProviderAdapter implements ProviderAdapter
{
    public function verifyCallback(TenantIntegration $integration, array $headers, string $rawBody): VerifiedProviderEvent
    {
        $credentials = json_decode(Crypt::decryptString((string) $integration->getRawOriginal('encrypted_credentials')), true);
        $secret = is_array($credentials) ? (string) ($credentials['webhook_secret'] ?? '') : '';
        $timestamp = $headers['x-test-timestamp'] ?? '';
        $signature = $headers['x-test-signature'] ?? '';
        if ($secret === '' || !ctype_digit($timestamp) || $signature === '') {
            throw new ProviderVerificationFailed('Missing signature material.');
        }
        if (abs(time() - (int) $timestamp) > (int) config('settlement.callback_tolerance_seconds', 300)) {
            throw new ProviderVerificationFailed('Signature timestamp outside tolerance.');
        }
        if (!hash_equals(hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret), $signature)) {
            throw new ProviderVerificationFailed('Signature mismatch.');
        }
        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            throw new ProviderVerificationFailed('Body is not JSON.');
        }
        return new VerifiedProviderEvent((string) ($data['event_id'] ?? ''), (string) ($data['type'] ?? ''), (string) ($data['reference'] ?? ''),
            isset($data['provider_reference']) ? (string) $data['provider_reference'] : null, (string) ($data['amount'] ?? ''),
            (string) ($data['currency'] ?? ''), (string) ($data['direction'] ?? ''), $data['failure_reason'] ?? null);
    }

    public static function sign(string $secret, string $body, ?int $timestamp = null): array
    {
        $timestamp ??= time();
        return ['X-Test-Timestamp' => (string) $timestamp, 'X-Test-Signature' => hash_hmac('sha256', $timestamp . '.' . $body, $secret)];
    }
}
