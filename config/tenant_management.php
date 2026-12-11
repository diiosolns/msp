<?php
return [
    // Map these codes to your actual sys_permissions and role grants.
    // Catalogue codes (config/microfinance_access.php). 'manage' kept as the update code for older callers.
    'permissions' => [
        'profile' => ['view' => 'tenant.settings.view', 'create' => 'tenant.settings.update', 'update' => 'tenant.settings.update'],
        'settings' => ['view' => 'tenant.settings.view', 'create' => 'tenant.settings.update', 'update' => 'tenant.settings.update'],
        'integrations' => ['view' => 'tenant.integrations.view', 'create' => 'tenant.integrations.create', 'update' => 'tenant.integrations.update'],
        'sequences' => ['view' => 'tenant.number_sequences.view', 'create' => 'tenant.number_sequences.create', 'update' => 'tenant.number_sequences.update'],
        'kyc' => ['view' => 'tenant.kyc_requirements.view', 'create' => 'tenant.kyc_requirements.create', 'update' => 'tenant.kyc_requirements.update'],
        // Subscription changes are a platform action: tenants may only view.
        'subscription' => ['view' => 'tenant.subscription.view'],
    ],
    // Deliberately allowlisted; secrets belong in encrypted_credentials, never settings JSON.
    'settings' => [
        'notifications.enabled' => ['label' => 'Enable customer notifications', 'category' => 'notifications', 'type' => 'boolean', 'default' => true],
        'notifications.sender_name' => ['label' => 'Notification sender name', 'category' => 'notifications', 'type' => 'text', 'default' => ''],
        'kyc.reminder_days' => ['label' => 'KYC expiry reminder (days)', 'category' => 'kyc', 'type' => 'integer', 'default' => 30],
        'operations.receipt_footer' => ['label' => 'Receipt footer text', 'category' => 'operations', 'type' => 'text', 'default' => ''],
    ],
];
