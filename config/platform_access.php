<?php

declare(strict_types=1);

return [
    // Fail closed until a platform owner is explicitly configured or given the
    // specified Spatie platform role. IDs are a bootstrap mechanism only.
    'owner_user_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('MF_PLATFORM_OWNER_USER_IDS', ''))))),
    'owner_role_names' => ['Platform Owner', 'Platform Super Administrator'],
    'tenant_role_scope' => env('MF_ROLE_TENANT_SCOPE', 'institution'),
    'branch_role_scope' => env('MF_ROLE_BRANCH_SCOPE', 'branch'),
    'permission_guard' => env('MF_PERMISSION_GUARD', 'web'),
];
