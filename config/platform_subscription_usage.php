<?php

return [
    // These are explicit schema mappings, not assumed universal table names.
    // Set table => null when a resource is unavailable. The UI then shows N/A.
    'resources' => [
        'branches' => ['table' => 'branch_offices', 'tenant_column' => 'tenant_id', 'distinct_column' => 'id', 'active_column' => null, 'active_values' => []],
        'users' => ['table' => 'tenant_users', 'tenant_column' => 'tenant_id', 'distinct_column' => 'user_id', 'active_column' => 'status', 'active_values' => ['active']],
        'clients' => ['table' => 'client_profiles', 'tenant_column' => 'tenant_id', 'distinct_column' => 'id', 'active_column' => null, 'active_values' => []],
    ],
];
