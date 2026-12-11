<?php

namespace App\Services\Settlement;

use App\Models\Tenancy\TenantIntegration;

/**
 * The contract between the application and one payment provider. An adapter verifies a callback against the
 * integration's configured contract (signature scheme, secret, timestamp tolerance) and turns it into a
 * VerifiedProviderEvent. It must throw ProviderVerificationFailed for anything it cannot verify; it must not
 * trust tenant, amount or status values that are not covered by the signature.
 */
interface ProviderAdapter
{
    /** @param array<string, string> $headers lower-case header names */
    public function verifyCallback(TenantIntegration $integration, array $headers, string $rawBody): VerifiedProviderEvent;
}
