<?php
return [
    // Map these codes to your actual sys_permissions and role grants.
    'permissions' => [
        'profile' => ['view' => 'tenant.profile.view', 'manage' => 'tenant.profile.manage'],
        'settings' => ['view' => 'tenant.settings.view', 'manage' => 'tenant.settings.manage'],
        'integrations' => ['view' => 'tenant.integrations.view', 'manage' => 'tenant.integrations.manage'],
        'sequences' => ['view' => 'tenant.sequences.view', 'manage' => 'tenant.sequences.manage'],
        'kyc' => ['view' => 'tenant.kyc.view', 'manage' => 'tenant.kyc.manage'],
        'subscription' => ['view' => 'tenant.subscription.view', 'manage' => 'tenant.subscription.manage'],
    ],
    // Deliberately allowlisted; secrets belong in encrypted_credentials, never settings JSON.
    'settings' => [
        'notifications.enabled' => ['label' => 'Enable customer notifications', 'category' => 'notifications', 'type' => 'boolean', 'default' => true],
        'notifications.sender_name' => ['label' => 'Notification sender name', 'category' => 'notifications', 'type' => 'text', 'default' => ''],
        'kyc.reminder_days' => ['label' => 'KYC expiry reminder (days)', 'category' => 'kyc', 'type' => 'integer', 'default' => 30],
        'operations.receipt_footer' => ['label' => 'Receipt footer text', 'category' => 'operations', 'type' => 'text', 'default' => ''],
    ],
];
