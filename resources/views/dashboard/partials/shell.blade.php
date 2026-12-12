<div class="page-header d-print-none mb-3">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance / Dashboard</div>
                <h2 class="page-title">{{ $pageTitle }}</h2>
                <div class="text-secondary mt-1">{{ $pageDescription }} · {{ $context['scope_label'] }}</div>
            </div>
            <div class="col-auto ms-auto">
                @if($context['can_export'])
                    <a class="btn btn-outline-primary" href="{{ route('tenant.dashboard.export', request()->only(['period','from','to','branch_id'])) }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="icon me-1" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m-4 -4l4 4l4 -4M5 17v3h14v-3"/></svg>
                        Export dashboard CSV
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @php
        $setupAccess = app(\App\Services\Tenants\TenantManagementAccess::class);
        $setupGuide = $setupAccess->can('settings', 'view') ? app(\App\Services\Setup\InstitutionSetupGuide::class)->for($setupAccess->id()) : null;
    @endphp
    @if($setupGuide && $setupGuide['percentage'] < 100)
        <div class="alert alert-info d-flex align-items-center" id="setup-banner">
            <div class="flex-fill">Institution setup is {{ $setupGuide['percentage'] }}% complete ({{ $setupGuide['completed'] }} of {{ $setupGuide['total'] }} steps). Next: {{ $setupGuide['next']['title'] }}.</div>
            <a class="btn btn-info btn-sm ms-3" href="{{ route('tenant.setup.index') }}">Open setup guide</a>
        </div>
    @endif
    @include('dashboard.partials.filters')
    @if(!$context['owner'] && !$context['assigned_branch_ids'])
        <div class="alert alert-warning">You have no active branch assignments. All branch-scoped metrics are unavailable until an administrator assigns a branch.</div>
    @endif
    @if($context['currency'] === 'Currency not configured')
        <div class="alert alert-warning">The institution currency is not configured. Monetary figures require review.</div>
    @endif
    @if($context['group'] === 'client' && !empty($data['profile']))
        <div class="card mb-3"><div class="card-body"><div class="subheader mb-1">My profile</div><h3 class="mb-1">{{ collect([(string)($data['profile']->first_name ?? ''), (string)($data['profile']->middle_name ?? ''), (string)($data['profile']->last_name ?? '')])->filter()->implode(' ') ?: 'Client account' }}</h3><div class="text-secondary">{{ $data['profile']->client_number ?? $data['profile']->client_code ?? 'Your account summary' }}</div></div></div>
    @endif
    <h3 class="mb-3">{{ $context['group'] === 'client' ? 'My financial overview' : 'Key performance indicators' }}</h3>
    @include('dashboard.partials.cards')
    @include('dashboard.partials.trend')
    @include('dashboard.partials.tables')
    @if($data['missing'])
        <div class="alert alert-info mt-3">Some metrics are unavailable because the required table or columns are missing, or the data cannot be safely restricted to the selected branches: {{ implode(', ', $data['missing']) }}.</div>
    @endif
    <p class="text-secondary small mt-3">Generated {{ $data['generated_at'] }}. Figures are operational indicators, not audited financial statements. No cross-tenant information is included.</p>
</div></div>
