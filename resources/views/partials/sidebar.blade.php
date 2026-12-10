{{-- Complete Tabler v1.6.0 sidebar: all navigation definitions live in this Blade file. --}}
@php
    $viewer = auth()->user();
    $platformMode = (bool) ($platformLayout ?? request()->routeIs('platform.*'));
    $isPlatformAdmin = $viewer && (bool) ($viewer->is_platform_admin ?? false);

    // Platform navigation is shown only for platform administrators.
    // Route middleware/policies MUST enforce authorization independently.
    $mode = $platformMode && $isPlatformAdmin ? 'platform' : 'tenant';
    // Platform and tenant navigation: edit items directly in this Blade view.
    $sidebarMenus = [
        'platform' => [
            ['section' => 'Overview', 'items' => [
                ['title' => 'Platform Dashboard', 'icon' => 'dashboard', 'route' => 'platform.dashboard'],
                ['title' => 'Institution Management', 'icon' => 'building', 'items' => [
                    ['title' => 'All Institutions', 'route' => 'platform.tenants.index'],
                    ['title' => 'Register Institution', 'route' => 'platform.tenants.create'],
                    ['title' => 'Tenant Domains', 'route' => 'platform.domains.index'],
                    ['title' => 'Institution Onboarding', 'route' => 'platform.onboarding.index'],
                    ['title' => 'Institution Status', 'route' => 'platform.tenants.status'],
                ]],
                ['title' => 'Platform Users', 'icon' => 'users', 'route' => 'platform.users.index'],
                ['title' => 'Access & Roles', 'icon' => 'shield', 'route' => 'platform.access.index'],
            ]],
            ['section' => 'SaaS & Billing', 'items' => [
                ['title' => 'Plans & Pricing', 'icon' => 'layers', 'items' => [
                    ['title' => 'Subscription Plans', 'route' => 'platform.plans.index'],
                    ['title' => 'Create Plan', 'route' => 'platform.plans.create'],
                    ['title' => 'Feature Entitlements', 'route' => 'platform.features.index'],
                ]],
                ['title' => 'Subscriptions', 'icon' => 'repeat', 'items' => [
                    ['title' => 'All Subscriptions', 'route' => 'platform.subscriptions.index'],
                    ['title' => 'New Subscription', 'route' => 'platform.subscriptions.create'],
                    ['title' => 'Renewals & Expiry', 'route' => 'platform.subscriptions.expiring'],
                    ['title' => 'Subscription Usage', 'route' => 'platform.usage.index'],
                ]],
                ['title' => 'Billing & Collections', 'icon' => 'receipt', 'items' => [
                    ['title' => 'Invoices', 'route' => 'platform.invoices.index'],
                    ['title' => 'Subscription Payments', 'route' => 'platform.payments.index'],
                    ['title' => 'Billing Analytics', 'route' => 'platform.billing.index'],
                    ['title' => 'Overdue Invoices', 'route' => 'platform.invoices.overdue'],
                ]],
            ]],
            ['section' => 'Monitoring & Governance', 'items' => [
                ['title' => 'System Monitoring', 'icon' => 'activity', 'items' => [
                    ['title' => 'System Health', 'route' => 'platform.monitoring.health'],
                    ['title' => 'Background Jobs', 'route' => 'platform.monitoring.jobs'],
                    ['title' => 'Failed Jobs', 'route' => 'platform.monitoring.failed-jobs'],
                    ['title' => 'Integrations', 'route' => 'platform.monitoring.integrations'],
                ]],
                ['title' => 'Audit & Security', 'icon' => 'shield', 'items' => [
                    ['title' => 'Activity Logs', 'route' => 'platform.audit.index'],
                    ['title' => 'Security Events', 'route' => 'platform.security.index'],
                    ['title' => 'API Clients', 'route' => 'platform.api-clients.index'],
                    ['title' => 'Webhooks', 'route' => 'platform.webhooks.index'],
                ]],
                ['title' => 'Platform Reports', 'icon' => 'chart', 'route' => 'platform.reports.index'],
                ['title' => 'Platform Settings', 'icon' => 'settings', 'items' => [
                    ['title' => 'General Settings', 'route' => 'platform.settings'],
                    ['title' => 'Currencies', 'route' => 'platform.currencies.index'],
                    ['title' => 'Countries', 'route' => 'platform.countries.index'],
                    ['title' => 'Feature Flags', 'route' => 'platform.feature-flags.index'],
                ]],
            ]],
        ],
        'tenant' => [
            ['section' => 'Overview', 'items' => [
                ['title' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'tenant.dashboard'],
                ['title' => 'Branch Overview', 'icon' => 'building', 'route' => 'branches.index'],
                ['title' => 'Tasks & Approvals', 'icon' => 'check', 'route' => 'approvals.index'],
            ]],
            ['section' => 'Customer Management', 'items' => [
                ['title' => 'Clients & KYC', 'icon' => 'users', 'items' => [
                    ['title' => 'All Clients', 'route' => 'clients.index'],
                    ['title' => 'Register Client', 'route' => 'clients.create'],
                    ['title' => 'Client Groups', 'route' => 'clients.groups.index'],
                    ['title' => 'KYC Reviews', 'route' => 'clients.kyc.index'],
                    ['title' => 'Client Documents', 'route' => 'clients.documents.index'],
                    ['title' => 'Guarantors', 'route' => 'clients.guarantors.index'],
                    ['title' => 'Collateral Register', 'route' => 'clients.collaterals.index'],
                ]],
            ]],
            ['section' => 'Lending Operations', 'items' => [
                ['title' => 'Loan Products', 'icon' => 'layers', 'route' => 'loans.products.index'],
                ['title' => 'Loan Applications', 'icon' => 'file', 'items' => [
                    ['title' => 'All Applications', 'route' => 'loans.applications.index'],
                    ['title' => 'New Application', 'route' => 'loans.applications.create'],
                    ['title' => 'Loan Appraisals', 'route' => 'loans.appraisals.index'],
                    ['title' => 'Pending Approvals', 'route' => 'loans.approvals.index'],
                ]],
                ['title' => 'Loan Accounts', 'icon' => 'wallet', 'items' => [
                    ['title' => 'Loan Portfolio', 'route' => 'loans.accounts.index'],
                    ['title' => 'Disbursements', 'route' => 'loans.disbursements.index'],
                    ['title' => 'Repayment Schedules', 'route' => 'loans.schedules.index'],
                    ['title' => 'Rescheduling', 'route' => 'loans.reschedules.index'],
                ]],
                ['title' => 'Repayments', 'icon' => 'receipt', 'items' => [
                    ['title' => 'Repayment Register', 'route' => 'loans.repayments.index'],
                    ['title' => 'Record Repayment', 'route' => 'loans.repayments.create'],
                    ['title' => 'Repayment Allocation', 'route' => 'loans.allocations.index'],
                ]],
                ['title' => 'Collections & Recovery', 'icon' => 'alert', 'items' => [
                    ['title' => 'Overdue Loans', 'route' => 'loans.overdue.index'],
                    ['title' => 'Collection Cases', 'route' => 'loans.collections.index'],
                    ['title' => 'Penalties', 'route' => 'loans.penalties.index'],
                    ['title' => 'Write-offs', 'route' => 'loans.write-offs.index'],
                    ['title' => 'Recoveries', 'route' => 'loans.recoveries.index'],
                ]],
            ]],
            ['section' => 'Savings & Payments', 'items' => [
                ['title' => 'Savings Products', 'icon' => 'layers', 'route' => 'savings.products.index'],
                ['title' => 'Savings Accounts', 'icon' => 'wallet', 'route' => 'savings.accounts.index'],
                ['title' => 'Savings Transactions', 'icon' => 'arrows', 'route' => 'savings.transactions.index'],
                ['title' => 'Savings Management', 'icon' => 'building', 'items' => [
                    ['title' => 'Interest Accruals', 'route' => 'savings.interest.index'],
                    ['title' => 'Account Holds', 'route' => 'savings.holds.index'],
                ]],
                ['title' => 'Payments', 'icon' => 'credit', 'items' => [
                    ['title' => 'Payment Transactions', 'route' => 'payments.index'],
                    ['title' => 'Payment Methods', 'route' => 'payments.methods.index'],
                    ['title' => 'Refunds', 'route' => 'payments.refunds.index'],
                    ['title' => 'Payment Reconciliation', 'route' => 'payments.reconciliations.index'],
                    ['title' => 'Webhook Events', 'route' => 'payments.webhooks.index'],
                ]],
            ]],
            ['section' => 'Finance & Accounting', 'items' => [
                ['title' => 'General Ledger', 'icon' => 'book', 'items' => [
                    ['title' => 'Chart of Accounts', 'route' => 'accounting.chart-of-accounts.index'],
                    ['title' => 'Journal Entries', 'route' => 'accounting.journals.index'],
                    ['title' => 'Account Balances', 'route' => 'accounting.balances.index'],
                    ['title' => 'GL Mappings', 'route' => 'accounting.mappings.index'],
                    ['title' => 'Fiscal Periods', 'route' => 'accounting.periods.index'],
                ]],
                ['title' => 'Expenses & Vendors', 'icon' => 'receipt', 'items' => [
                    ['title' => 'Expenses', 'route' => 'accounting.expenses.index'],
                    ['title' => 'Expense Categories', 'route' => 'accounting.expense-categories.index'],
                    ['title' => 'Vendors', 'route' => 'accounting.vendors.index'],
                ]],
                ['title' => 'Cash & Banking', 'icon' => 'building', 'items' => [
                    ['title' => 'Bank Accounts', 'route' => 'accounting.bank-accounts.index'],
                    ['title' => 'Cashboxes', 'route' => 'accounting.cashboxes.index'],
                    ['title' => 'Cash Movements', 'route' => 'accounting.cash-movements.index'],
                    ['title' => 'Bank Reconciliation', 'route' => 'accounting.bank-reconciliations.index'],
                ]],
            ]],
            ['section' => 'Reporting & Administration', 'items' => [
                ['title' => 'Reports & Analytics', 'icon' => 'chart', 'items' => [
                    ['title' => 'Reports Dashboard', 'route' => 'reports.index'],
                    ['title' => 'Portfolio Reports', 'route' => 'reports.portfolio.index'],
                    ['title' => 'PAR & Arrears', 'route' => 'reports.arrears.index'],
                    ['title' => 'Savings Reports', 'route' => 'reports.savings.index'],
                    ['title' => 'Accounting Reports', 'route' => 'reports.accounting.index'],
                    ['title' => 'Regulatory Reports', 'route' => 'reports.regulatory.index'],
                    ['title' => 'Export History', 'route' => 'reports.exports.index'],
                ]],
                ['title' => 'Branch Administration', 'icon' => 'building', 'items' => [
                    ['title' => 'Branches', 'route' => 'branches.index'],
                    ['title' => 'Staff Assignments', 'route' => 'branches.assignments.index'],
                ]],
                ['title' => 'Users & Access', 'icon' => 'shield', 'items' => [
                    ['title' => 'Users', 'route' => 'users.index'],
                    ['title' => 'Approval Limits', 'route' => 'settings.approval-limits.index'],
                ]],
                ['title' => 'Communications', 'icon' => 'mail', 'items' => [
                    ['title' => 'Notifications', 'route' => 'notifications.index'],
                    ['title' => 'Templates', 'route' => 'notifications.templates.index'],
                    ['title' => 'Delivery Status', 'route' => 'notifications.delivery.index'],
                ]],
                ['title' => 'Audit & Compliance', 'icon' => 'activity', 'items' => [
                    ['title' => 'Activity Audit', 'route' => 'audit.index'],
                    ['title' => 'Security Events', 'route' => 'audit.security.index'],
                    ['title' => 'Compliance Review', 'route' => 'compliance.index'],
                ]],
                ['title' => 'Institution Settings', 'icon' => 'settings', 'items' => [
                    ['title' => 'Institution Profile', 'route' => 'tenant.settings.profile'],
                    ['title' => 'Business Settings', 'route' => 'tenant.settings.index'],
                    ['title' => 'Integrations', 'route' => 'tenant.integrations.index'],
                    ['title' => 'Number Sequences', 'route' => 'tenant.number-sequences.index'],
                    ['title' => 'KYC Requirements', 'route' => 'tenant.kyc-requirements.index'],
                    ['title' => 'My Subscription', 'route' => 'tenant.subscription.index'],
                ]],
            ]],
        ],
    ];
    // Permission checks and filtering occur below, after icon definitions.

    // Literal, allowlisted SVG paths; icons are self-contained (no icon library dependency).
    $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'building' => '<path d="M4 21V5a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v16M2 21h20M9 21v-4h6v4M8 7h.01M12 7h.01M16 7h.01M8 11h.01M12 11h.01M16 11h.01"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M16 4a4 4 0 0 1 0 8M19 21v-2a6 6 0 0 0 -3 -5.2"/>',
        'layers' => '<path d="M12 2 2 7l10 5 10-5-10-5ZM2 12l10 5 10-5M2 17l10 5 10-5"/>',
        'repeat' => '<path d="m17 2 4 4-4 4M3 11V9a3 3 0 0 1 3 -3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1 -3 3H3"/>',
        'receipt' => '<path d="M4 3v18l4-2 4 2 4-2 4 2V3l-4 2-4-2-4 2-4-2ZM8 10h8M8 14h5"/>',
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10ZM9 12l2 2 4-4"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20V8M2 20h22"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>',
        'check' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="m7 12 3 3 7-7"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0 -2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/>',
        'wallet' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 9h18M15 15h3"/>',
        'alert' => '<path d="M12 9v4m0 4h.01M10.3 3.9 2.3 18a2 2 0 0 0 1.7 3h16a2 2 0 0 0 1.7-3l-8-14.1a2 2 0 0 0-3.4 0"/>',
        'arrows' => '<path d="M4 7h16l-4-4m4 4-4 4M20 17H4l4-4m-4 4 4 4"/>',
        'credit' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h3"/>',
        'book' => '<path d="M12 7a4 4 0 0 0 -4-2H3v14h5a4 4 0 0 1 4 2V7Zm0 0a4 4 0 0 1 4-2h5v14h-5a4 4 0 0 0-4 2"/>',
        'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m3 6 9 7 9-7"/>',
    ];

    /*
     * Standalone permission-aware sidebar. All menu definitions, route mappings,
     * role inheritance, direct grants/denials and HTML live in THIS Blade file.
     * No sidebar_permissions.php or custom permission service required.
     *
     * This is navigation only. Controllers/policies MUST independently authorize
     * every action using the same tenant, branch and deny-wins rules.
     */
    $permissionMap = [

    'accounting.balances.index' => 'accounting.balances.view',
    'accounting.bank-accounts.index' => 'accounting.bank_accounts.view',
    'accounting.bank-reconciliations.index' => 'accounting.bank_reconciliations.view',
    'accounting.cash-movements.index' => 'accounting.cash_movements.view',
    'accounting.cashboxes.index' => 'accounting.cashboxes.view',
    'accounting.chart-of-accounts.index' => 'accounting.chart_of_accounts.view',
    'accounting.expense-categories.index' => 'accounting.expense_categories.view',
    'accounting.expenses.index' => 'accounting.expenses.view',
    'accounting.journals.index' => 'accounting.journals.view',
    'accounting.mappings.index' => 'accounting.mappings.view',
    'accounting.periods.index' => 'accounting.periods.view',
    'accounting.vendors.index' => 'accounting.vendors.view',
    'approvals.index' => 'approvals.view',
    'audit.index' => 'audit.view',
    'audit.security.index' => 'audit.security.view',
    'branches.assignments.index' => 'branches.assign_users',
    'branches.index' => 'branches.view',
    'clients.collaterals.index' => 'clients.collaterals.view',
    'clients.create' => 'clients.create',
    'clients.documents.index' => 'clients.documents.view',
    'clients.groups.index' => 'clients.groups.view',
    'clients.guarantors.index' => 'clients.guarantors.view',
    'clients.index' => 'clients.view',
    'clients.kyc.index' => 'clients.kyc.view',
    'compliance.index' => 'compliance.view',
    'loans.accounts.index' => 'loans.accounts.view',
    'loans.allocations.index' => 'loans.allocations.view',
    'loans.applications.create' => 'loans.applications.create',
    'loans.applications.index' => 'loans.applications.view',
    'loans.appraisals.index' => 'loans.appraisals.view',
    'loans.approvals.index' => 'loans.approvals.view',
    'loans.collections.index' => 'loans.collections.view',
    'loans.disbursements.index' => 'loans.disbursements.view',
    'loans.overdue.index' => 'loans.overdue.view',
    'loans.penalties.index' => 'loans.penalties.view',
    'loans.products.index' => 'loans.products.view',
    'loans.recoveries.index' => 'loans.recoveries.view',
    'loans.repayments.create' => 'loans.repayments.create',
    'loans.repayments.index' => 'loans.repayments.view',
    'loans.reschedules.index' => 'loans.reschedules.view',
    'loans.schedules.index' => 'loans.schedules.view',
    'loans.write-offs.index' => 'loans.write_offs.view',
    'notifications.delivery.index' => 'notifications.delivery.view',
    'notifications.index' => 'notifications.view',
    'notifications.templates.index' => 'notifications.templates.view',
    'payments.index' => 'payments.view',
    'payments.methods.index' => 'payments.methods.view',
    'payments.reconciliations.index' => 'payments.reconciliations.view',
    'payments.refunds.index' => 'payments.refunds.view',
    'payments.webhooks.index' => 'payments.webhooks.view',
    'platform.access.index' => '@platform-owner',
    'platform.api-clients.index' => 'platform.api_clients.view',
    'platform.audit.index' => 'platform.audit.view',
    'platform.billing.index' => 'platform.billing.view',
    'platform.countries.index' => 'platform.countries.view',
    'platform.currencies.index' => 'platform.currencies.view',
    'platform.dashboard' => 'platform.dashboard.view',
    'platform.domains.index' => 'platform.tenants.manage_domains',
    'platform.feature-flags.index' => 'platform.feature_flags.view',
    'platform.features.index' => 'platform.features.manage',
    'platform.invoices.index' => 'platform.billing.view',
    'platform.invoices.overdue' => 'platform.billing.view',
    'platform.monitoring.failed-jobs' => 'platform.monitoring.view',
    'platform.monitoring.health' => 'platform.monitoring.view',
    'platform.monitoring.integrations' => 'platform.monitoring.view',
    'platform.monitoring.jobs' => 'platform.monitoring.view',
    'platform.onboarding.index' => 'platform.tenants.onboard',
    'platform.payments.index' => 'platform.billing.view',
    'platform.plans.create' => 'platform.plans.create',
    'platform.plans.index' => 'platform.plans.view',
    'platform.reports.index' => 'platform.reports.view',
    'platform.security.index' => 'platform.security.view',
    'platform.settings' => 'platform.settings.view',
    'platform.subscriptions.create' => 'platform.subscriptions.manage',
    'platform.subscriptions.expiring' => 'platform.subscriptions.view',
    'platform.subscriptions.index' => 'platform.subscriptions.view',
    'platform.tenants.create' => 'platform.tenants.create',
    'platform.tenants.index' => 'platform.tenants.view',
    'platform.tenants.status' => 'platform.tenants.view',
    'platform.usage.index' => 'platform.usage.view',
    'platform.users.index' => 'platform.users.view',
    'platform.webhooks.index' => 'platform.webhooks.view',
    'reports.accounting.index' => 'reports.accounting',
    'reports.arrears.index' => 'reports.arrears',
    'reports.exports.index' => 'reports.export',
    'reports.index' => 'reports.view',
    'reports.portfolio.index' => 'reports.portfolio',
    'reports.regulatory.index' => 'reports.regulatory',
    'reports.savings.index' => 'reports.savings',
    'savings.accounts.index' => 'savings.accounts.view',
    'savings.holds.index' => 'savings.holds.view',
    'savings.interest.index' => 'savings.interest.view',
    'savings.products.index' => 'savings.products.view',
    'savings.transactions.index' => 'savings.transactions.view',
    'settings.approval-limits.index' => 'approvals.manage_limits',
    'tenant.dashboard' => 'tenant.dashboard.view',
    'tenant.integrations.index' => 'tenant.integrations.view',
    'tenant.kyc-requirements.index' => 'tenant.kyc_requirements.view',
    'tenant.number-sequences.index' => 'tenant.number_sequences.view',
    'tenant.settings.index' => 'tenant.settings.view',
    'tenant.settings.profile' => 'tenant.settings.view',
    'tenant.subscription.index' => 'tenant.subscription.view',
    'users.index' => 'users.view',
    ];

    $db = \Illuminate\Support\Facades\DB::class;
    $router = \Illuminate\Support\Facades\Route::class;
    $routeReady = static fn (array $item): bool =>
        !empty($item['route']) && $router::has($item['route']);

    // Platform owners: do not treat every platform admin as an owner.
    $platformOwnerIds = array_map('intval', (array) config('platform_access.owner_user_ids', []));
    $ownerRoleNames = (array) config('platform_access.owner_role_names', ['Platform Owner', 'Platform Super Administrator']);
    $isPlatformOwner = $isPlatformAdmin && $viewer && (
        in_array((int) $viewer->getAuthIdentifier(), $platformOwnerIds, true)
        || (method_exists($viewer, 'hasRole') && collect($ownerRoleNames)->contains(
            static fn ($role): bool => $viewer->hasRole($role)
        ))
    );

    // Resolve institution only from middleware-provided, verified context.
    // Never infer it from the first tenant membership or a query string.
    $resolvedTenant = $currentTenant ?? request()->attributes->get('tenant');
    $sidebarTenantId = data_get($resolvedTenant, 'id');
    if ((!is_numeric($sidebarTenantId) || (int) $sidebarTenantId < 1)
        && class_exists(\App\Support\TenantContext::class)) {
        $sidebarTenantId = app(\App\Support\TenantContext::class)->id();
    }
    $sidebarTenantId = is_numeric($sidebarTenantId) && (int) $sidebarTenantId > 0
        ? (int) $sidebarTenantId : null;

    // Branch must also come from trusted middleware/context, not request input.
    $resolvedBranch = $currentBranch ?? request()->attributes->get('branch');
    $sidebarBranchId = data_get($resolvedBranch, 'id');
    $sidebarBranchId = is_numeric($sidebarBranchId) && (int) $sidebarBranchId > 0
        ? (int) $sidebarBranchId : null;

    $effectiveAbilities = [];
    $sidebarMembership = null;
    $sidebarRoleCount = 0;
    $sidebarStatus = 'not-resolved';

    if ($mode === 'tenant' && $viewer && $sidebarTenantId !== null) {
        $uid = (int) $viewer->getAuthIdentifier();
        $sidebarMembership = $db::table('tenant_users')
            ->where('tenant_id', $sidebarTenantId)
            ->where('user_id', $uid)->first();
        $active = $sidebarMembership !== null
            && strtolower((string) ($sidebarMembership->status ?? 'active')) === 'active';
        $isTenantOwner = $active && (bool) ($sidebarMembership->is_owner ?? false);
        $sidebarStatus = !$sidebarMembership ? 'missing-membership'
            : (!$active ? 'inactive-membership' : 'active');

        if ($active) {
            // Validate selected branch belongs to the resolved institution.
            if ($sidebarBranchId !== null && !$db::table('branch_offices')
                ->where('tenant_id', $sidebarTenantId)->where('id', $sidebarBranchId)->exists()) {
                $sidebarBranchId = null;
            }

            // Branch assignments are relevant only for branch-scoped roles.
            $assignedBranches = $db::table('branch_user_assignments')
                ->where('tenant_id', $sidebarTenantId)->where('user_id', $uid)
                ->whereNull('ended_at')->pluck('branch_id')
                ->filter(static fn ($id): bool => is_numeric($id) && (int) $id > 0)
                ->map(static fn ($id): int => (int) $id)->unique()->values()->all();

            // One joined query for inherited permissions, without copying grants
            // into sys_user_permissions. Role tenant IDs must match throughout.
            $inherited = $db::table('sys_user_roles as ur')
                ->join('sys_roles as r', function ($join): void {
                    $join->on('r.id', '=', 'ur.role_id')
                        ->on('r.tenant_id', '=', 'ur.tenant_id');
                })
                ->join('sys_role_permissions as rp', function ($join): void {
                    $join->on('rp.role_id', '=', 'r.id')
                        ->on('rp.tenant_id', '=', 'r.tenant_id');
                })
                ->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('ur.tenant_id', $sidebarTenantId)->where('ur.user_id', $uid)
                ->where('p.code', 'not like', 'platform.%')
                ->get(['p.code', 'r.scope', 'ur.branch_id']);
            $sidebarRoleCount = $db::table('sys_user_roles')
                ->where('tenant_id', $sidebarTenantId)->where('user_id', $uid)->count();

            // Overrides: direct deny always beats direct allow and inherited role.
            $overrides = $db::table('sys_user_permissions as up')
                ->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
                ->where('up.tenant_id', $sidebarTenantId)->where('up.user_id', $uid)
                ->where('p.code', 'not like', 'platform.%')
                ->get(['p.code', 'up.effect', 'up.branch_id']);

            // If no branch selected, show abilities available in at least one
            // authorized branch. Do not confuse this with access to every branch.
            $contexts = $sidebarBranchId !== null
                ? [$sidebarBranchId]
                : array_merge([null], $assignedBranches);
            $contexts = array_values(array_unique($contexts, SORT_REGULAR));

            // Owners inherit the tenant catalogue; direct denies still apply.
            $ownerCodes = $isTenantOwner
                ? $db::table('sys_permissions')->where('code', 'not like', 'platform.%')
                    ->pluck('code')->all()
                : [];

            $institutionScope = (string) config('microfinance_access.tenant_scope_value', 'institution');
            $branchScope = (string) config('microfinance_access.branch_scope_value', 'branch');
            $institutionScopes = array_unique(['institution', 'tenant', $institutionScope]);
            $branchScopes = array_unique(['branch', $branchScope]);

            foreach ($contexts as $contextBranchId) {
                $contextAllowed = array_fill_keys($ownerCodes, true);
                foreach ($inherited as $grant) {
                    $scope = (string) $grant->scope;
                    if (in_array($scope, $institutionScopes, true) && $grant->branch_id === null) {
                        $contextAllowed[$grant->code] = true;
                    } elseif (in_array($scope, $branchScopes, true)
                        && $contextBranchId !== null
                        && (int) $grant->branch_id === (int) $contextBranchId
                        && in_array((int) $contextBranchId, $assignedBranches, true)) {
                        $contextAllowed[$grant->code] = true;
                    }
                }

                // Global overrides apply everywhere. Branch overrides apply only
                // to their own branch; branch-specific grants require assignment,
                // except for institution owners.
                $denied = [];
                foreach ($overrides as $override) {
                    $branch = $override->branch_id;
                    $applicable = $branch === null
                        || ($contextBranchId !== null && (int) $branch === (int) $contextBranchId
                            && ($isTenantOwner || in_array((int) $contextBranchId, $assignedBranches, true)));
                    if (!$applicable) {
                        continue;
                    }
                    if (strtolower((string) $override->effect) === 'deny') {
                        $denied[$override->code] = true;
                    } elseif (strtolower((string) $override->effect) === 'allow') {
                        $contextAllowed[$override->code] = true;
                    }
                }
                foreach ($denied as $code => $_) {
                    unset($contextAllowed[$code]);
                }
                foreach ($contextAllowed as $code => $_) {
                    $effectiveAbilities[$code] = true;
                }
            }
        }
    }

    $allowed = static function (array $item) use (
        $permissionMap, $routeReady, $mode, $viewer, $isPlatformAdmin,
        $isPlatformOwner, $effectiveAbilities
    ): bool {
        if (!$routeReady($item)) {
            return false;
        }
        $ability = $permissionMap[$item['route']] ?? null;
        if ($ability === '@platform-owner') {
            return (bool) $isPlatformOwner;
        }
        if (!is_string($ability) || $ability === '') {
            return false; // Unknown route/permission: do not reveal it.
        }
        if ($mode === 'platform') {
            return (bool) ($isPlatformAdmin && (
                $isPlatformOwner || ($viewer && $viewer->can($ability))
            ));
        }
        return isset($effectiveAbilities[$ability]);
    };

    // Hide inaccessible leaves, empty dropdowns and empty section headers.
    $menuSections = collect($sidebarMenus[$mode] ?? [])
        ->map(static function (array $section) use ($allowed): array {
            $section['items'] = collect($section['items'] ?? [])
                ->map(static function (array $item) use ($allowed): ?array {
                    if (isset($item['items'])) {
                        $item['items'] = array_values(array_filter($item['items'], $allowed));
                        return $item['items'] === [] ? null : $item;
                    }
                    return $allowed($item) ? $item : null;
                })
                ->filter()->values()->all();
            return $section;
        })
        ->filter(static fn (array $section): bool => !empty($section['items']))
        ->values()->all();

    $active = static fn (array $item): bool =>
        !empty($item['route']) && request()->routeIs($item['route'], $item['route'] . '.*');
    $enabledChild = static fn (array $item): bool => $allowed($item);

    $homeRoute = $mode === 'platform' ? 'platform.dashboard' : 'tenant.dashboard';
    $homeUrl = $allowed(['route' => $homeRoute])
        ? route($homeRoute)
        : ($router::has('profile.show') ? route('profile.show') : url('/'));
    $displayName = $viewer?->name ?? 'System User';
    $initials = collect(preg_split('/\s+/u', trim($displayName)))
        ->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
