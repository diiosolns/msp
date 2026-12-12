@extends('layouts.platform')

@section('title', 'Subscription Usage & Limits')

@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="page-pretitle">Platform Administration / Billing</div><h2 class="page-title">Subscription Usage &amp; Limits</h2><p class="text-secondary mt-1">Compare institutional resource counts with the limits configured in subscription plans.</p></div></div>
<div class="page-body"><div class="container-xl">
    @include('platform.partials.subscriptions-navigation')
    @include('platform.partials.subscriptions-alerts')
    <div class="card"><div class="card-table">
        <div class="card-header"><div class="row w-100 g-2 align-items-center"><div class="col-md-12"><h3 class="card-title mb-0">Institution Resource Usage</h3><p class="text-secondary m-0">Counts are calculated from configured resource tables; unavailable mappings display N/A.</p></div><div class="col-md-auto"><form method="GET" action="{{ route('platform.usage.index') }}" class="d-flex gap-2"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Search institution or code..." aria-label="Search institutions"><button type="submit" class="btn btn-primary">Search</button><a href="{{ route('platform.usage.index') }}" class="btn btn-outline-secondary">Reset</a></form></div></div></div>
        <div class="table-responsive"><table class="table table-vcenter table-selectable card-table"><thead><tr><th>Institution</th><th>Current Plan</th><th>Branches (Used / Limit)</th><th>Users (Used / Limit)</th><th>Clients (Used / Limit)</th><th>Actions</th></tr></thead><tbody class="table-tbody">
            @forelse($usage as $row)
                <tr><td><div class="fw-semibold">{{ $row->tenant_name }}</div><div class="text-secondary small">{{ $row->tenant_code }}</div></td><td>{{ $row->plan_name ?? 'No active subscription' }}</td>
                @foreach(['branches', 'users', 'clients'] as $resource)
                    @php $used = $row->{$resource . '_used'}; $limit = $row->{$resource . '_limit'}; $over = $row->{$resource . '_over'}; @endphp
                    <td><span class="{{ $over ? 'text-danger fw-bold' : '' }}">{{ $used === null ? 'N/A' : number_format($used) }} / {{ $row->subscription_id ? ($limit === null ? 'Unlimited' : number_format($limit)) : '—' }}</span>@if($over)<div class="small text-danger">Over by {{ number_format($used - $limit) }}: kept (grandfathered); no more can be added</div>@elseif($limit !== null && $used !== null && $used >= $limit)<div class="small text-warning">At the limit</div>@endif</td>
                @endforeach
                <td>@if($row->subscription_id)<a href="{{ route('platform.subscriptions.show', $row->subscription_id) }}" class="btn btn-sm btn-outline-primary">View Subscription</a>@else<a href="{{ route('platform.subscriptions.create', ['tenant_id' => $row->tenant_id]) }}" class="btn btn-sm btn-outline-secondary">Assign Plan</a>@endif</td></tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-5">No institutions match your search.</td></tr>@endforelse
        </tbody></table></div>
        <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2"><span class="text-secondary">Showing {{ $usage->firstItem() ?? 0 }}–{{ $usage->lastItem() ?? 0 }} of {{ $usage->total() }}</span>{{ $usage->links() }}</div>
    </div></div>
    <div class="text-secondary small mt-3"><strong>Interpretation:</strong> N/A means the resource table or mapping is unavailable; it does not mean zero usage. A limit of zero or NULL is treated as unlimited. @if(\App\Services\Platform\PlanQuota::mode() === 'block')Plan limits are enforced (decision D‑40): an institution at or above a limit cannot add another branch, active staff member or client, or reactivate a staff member; records already above the limit are kept and stay editable (grandfathered).@else Plan limits are reported only (<code>MF_QUOTA_ENFORCEMENT=report</code>); nothing is refused.@endif Configure <code>config/platform_subscription_usage.php</code> for your actual branch and client tables.</div>
</div></div>
@endsection
