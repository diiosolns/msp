<?php

declare(strict_types=1);

return [
    // Decision D-5: platform access management is governed by the platform.access.* codes of the platform roles
    // (PlatformPermissionResolver); the former owner_user_ids / owner_role_names keys were removed.
    'tenant_role_scope' => env('MF_ROLE_TENANT_SCOPE', 'institution'),
    'branch_role_scope' => env('MF_ROLE_BRANCH_SCOPE', 'branch'),
    'permission_guard' => env('MF_PERMISSION_GUARD', 'web'),
];
