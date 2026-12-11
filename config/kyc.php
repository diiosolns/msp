<?php

// Installation defaults for client KYC; institutions override through Settings (tenant_settings).
return [
    // Institution owner may decide a KYC they registered, submitted or that is assigned to someone else,
    // with a recorded reason of at least 10 characters. Other staff never may.
    'owner_override' => (bool) env('MF_KYC_OWNER_OVERRIDE', true),
    // Legacy records with kyc_status "verified" (written before the V1 workflow, kyc_version 0) are kept as-is.
    // false: they are NOT treated as approved for credit until reviewed under the V1 workflow (decision D-13).
    'legacy_verified_eligible' => (bool) env('MF_KYC_LEGACY_VERIFIED_ELIGIBLE', false),
    // Used only when an institution has configured no required document types.
    'default_identity_types' => ['national_id', 'nida', 'passport', 'driving_license', 'driving_licence', 'voter_id', 'business_registration'],
];
