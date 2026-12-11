<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Business rules an institution configures in Settings (tenant_settings, {"value": ...}),
 * falling back to installation defaults in config/loans.php and config/kyc.php.
 */
final class TenantPolicy
{
    private const DEFAULTS = [
        'loans.approval_levels' => 'loans.approval_levels',
        'loans.require_appraisal' => 'loans.require_appraisal',
        'kyc.owner_override' => 'kyc.owner_override',
        'kyc.legacy_verified_eligible' => 'kyc.legacy_verified_eligible',
    ];

    public static function installationDefault(string $key): mixed
    {
        return isset(self::DEFAULTS[$key]) ? config(self::DEFAULTS[$key]) : null;
    }

    public static function get(int $tenantId, string $key): mixed
    {
        $raw = DB::table('tenant_settings')->where('tenant_id', $tenantId)->where('setting_key', $key)->value('setting_value');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded) && array_key_exists('value', $decoded) && $decoded['value'] !== null) {
            return $decoded['value'];
        }
        return self::installationDefault($key);
    }

    public static function approvalLevels(int $tenantId): int
    {
        return max(1, min(10, (int) self::get($tenantId, 'loans.approval_levels')));
    }

    public static function requireAppraisal(int $tenantId): bool
    {
        return filter_var(self::get($tenantId, 'loans.require_appraisal'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function kycOwnerOverride(int $tenantId): bool
    {
        return filter_var(self::get($tenantId, 'kyc.owner_override'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function legacyVerifiedEligible(int $tenantId): bool
    {
        return filter_var(self::get($tenantId, 'kyc.legacy_verified_eligible'), FILTER_VALIDATE_BOOLEAN);
    }
}
