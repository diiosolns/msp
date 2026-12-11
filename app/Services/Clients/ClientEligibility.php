<?php

declare(strict_types=1);

namespace App\Services\Clients;

use App\Support\TenantPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * V1 credit rule (docs/V1_CLIENTS_KYC_LENDING.md): a client may be submitted for, approved for and disbursed
 * a loan only when the client status is "active" and KYC is "approved". Legacy "verified" KYC counts only
 * when the institution enables kyc.legacy_verified_eligible (decision D-13); the record itself is never changed.
 */
final class ClientEligibility
{
    public static function kycApproved(int $tenantId, ?string $kycStatus): bool
    {
        return $kycStatus === 'approved'
            || ($kycStatus === 'verified' && TenantPolicy::legacyVerifiedEligible($tenantId));
    }

    /** @return list<string> reasons the client is not eligible; empty when eligible */
    public static function creditReasons(int $tenantId, int $clientId): array
    {
        $client = DB::table('client_profiles')->where('tenant_id', $tenantId)->where('id', $clientId)
            ->first(['status', 'kyc_status']);
        if (!$client) return ['Client not found in this institution.'];
        $reasons = [];
        if ($client->status !== 'active') $reasons[] = "Client status is \"{$client->status}\"; an active client is required.";
        if (!self::kycApproved($tenantId, $client->kyc_status)) {
            $reasons[] = $client->kyc_status === 'verified'
                ? 'Client KYC is a legacy "verified" record; review it under the KYC workflow before lending.'
                : "Client KYC is \"{$client->kyc_status}\"; approved KYC is required.";
        }
        return $reasons;
    }

    public static function assertCredit(int $tenantId, int $clientId, string $field = 'client_id'): void
    {
        $reasons = self::creditReasons($tenantId, $clientId);
        if ($reasons !== []) throw ValidationException::withMessages([$field => implode(' ', $reasons)]);
    }
}
