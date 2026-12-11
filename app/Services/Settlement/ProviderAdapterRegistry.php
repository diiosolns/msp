<?php

namespace App\Services\Settlement;

use App\Models\Tenancy\TenantIntegration;

/**
 * Resolves the adapter for an integration's provider from config('settlement.adapters'). Production ships with
 * no adapters because no provider contract or credential has been supplied; callbacks then fail closed.
 * Tests bind an adapter class into the config at runtime (tests/Support only).
 */
final class ProviderAdapterRegistry
{
    public function for(TenantIntegration $integration): ProviderAdapter
    {
        $class = config('settlement.adapters.' . strtolower((string) $integration->provider));
        if (!is_string($class) || !class_exists($class)) {
            throw new ProviderVerificationFailed('No verified adapter is configured for provider "' . $integration->provider . '".');
        }
        $adapter = app($class);
        if (!$adapter instanceof ProviderAdapter) {
            throw new ProviderVerificationFailed('Configured adapter does not implement the provider contract.');
        }
        return $adapter;
    }
}
