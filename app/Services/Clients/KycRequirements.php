<?php

declare(strict_types=1);

namespace App\Services\Clients;

use Illuminate\Support\Facades\DB;

/**
 * KYC document requirements derived from the institution's configuration (tenant_kyc_requirements).
 * Document types are compared in a normalised form ("National ID" == "national_id" == "national-id").
 * validation_rules JSON is stored by the settings screen but has no defined semantics; it is not interpreted.
 */
final class KycRequirements
{
    public static function normalise(?string $type): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $type))), '_');
    }

    /** @return list<object{document_type:string,key:string,expiry_required:bool}> */
    public static function required(int $tenantId): array
    {
        return DB::table('tenant_kyc_requirements')->where('tenant_id', $tenantId)->where('is_required', 1)
            ->orderBy('document_type')->get(['document_type', 'expiry_required'])
            ->map(fn ($r) => (object) ['document_type' => (string) $r->document_type,
                'key' => self::normalise($r->document_type), 'expiry_required' => (bool) $r->expiry_required])
            ->values()->all();
    }

    /** Every configured document type (required or optional), for document entry forms. */
    public static function configuredTypes(int $tenantId): array
    {
        return DB::table('tenant_kyc_requirements')->where('tenant_id', $tenantId)->orderBy('document_type')
            ->pluck('document_type')->map(fn ($t) => (string) $t)->all();
    }

    /**
     * Unmet requirements for approval. Each required type needs a verified, unexpired document of that type
     * (with an expiry date when expiry_required). With no configured requirement, one verified, unexpired
     * identity document of a default identity type is required (behaviour of the release).
     *
     * @return list<string> human-readable reasons; empty when satisfied
     */
    public static function unmet(int $tenantId, int $clientId): array
    {
        $documents = DB::table('client_documents')->where('tenant_id', $tenantId)->where('client_id', $clientId)
            ->where('status', 'verified')->whereNotNull('verified_by')->whereNotNull('verified_at')
            ->get(['document_type', 'expires_at']);
        $valid = static function (object $doc, bool $expiryRequired): bool {
            if ($expiryRequired && $doc->expires_at === null) return false;
            return $doc->expires_at === null || (string) $doc->expires_at >= today()->toDateString();
        };
        $required = self::required($tenantId);
        if ($required === []) {
            $identity = array_map([self::class, 'normalise'], (array) config('kyc.default_identity_types', []));
            foreach ($documents as $doc) {
                if (in_array(self::normalise($doc->document_type), $identity, true) && $valid($doc, false)) return [];
            }
            return ['At least one verified, unexpired identity document is required for KYC approval.'];
        }
        $missing = [];
        foreach ($required as $req) {
            $ok = false;
            foreach ($documents as $doc) {
                if (self::normalise($doc->document_type) === $req->key && $valid($doc, $req->expiry_required)) { $ok = true; break; }
            }
            if (!$ok) {
                $missing[] = "Required document \"{$req->document_type}\" must be verified and unexpired"
                    . ($req->expiry_required ? ' (with an expiry date).' : '.');
            }
        }
        return $missing;
    }
}