@endphp

@php
    $userRole = 'No Role Assigned';

    if ($viewer) {
        if ($mode === 'platform') {
            $userRole = method_exists($viewer, 'getRoleNames') ? $viewer->getRoleNames()->implode(', ') : '';
            $userRole = $userRole ?: 'Platform Administrator';
        } else {
            $tenantId = data_get($resolvedTenant, 'id');

            if ($tenantId) {
                $roles = \Illuminate\Support\Facades\DB::table('sys_user_roles as ur')
                    ->join('sys_roles as r', function ($join) {
                        $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
                    })
                    ->where('ur.user_id', $viewer->id)
                    ->where('ur.tenant_id', $tenantId)
                    ->distinct()
                    ->pluck('r.name');

                $userRole = $roles->isNotEmpty() ? $roles->implode(', ') : 'No Role Assigned';
            }
        }
    }
@endphp



<aside class="navbar navbar-vertical navbar-expand-lg" data-bs-theme="dark">
    <div class="container-fluid">
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                data-bs-target="#sidebar-menu" aria-controls="sidebar-menu"
                aria-expanded="false" aria-label="Toggle sidebar navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="navbar-brand navbar-brand-autodark">
            <a href="{{ $homeUrl }}" class="text-decoration-none text-reset" aria-label="System home">
                <span class="avatar avatar-sm bg-primary-lt me-2">MF</span>
                <span class="fw-bold">{{ config('app.name', 'Microfinance System') }}</span>
            </a>
            <button type="button" class="btn btn-action btn-sm d-none d-lg-inline-flex"
                    data-bs-toggle="sidebar-folded" aria-pressed="false" aria-label="Fold sidebar">
                <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20"
                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M15 4.5l-4 4-4 1.5-1.5 1.5 7 7 1.5-1.5 1.5-4 4-4M9 15l-4.5 4.5"/>
                </svg>
            </button>
        </div>

        <div class="navbar-footer">
            <ul class="navbar-nav">
                <li class="nav-item dropup">
                    <a class="nav-link" href="#" data-bs-toggle="dropdown" aria-label="User account menu">
                        <span style="background-image: url({{ asset('assets/avatars/0001.jpg') }})" class="avatar avatar-sm"></span>
                        <div class="nav-link-title text-truncate">
                            {{ $displayName }}
                            <div class="small text-secondary">
                                {{ $mode === 'platform' ? 'Platform Administration' : (data_get($resolvedTenant, 'legal_name') ?? 'Institution Workspace') }}
                            </div>
                            <div class="small text-info">
                                <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-sm me-1" width="16" height="16"
                                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                    <path d="m9 12 2 2 4-4"/>
                                </svg>
                                {{ $userRole }}
                            </div>
                        </div>
                    </a>
                    <div class="dropdown-menu">
                        @if(\Illuminate\Support\Facades\Route::has('profile.edit'))
                            <a class="dropdown-item" href="{{ route('profile.edit') }}">My Profile</a>
                        @endif
                        @if($isPlatformAdmin && $mode === 'tenant' && ($isPlatformOwner || $viewer->can('platform.dashboard.view')) && \Illuminate\Support\Facades\Route::has('platform.dashboard'))
                            <a class="dropdown-item" href="{{ route('platform.dashboard') }}">Platform Console</a>
                        @endif
                        <div class="dropdown-divider"></div>
                        @if(\Illuminate\Support\Facades\Route::has('logout'))
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item">Sign out</button>
                            </form>
                        @endif
                    </div>
                </li>
            </ul>
        </div>

        <nav class="collapse navbar-collapse" id="sidebar-menu" aria-label="Main navigation">
            <ul class="navbar-nav pt-lg-3">
                @if($mode === 'tenant' && empty($menuSections))
                    <li class="nav-item px-3 py-3 text-secondary small">
                        No modules are available for your current institution or branch.
                        Contact your institution administrator to review your role assignments.
                        @if(app()->environment('local') && config('app.debug'))
                            <div class="mt-2 small">
                                Debug: tenant={{ $sidebarTenantId ?? 'missing' }},
                                membership={{ $sidebarStatus }},
                                roles={{ $sidebarRoleCount }},
                                abilities={{ count($effectiveAbilities) }}.
                            </div>
                        @endif
                    </li>
                @endif
                @foreach($menuSections as $section)
                    <li class="nav-section-title">{{ $section['section'] }}</li>
                    @foreach($section['items'] as $item)
                        @php
                            $children = collect($item['items'] ?? [])->values();
                            $hasChildren = $children->isNotEmpty();
                            $selected = $hasChildren
                                ? $children->contains(fn ($child) => $active($child))
                                : $active($item);
                            $linkExists = $routeReady($item);
                            $iconPath = $icons[$item['icon'] ?? 'dashboard'] ?? $icons['dashboard'];
                        @endphp
                        @if($hasChildren)
                            <li class="nav-item dropdown {{ $selected ? 'active' : '' }}">
                                <a class="nav-link dropdown-toggle {{ $selected ? 'active' : '' }}"
                                   href="#" data-bs-toggle="dropdown" data-bs-auto-close="false"
                                   role="button" aria-haspopup="true"
                                   aria-expanded="{{ $selected ? 'true' : 'false' }}">
                                    <span class="nav-link-icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24"
                                             viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            {!! $iconPath !!}
                                        </svg>
                                    </span>
                                    <span class="nav-link-title">{{ $item['title'] }}</span>
                                </a>
                                <div class="dropdown-menu {{ $selected ? 'show' : '' }}">
                                    @foreach($children as $child)
                                        @php
                                            $childReady = $enabledChild($child);
                                            $childActive = $active($child);
                                        @endphp
                                        @if($childReady)
                                            <a class="dropdown-item {{ $childActive ? 'active' : '' }}"
                                               href="{{ route($child['route']) }}"
                                               @if($childActive) aria-current="page" @endif>
                                                {{ $child['title'] }}
                                            </a>
                                        @else
                                            <span class="dropdown-item text-secondary opacity-50"
                                                  aria-disabled="true" title="Route not yet registered">
                                                {{ $child['title'] }}
                                                <span class="ms-auto small">Soon</span>
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                            </li>
                        @else
                            <li class="nav-item {{ $selected ? 'active' : '' }}">
                                @if($linkExists)
                                    <a class="nav-link {{ $selected ? 'active' : '' }}" href="{{ route($item['route']) }}"
                                       @if($selected) aria-current="page" @endif>
                                @else
                                    <span class="nav-link text-secondary opacity-50" aria-disabled="true" title="Route not yet registered">
                                @endif
                                        <span class="nav-link-icon">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24"
                                                 viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                {!! $iconPath !!}
                                            </svg>
                                        </span>
                                        <span class="nav-link-title">{{ $item['title'] }}</span>
                                        @unless($linkExists)<span class="small ms-auto">Soon</span>@endunless
                                @if($linkExists)
                                    </a>
                                @else
                                    </span>
                                @endif
                            </li>
                        @endif
                    @endforeach
                @endforeach
            </ul>
        </nav>
    </div>
</aside>
