@extends('layouts.platform')

@section('title', 'Subscriptions')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Platform Administration / Billing</div>
                <h2 class="page-title">Subscriptions</h2>
                <div class="text-secondary mt-1">Manage institution subscriptions, plans and billing terms.</div>
            </div>
            <div class="col-auto ms-auto">
                <a href="{{ route('platform.subscriptions.create') }}" class="btn btn-primary">New Subscription</a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        @include('platform.partials.subscriptions-navigation')
        @include('platform.partials.subscriptions-alerts')
        <div class="card">
            <div class="card-table">
                <div class="card-header">
                    <div class="row w-100 g-2 align-items-center">
                        <div class="col-md-12"><h3 class="card-title mb-0">Subscription Register</h3><p class="text-secondary m-0">Search and filter subscriptions by institution, plan and status.</p></div>
                        <div class="col-lg-auto">
                            <form method="GET" action="{{ route('platform.subscriptions.index') }}" class="d-flex flex-wrap gap-2">
                                <input name="search" type="search" class="form-control" style="max-width:230px" value="{{ request('search') }}" placeholder="Search institution or plan..." aria-label="Search subscriptions">
                                <select name="status" class="form-select w-auto" aria-label="Filter status">
                                    <option value="">All statuses</option>
                                    @foreach($statuses as $status)
                                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucwords(str_replace('_', ' ', $status)) }}</option>
                                    @endforeach
                                </select>
                                <select name="tenant_id" class="form-select w-auto" aria-label="Filter institution">
                                    <option value="">All institutions</option>
                                    @foreach($tenants as $tenant)
                                        <option value="{{ $tenant->id }}" @selected((string)request('tenant_id') === (string)$tenant->id)>{{ $tenant->legal_name }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-primary" type="submit">Filter</button>
                                <a class="btn btn-outline-secondary" href="{{ route('platform.subscriptions.index') }}">Reset</a>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter table-selectable card-table">
                        <thead><tr><th>Reference</th><th>Institution</th><th>Plan</th><th>Price</th><th>Period</th><th>Status</th><th class="w-1">Actions</th></tr></thead>
                        <tbody class="table-tbody">
                            @forelse($subscriptions as $subscription)
                                <tr>
                                    <td class="text-secondary">#{{ $subscription->id }}</td>
                                    <td><div class="fw-semibold">{{ $subscription->tenant_name }}</div><div class="text-secondary small">{{ $subscription->tenant_code }}</div></td>
                                    <td>{{ $subscription->plan_name }}</td>
                                    <td class="text-nowrap">{{ $subscription->billing_currency }} {{ \App\Support\Ui\Money::text($subscription->agreed_price, 2) }}</td>
                                    <td><div class="small">{{ $subscription->starts_at ? \Illuminate\Support\Carbon::parse($subscription->starts_at)->format('d M Y') : '—' }}</div><div class="text-secondary small">To {{ $subscription->ends_at ? \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('d M Y') : 'Open-ended' }}</div></td>
                                    <td>@include('platform.subscriptions.partials.status', ['status' => $subscription->status])</td>
                                    <td><div class="btn-list flex-nowrap"><a href="{{ route('platform.subscriptions.show', $subscription->id) }}" class="btn btn-sm btn-outline-primary">View</a><a href="{{ route('platform.subscriptions.edit', $subscription->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a></div></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-secondary py-5">No subscriptions found. Try clearing the filters or register a new subscription.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="text-secondary">Showing {{ $subscriptions->firstItem() ?? 0 }}–{{ $subscriptions->lastItem() ?? 0 }} of {{ $subscriptions->total() }}</span>
                    {{ $subscriptions->links() }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
