{{-- Tabler app launcher: core MSP modules + relevant integration setup shortcuts. --}}
@php
    $appViewer = auth()->user();
    $appIsPlatformAdmin = (bool) ($appViewer?->is_platform_admin ?? false);
    $appTenant = $resolvedTenant ?? $currentTenant ?? request()->attributes->get('tenant');
    $appTenantId = data_get($appTenant, 'id');
    if (!$appTenantId && class_exists(\App\Support\TenantContext::class)) {
        $appTenantId = app(\App\Support\TenantContext::class)->id();
    }
    $appTenantId = filter_var($appTenantId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $appMembership = null;
    if ($appViewer) {
        // A session selection is trusted only after verifying active membership.
        $appMemberships = \Illuminate\Support\Facades\DB::table('tenant_users')
            ->where('user_id', $appViewer->getAuthIdentifier())->where('status', 'active')->get();
        if (!$appTenantId) {
            $appSelectedId = session('current_tenant_id') ?? session('tenant_id');
            if ($appSelectedId && $appMemberships->contains('tenant_id', (int) $appSelectedId)) {
                $appTenantId = (int) $appSelectedId;
            } elseif ($appMemberships->count() === 1) {
                $appTenantId = (int) $appMemberships->first()->tenant_id;
            }
        }
        $appMembership = $appTenantId ? $appMemberships->firstWhere('tenant_id', $appTenantId) : null;
    }
    $appPlatformRequested = (bool) ($platformLayout ?? request()->routeIs('platform.*'));
    $appMode = $appIsPlatformAdmin && ($appPlatformRequested || (!$appMembership && !$appTenantId)) ? 'platform' : 'tenant';
    $appTenantId = $appMembership ? (int) $appMembership->tenant_id : null;

    $appPlatformOwnerIds = array_map('intval', (array) config('platform_access.owner_user_ids', []));
    $appPlatformOwnerRoles = (array) config('platform_access.owner_role_names', ['Platform Owner', 'Platform Super Administrator']);
    $appIsPlatformOwner = $appIsPlatformAdmin && $appViewer && (
        in_array((int) $appViewer->getAuthIdentifier(), $appPlatformOwnerIds, true)
        || (method_exists($appViewer, 'hasRole') && collect($appPlatformOwnerRoles)
            ->contains(fn ($role) => $appViewer->hasRole($role)))
    );

    // Permission codes mirror the existing permission-aware sidebar.
    $appCatalog = [
        'platform' => [
            ['title' => 'Dashboard', 'route' => 'platform.dashboard', 'ability' => 'platform.dashboard.view', 'icon' => 'dashboard'],
            ['title' => 'Institutions', 'route' => 'platform.tenants.index', 'ability' => 'platform.tenants.view', 'icon' => 'building'],
            ['title' => 'Platform Users', 'route' => 'platform.users.index', 'ability' => 'platform.users.view', 'icon' => 'users'],
            ['title' => 'Access & Roles', 'route' => 'platform.access.index', 'ability' => '@platform-owner', 'icon' => 'shield'],
            ['title' => 'Plans & Pricing', 'route' => 'platform.plans.index', 'ability' => 'platform.plans.view', 'icon' => 'layers'],
            ['title' => 'Subscriptions', 'route' => 'platform.subscriptions.index', 'ability' => 'platform.subscriptions.view', 'icon' => 'repeat'],
            ['title' => 'Billing', 'route' => 'platform.invoices.index', 'ability' => 'platform.billing.view', 'icon' => 'wallet'],
            ['title' => 'Reports', 'route' => 'platform.reports.index', 'ability' => 'platform.reports.view', 'icon' => 'chart'],
            ['title' => 'Audit Logs', 'route' => 'platform.audit.index', 'ability' => 'platform.audit.view', 'icon' => 'activity'],
            ['title' => 'Monitoring', 'route' => 'platform.monitoring.health', 'ability' => 'platform.monitoring.view', 'icon' => 'activity'],
            ['title' => 'Settings', 'route' => 'platform.settings', 'ability' => 'platform.settings.view', 'icon' => 'settings'],
            ['title' => 'Integrations', 'route' => 'platform.monitoring.integrations', 'ability' => 'platform.monitoring.view', 'icon' => 'plug'],
        ],
        'tenant' => [
            ['title' => 'Dashboard', 'route' => 'tenant.dashboard', 'ability' => 'tenant.dashboard.view', 'icon' => 'dashboard'],
            ['title' => 'Clients & KYC', 'route' => 'clients.index', 'ability' => 'clients.view', 'icon' => 'users'],
            ['title' => 'Loan Applications', 'route' => 'loans.applications.index', 'ability' => 'loans.applications.view', 'icon' => 'file'],
            ['title' => 'Loan Accounts', 'route' => 'loans.accounts.index', 'ability' => 'loans.accounts.view', 'icon' => 'wallet'],
            ['title' => 'Repayments', 'route' => 'loans.repayments.index', 'ability' => 'loans.repayments.view', 'icon' => 'repeat'],
            ['title' => 'Collections', 'route' => 'loans.collections.index', 'ability' => 'loans.collections.view', 'icon' => 'activity'],
            ['title' => 'Savings', 'route' => 'savings.accounts.index', 'ability' => 'savings.accounts.view', 'icon' => 'wallet'],
            ['title' => 'Payments', 'route' => 'payments.index', 'ability' => 'payments.view', 'icon' => 'credit'],
            ['title' => 'Accounting', 'route' => 'accounting.chart-of-accounts.index', 'ability' => 'accounting.chart_of_accounts.view', 'icon' => 'book'],
            ['title' => 'Reports', 'route' => 'reports.index', 'ability' => 'reports.view', 'icon' => 'chart'],
            ['title' => 'Branches', 'route' => 'branches.index', 'ability' => 'branches.view', 'icon' => 'building'],
            ['title' => 'Users', 'route' => 'users.index', 'ability' => 'users.view', 'icon' => 'users'],
            ['title' => 'Notifications', 'route' => 'notifications.index', 'ability' => 'notifications.view', 'icon' => 'mail'],
            ['title' => 'Audit', 'route' => 'audit.index', 'ability' => 'audit.view', 'icon' => 'shield'],
            ['title' => 'Settings', 'route' => 'tenant.settings.index', 'ability' => 'tenant.settings.view', 'icon' => 'settings'],
            ['title' => 'My Subscription', 'route' => 'tenant.subscription.index', 'ability' => 'tenant.subscription.view', 'icon' => 'layers'],
        ],
    ];

    // Keep real Tabler brand image references. These are setup links, not claims of connected services.
    $appIntegrations = [
        ['title' => 'WhatsApp', 'image' => asset('assets/img/brands/whatsapp.svg')],
        ['title' => 'Google Drive', 'image' => asset('assets/img/brands/google-drive.svg')],
        ['title' => 'Google Maps', 'image' => asset('assets/img/brands/google-maps.svg')],
        ['title' => 'Office 365', 'image' => asset('assets/img/brands/office-365.svg')],
        ['title' => 'Mailchimp', 'image' => asset('assets/img/brands/mailchimp.svg')],
        ['title' => 'Stripe', 'image' => asset('assets/img/brands/stripe.svg')],
        ['title' => 'PayPal', 'image' => asset('assets/img/brands/paypal.svg')],
        ['title' => 'Google Analytics', 'image' => asset('assets/img/brands/google-analytics.svg')],
        ['title' => 'Zoom', 'image' => asset('assets/img/brands/zoom.svg')],
    ];

    $appIcons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'building' => '<path d="M4 21V5a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v16M2 21h20M9 21v-4h6v4M8 7h.01M12 7h.01M16 7h.01"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M16 4a4 4 0 0 1 0 8"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10ZM9 12l2 2 4-4"/>',
        'layers' => '<path d="M12 2 2 7l10 5 10-5-10-5ZM2 12l10 5 10-5M2 17l10 5 10-5"/>',
        'repeat' => '<path d="m17 2 4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3"/>',
        'wallet' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 9h18M15 15h3"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20V8M2 20h20"/>',
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41"/>',
        'plug' => '<path d="M7 2v6M17 2v6M5 8h14v3a7 7 0 0 1-14 0V8ZM12 18v4"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8"/>',
        'credit' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h3"/>',
        'book' => '<path d="M12 7a4 4 0 0 0-4-2H3v14h5a4 4 0 0 1 4 2V7Zm0 0a4 4 0 0 1 4-2h5v14h-5a4 4 0 0 0-4 2"/>',
        'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m3 6 9 7 9-7"/>',
    ];

    // Calculate effective tenant permissions: role grants + direct allows - direct denies.
    // Branch-scoped permissions require an active branch assignment.
    $appEffective = [];
    if ($appViewer && $appMode === 'tenant' && $appMembership && $appTenantId) {
        $appUserId = (int) $appViewer->getAuthIdentifier();
        $appIsOwner = (bool) ($appMembership->is_owner ?? false);
        $appBranches = \Illuminate\Support\Facades\DB::table('branch_user_assignments')
            ->where('tenant_id', $appTenantId)->where('user_id', $appUserId)
            ->whereNull('ended_at')->pluck('branch_id')->map(fn ($id) => (int) $id)->all();
        $appBranch = $currentBranch ?? request()->attributes->get('branch');
        $appBranchId = data_get($appBranch, 'id');
        $appBranchId = $appBranchId && \Illuminate\Support\Facades\DB::table('branch_offices')
            ->where('tenant_id', $appTenantId)->where('id', $appBranchId)->exists() ? (int) $appBranchId : null;
        $appContexts = $appBranchId !== null ? [$appBranchId] : array_merge([null], $appBranches);
        $appContexts = array_values(array_unique($appContexts, SORT_REGULAR));
        $appRoleGrants = \Illuminate\Support\Facades\DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', fn ($join) => $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id'))
            ->join('sys_role_permissions as rp', fn ($join) => $join->on('rp.role_id', '=', 'r.id')->on('rp.tenant_id', '=', 'r.tenant_id'))
            ->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.tenant_id', $appTenantId)->where('ur.user_id', $appUserId)
            ->where('p.code', 'not like', 'platform.%')->get(['p.code', 'r.scope', 'ur.branch_id']);
        $appOverrides = \Illuminate\Support\Facades\DB::table('sys_user_permissions as up')
            ->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
            ->where('up.tenant_id', $appTenantId)->where('up.user_id', $appUserId)
            ->where('p.code', 'not like', 'platform.%')->get(['p.code', 'up.effect', 'up.branch_id']);
        $appOwnerCodes = $appIsOwner ? \Illuminate\Support\Facades\DB::table('sys_permissions')
            ->where('code', 'not like', 'platform.%')->pluck('code')->all() : [];
        $appInstitutionScopes = array_unique(['institution', 'tenant', (string) config('microfinance_access.tenant_scope_value', 'institution')]);
        $appBranchScopes = array_unique(['branch', (string) config('microfinance_access.branch_scope_value', 'branch')]);
        foreach ($appContexts as $appContextBranch) {
            $appAllowedHere = array_fill_keys($appOwnerCodes, true);
            foreach ($appRoleGrants as $appGrant) {
                if (in_array((string) $appGrant->scope, $appInstitutionScopes, true) && $appGrant->branch_id === null) {
                    $appAllowedHere[$appGrant->code] = true;
                } elseif (in_array((string) $appGrant->scope, $appBranchScopes, true)
                    && $appContextBranch !== null && (int) $appGrant->branch_id === (int) $appContextBranch
                    && in_array((int) $appContextBranch, $appBranches, true)) {
                    $appAllowedHere[$appGrant->code] = true;
                }
            }
            $appDeniedHere = [];
            foreach ($appOverrides as $appOverride) {
                $appOverrideBranch = $appOverride->branch_id;
                $appApplies = $appOverrideBranch === null
                    || ($appContextBranch !== null && (int) $appOverrideBranch === (int) $appContextBranch
                        && ($appIsOwner || in_array((int) $appContextBranch, $appBranches, true)));
                if (!$appApplies) continue;
                if (strtolower((string) $appOverride->effect) === 'deny') $appDeniedHere[$appOverride->code] = true;
                if (strtolower((string) $appOverride->effect) === 'allow') $appAllowedHere[$appOverride->code] = true;
            }
            foreach ($appDeniedHere as $appCode => $_) unset($appAllowedHere[$appCode]);
            foreach ($appAllowedHere as $appCode => $_) $appEffective[$appCode] = true;
        }
    }

    $appVisible = collect($appCatalog[$appMode])
        ->filter(function ($app) use ($appViewer, $appMode, $appIsPlatformAdmin, $appIsPlatformOwner, $appEffective) {
            if (!\Illuminate\Support\Facades\Route::has($app['route'])) return false;
            if ($appMode === 'platform') {
                return $appIsPlatformAdmin && ($app['ability'] === '@platform-owner'
                    ? $appIsPlatformOwner : ($appIsPlatformOwner || (bool) $appViewer?->can($app['ability'])));
            }
            return isset($appEffective[$app['ability']]);
        })->values();
    $appIntegrationRoute = $appMode === 'platform' ? 'platform.monitoring.integrations' : 'tenant.integrations.index';
    $appIntegrationAbility = $appMode === 'platform' ? 'platform.monitoring.view' : 'tenant.integrations.view';
    $appShowIntegrations = \Illuminate\Support\Facades\Route::has($appIntegrationRoute) && (
        $appMode === 'platform'
            ? ($appIsPlatformAdmin && ($appIsPlatformOwner || (bool) $appViewer?->can($appIntegrationAbility)))
            : isset($appEffective[$appIntegrationAbility])
    );
