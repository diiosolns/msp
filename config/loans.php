<?php

// Installation defaults. Each institution may override these through Settings (tenant_settings),
// read by App\Support\TenantPolicy. See docs/V1_CLIENTS_KYC_LENDING.md.
return [
    // Number of distinct approvers required before an application is finally approved (1-10).
    'approval_levels' => (int) env('MF_LOAN_APPROVAL_LEVELS', 1),
    // An appraisal must exist before an application can be approved.
    'require_appraisal' => (bool) env('MF_LOAN_REQUIRE_APPRAISAL', true),
];
