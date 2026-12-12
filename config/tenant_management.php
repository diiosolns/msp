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
        // Phase 4 lending and KYC policy (defaults from config/loans.php and config/kyc.php).
        'loans.approval_levels' => ['label' => 'Loan approval levels (distinct approvers)', 'category' => 'lending', 'type' => 'integer', 'min' => 1, 'max' => 10, 'default' => null],
        'loans.require_appraisal' => ['label' => 'Require an appraisal before loan approval', 'category' => 'lending', 'type' => 'boolean', 'default' => null],
        'kyc.owner_override' => ['label' => 'Allow the institution owner to override KYC separation with a recorded reason', 'category' => 'kyc', 'type' => 'boolean', 'default' => null],
        'kyc.legacy_verified_eligible' => ['label' => 'Treat legacy "verified" KYC (before V1 workflow) as approved for credit', 'category' => 'kyc', 'type' => 'boolean', 'default' => null],
        // Phase 8 scheduled tasks (D-28/D-35): opt-in per institution, run as a named staff member with that member's
        // permissions and branches (0 = none; the tasks are then skipped and the reason recorded).
        'scheduler.run_as_user_id' => ['label' => 'Scheduled tasks run as staff member (user id, 0 = none)', 'category' => 'scheduler', 'type' => 'integer', 'min' => 0, 'max' => 2147483647, 'default' => 0],
        'scheduler.loans_overdue' => ['label' => 'Daily: refresh days past due and delinquency status', 'category' => 'scheduler', 'type' => 'boolean', 'default' => false],
        'scheduler.loan_penalties' => ['label' => 'Daily: assess late-payment penalties under the product rule', 'category' => 'scheduler', 'type' => 'boolean', 'default' => false],
        'scheduler.savings_accrual' => ['label' => 'Daily: accrue savings interest through yesterday', 'category' => 'scheduler', 'type' => 'boolean', 'default' => false],
    ],
];