@endphp

<!-- BEGIN APPS -->
<div class="nav-item dropdown d-none d-md-flex">
    <a href="#" class="nav-link px-0" data-bs-toggle="dropdown" data-bs-auto-close="outside"
       aria-label="Show app menu" aria-expanded="false" title="Applications">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
             fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon">
            <path d="M4 5a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v4a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1l0 -4"/>
            <path d="M4 15a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v4a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1l0 -4"/>
            <path d="M14 15a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v4a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1l0 -4"/>
            <path d="M14 7h6M17 4v6"/>
        </svg>
    </a>
    <div class="dropdown-menu dropdown-menu-arrow dropdown-menu-end dropdown-menu-card" style="width: 390px; max-width: 96vw;">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">{{ $appMode === 'platform' ? 'Platform Apps' : 'My Apps' }}</h3>
                <span class="badge bg-primary-lt ms-2">{{ $appVisible->count() }}</span>
                @if(\Illuminate\Support\Facades\Route::has($appMode === 'platform' ? 'platform.settings' : 'tenant.settings.index'))
                    @php $appSettingsRoute = $appMode === 'platform' ? 'platform.settings' : 'tenant.settings.index'; @endphp
                    @if($appVisible->contains('route', $appSettingsRoute))
                        <a href="{{ route($appSettingsRoute) }}" class="btn btn-action ms-auto" title="Settings" aria-label="Settings">
                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2"/></svg>
                        </a>
                    @endif
                @endif
            </div>
            <div class="card-body p-2">
                <input type="search" class="form-control form-control-sm mb-2" id="msp-app-search"
                       placeholder="Search applications..." aria-label="Search applications" autocomplete="off">
                <div class="scroll-y" style="max-height: 50vh; overflow-y: auto;" id="msp-app-grid">
                    @if($appVisible->isNotEmpty())
                        <div class="text-secondary small fw-semibold px-2 py-1 msp-app-heading">{{ $appMode === 'platform' ? 'Platform Modules' : 'Institution Modules' }}</div>
                        <div class="row g-0 msp-app-group">
                            @foreach($appVisible as $app)
                                <div class="col-4 msp-app-item" data-app-name="{{ strtolower($app['title']) }}">
                                    <a href="{{ route($app['route']) }}" class="d-flex flex-column align-items-center text-center text-secondary py-2 px-1 link-hoverable text-decoration-none" title="{{ $app['title'] }}">
                                        <span class="avatar avatar-md bg-primary-lt text-primary mb-2">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $appIcons[$app['icon']] !!}</svg>
                                        </span>
                                        <span class="small fw-medium text-body">{{ $app['title'] }}</span>
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    @elseif(!$appShowIntegrations)
                        <div class="text-center text-secondary small py-4">No applications available for the current account and institution.</div>
                    @endif

                    @if($appShowIntegrations)
                        <div class="text-secondary small fw-semibold px-2 pt-3 pb-1 msp-app-heading">Integration Setup</div>
                        <div class="row g-0 msp-app-group">
                            @foreach($appIntegrations as $integration)
                                <div class="col-4 msp-app-item" data-app-name="{{ strtolower($integration['title']) }}">
                                    <a href="{{ route($appIntegrationRoute) }}" class="d-flex flex-column align-items-center text-center text-secondary py-2 px-1 link-hoverable text-decoration-none" title="Configure {{ $integration['title'] }}">
                                        <img src="{{ $integration['image'] }}" class="w-6 h-6 mx-auto mb-2" width="28" height="28" alt="{{ $integration['title'] }} logo" loading="lazy">
                                        <span class="small fw-medium text-body">{{ $integration['title'] }}</span>
                                    </a>
                                </div>
                            @endforeach
                        </div>
                        <p class="text-secondary small px-2 mb-1">Integration shortcuts open setup; they do not indicate an active connection.</p>
                    @endif
                </div>
                <div class="text-center text-secondary small py-3 d-none" id="msp-app-no-results">No matching applications.</div>
            </div>
        </div>
    </div>
</div>
<!-- END APPS -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('msp-app-search');
    const grid = document.getElementById('msp-app-grid');
    const empty = document.getElementById('msp-app-no-results');
    if (!input || !grid || !empty) return;
    input.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        let visible = 0;
        grid.querySelectorAll('.msp-app-item').forEach(function (item) {
            const show = item.dataset.appName.includes(q);
            item.classList.toggle('d-none', !show);
            if (show) visible++;
        });
        grid.querySelectorAll('.msp-app-group').forEach(function (group) {
            const any = !!group.querySelector('.msp-app-item:not(.d-none)');
            group.classList.toggle('d-none', !any);
            const heading = group.previousElementSibling;
            if (heading && heading.classList.contains('msp-app-heading')) heading.classList.toggle('d-none', !any);
        });
        empty.classList.toggle('d-none', visible !== 0);
    });
});
</script>
