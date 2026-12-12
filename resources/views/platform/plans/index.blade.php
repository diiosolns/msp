@extends('layouts.platform')
@section('title', 'Subscription Plans')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Platform Administration / Plans &amp; Pricing</div><h2 class="page-title">Subscription Plans</h2><div class="text-secondary mt-1">Configure pricing, billing cycles, resource limits and included features.</div></div>
    <div class="col-auto ms-auto"><a href="{{ route('platform.plans.create') }}" class="btn btn-primary">Create Plan</a></div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @include('platform.partials.plans-navigation')
    @include('platform.partials.plans-alerts')
    <div class="row row-cards mb-3">
        @foreach(['total' => 'Total Plans', 'active' => 'Active Plans', 'inactive' => 'Inactive Plans'] as $key => $label)
            <div class="col-sm-6 col-lg-4"><div class="card card-sm"><div class="card-body"><div class="text-secondary">{{ $label }}</div><div class="h2 mb-0">{{ number_format($stats[$key]) }}</div></div></div></div>
        @endforeach
    </div>
    <div class="card"><div class="card-table">
        <div class="card-header"><div class="row g-2 w-100 align-items-center">
            <div class="col"><h3 class="card-title mb-0">Plans Directory</h3><p class="text-secondary m-0">Search by plan code, name or description.</p></div>
            <div class="col-md-auto"><form method="GET" action="{{ route('platform.plans.index') }}" class="d-flex flex-wrap gap-2">
                <input name="search" type="search" class="form-control" placeholder="Search plans..." value="{{ request('search') }}" aria-label="Search plans">
                <select name="status" class="form-select w-auto" aria-label="Plan status"><option value="">All statuses</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option></select>
                <select name="cycle" class="form-select w-auto" aria-label="Billing cycle"><option value="">All cycles</option>@foreach($cycles as $cycle)<option value="{{ $cycle }}" @selected(request('cycle') === $cycle)>{{ ucfirst(str_replace('_', ' ', $cycle)) }}</option>@endforeach</select>
                <button class="btn btn-primary" type="submit">Filter</button><a href="{{ route('platform.plans.index') }}" class="btn btn-outline-secondary">Reset</a>
            </form></div>
        </div></div>
        <div class="table-responsive"><table class="table table-vcenter table-selectable card-table"><thead><tr><th>Plan</th><th>Price</th><th>Billing Cycle</th><th>Limits (B / U / C)</th><th>Status</th><th class="w-1">Actions</th></tr></thead>
        <tbody class="table-tbody">@forelse($plans as $plan)<tr>
            <td><a class="fw-semibold" href="{{ route('platform.plans.show', $plan->id) }}">{{ $plan->name }}</a><div class="text-secondary small">{{ $plan->code }}</div></td>
            <td class="text-nowrap">{{ $plan->currency_code }} {{ \App\Support\Ui\Money::text($plan->price, 2) }}</td>
            <td>{{ ucfirst(str_replace('_', ' ', $plan->billing_cycle)) }}</td>
            <td>{{ $plan->max_branches }} / {{ $plan->max_users }} / {{ $plan->max_clients }}</td>
            <td><span class="badge {{ $plan->is_active ? 'bg-success-lt' : 'bg-secondary-lt' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span></td>
            <td><div class="btn-list flex-nowrap"><a href="{{ route('platform.plans.show', $plan->id) }}" class="btn btn-sm btn-outline-primary">View</a><a href="{{ route('platform.plans.edit', $plan->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a></div></td>
        </tr>@empty<tr><td colspan="6" class="text-center text-secondary py-5">No plans found. Create a plan or adjust your filters.</td></tr>@endforelse</tbody></table></div>
        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2"><span class="text-secondary small">Showing {{ $plans->firstItem() ?? 0 }}–{{ $plans->lastItem() ?? 0 }} of {{ $plans->total() }}</span>{{ $plans->links() }}</div>
    </div></div>
    <div class="text-secondary small mt-3">B / U / C = maximum branches, users and clients. Confirm how zero limits are interpreted in your subscription enforcement logic.</div>
</div></div>
@endsection
