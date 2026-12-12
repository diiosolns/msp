@extends('layouts.platform')
@section('title', 'Plan Details')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Platform Administration / Subscription Plans</div><h2 class="page-title">{{ $plan->name }}</h2><div class="text-secondary mt-1">{{ $plan->code }}</div></div><div class="col-auto ms-auto"><div class="btn-list"><a href="{{ route('platform.plans.index') }}" class="btn btn-outline-secondary">Back</a><a href="{{ route('platform.plans.edit', $plan->id) }}" class="btn btn-primary">Edit Plan</a></div></div></div></div></div>
<div class="page-body"><div class="container-xl">
@include('platform.partials.plans-navigation') @include('platform.partials.plans-alerts')
<div class="row row-cards">
    <div class="col-lg-7"><div class="card"><div class="card-header"><h3 class="card-title">Plan Overview</h3></div><div class="card-body"><dl class="row">
        <dt class="col-sm-5">Status</dt><dd class="col-sm-7"><span class="badge {{ $plan->is_active ? 'bg-success-lt' : 'bg-secondary-lt' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span></dd>
        <dt class="col-sm-5">Description</dt><dd class="col-sm-7">{{ $plan->description ?: '—' }}</dd>
        <dt class="col-sm-5">Price</dt><dd class="col-sm-7">{{ $plan->currency_code }} {{ \App\Support\Ui\Money::text($plan->price, 2) }}</dd>
        <dt class="col-sm-5">Billing Cycle</dt><dd class="col-sm-7">{{ ucfirst(str_replace('_', ' ', $plan->billing_cycle)) }}</dd>
        <dt class="col-sm-5">Max Branches</dt><dd class="col-sm-7">{{ $plan->max_branches }}</dd>
        <dt class="col-sm-5">Max Users</dt><dd class="col-sm-7">{{ $plan->max_users }}</dd>
        <dt class="col-sm-5">Max Clients</dt><dd class="col-sm-7">{{ $plan->max_clients }}</dd>
        <dt class="col-sm-5">Created</dt><dd class="col-sm-7">{{ $plan->created_at ?? '—' }}</dd>
    </dl></div></div></div>
    <div class="col-lg-5"><div class="card mb-3"><div class="card-header"><h3 class="card-title">Included Features</h3></div><div class="card-body">
        @forelse($plan->feature_codes as $code)
            @php $flag = $featureFlags->firstWhere('code', $code); @endphp
            <div class="d-flex justify-content-between align-items-center py-2 border-bottom"><span>{{ $flag->name ?? $code }}<span class="text-secondary small d-block">{{ $code }}</span></span><span class="badge {{ $flag && $flag->enabled ? 'bg-success-lt' : 'bg-warning-lt' }}">{{ $flag && $flag->enabled ? 'Enabled' : 'Unavailable' }}</span></div>
        @empty<p class="text-secondary mb-0">No feature entitlements assigned.</p>@endforelse
    </div></div>
    <div class="card"><div class="card-header"><h3 class="card-title text-danger">Delete Plan</h3></div><div class="card-body"><p class="text-secondary small">Delete only if no subscription records reference this plan. Deactivation is safer for previously offered plans.</p><form method="POST" action="{{ route('platform.plans.destroy', $plan->id) }}" onsubmit="return confirm('Permanently delete this plan?')">@csrf @method('DELETE')<label class="form-label" for="confirm_code">Type <strong>{{ $plan->code }}</strong> to confirm</label><input id="confirm_code" name="confirm_code" class="form-control mb-3 @error('confirm_code') is-invalid @enderror" required autocomplete="off" placeholder="Exact plan code">@error('confirm_code')<div class="invalid-feedback">{{ $message }}</div>@enderror<button class="btn btn-outline-danger" type="submit">Delete Plan</button></form></div></div></div>
</div></div></div>
@endsection
