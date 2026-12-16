@extends('layouts.platform')
@section('title', $plan ? 'Edit Subscription Plan' : 'Create Subscription Plan')
@section('content')
@php
    $editing = (bool) $plan;
    $currentFeatures = old('features', $plan ? (json_decode($plan->features ?? '[]', true) ?: []) : []);
    $currentFeatures = is_array($currentFeatures) ? $currentFeatures : [];
@endphp
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Platform Administration / Plans &amp; Pricing</div><h2 class="page-title">{{ $editing ? 'Edit Subscription Plan' : 'Create Subscription Plan' }}</h2><div class="text-secondary mt-1">Set pricing, usage limits and the features available to subscribers.</div></div><div class="col-auto ms-auto"><a href="{{ route('platform.plans.index') }}" class="btn btn-outline-secondary">Back to Plans</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
@include('platform.partials.plans-navigation')
@include('platform.partials.plans-alerts')
<form method="POST" action="{{ $editing ? route('platform.plans.update', $plan->id) : route('platform.plans.store') }}">
    @csrf @if($editing) @method('PUT') @endif
    <div class="card mb-3"><div class="card-header"><div><h3 class="card-title">Plan Identity</h3><div class="text-secondary small">Provide a unique code and a clear customer-facing name.</div></div></div><div class="card-body"><div class="row g-3">
        <div class="col-md-6"><label for="code" class="form-label required">Plan Code</label><input id="code" name="code" class="form-control @error('code') is-invalid @enderror" maxlength="255" required placeholder="e.g. BUSINESS_MONTHLY" value="{{ old('code', $plan->code ?? '') }}">@error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-hint">Unique identifier; letters, numbers, underscores, dots and hyphens.</div></div>
        <div class="col-md-6"><label for="name" class="form-label required">Plan Name</label><input id="name" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="255" required placeholder="e.g. Business Growth" value="{{ old('name', $plan->name ?? '') }}">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label for="description" class="form-label">Description</label><textarea id="description" name="description" class="form-control @error('description') is-invalid @enderror" rows="3" placeholder="e.g. Suitable for growing microfinance institutions operating multiple branches.">{{ old('description', $plan->description ?? '') }}</textarea>@error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    </div></div></div>
    <div class="card mb-3"><div class="card-header"><div><h3 class="card-title">Pricing &amp; Billing</h3><div class="text-secondary small">Define the subscription fee and billing frequency.</div></div></div><div class="card-body"><div class="row g-3">
        <div class="col-md-4"><label for="price" class="form-label required">Price</label><input id="price" type="number" min="0" step="0.0001" name="price" class="form-control @error('price') is-invalid @enderror" required placeholder="e.g. 150000.00" value="{{ old('price', $plan->price ?? '0.00') }}">@error('price')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-hint">Enter 0 for a free plan.</div></div>
        <div class="col-md-4"><label for="currency_code" class="form-label required">Currency (ISO 4217)</label><x-ui.select name="currency_code" id="currency_code" :options="\App\Support\FormOptions::currencyOptions(old('currency_code', $plan->currency_code ?? 'TZS'))" :value="old('currency_code', $plan->currency_code ?? 'TZS')" required searchable placeholder="Select currency…" />@error('currency_code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label for="billing_cycle" class="form-label required">Billing Cycle</label><select id="billing_cycle" name="billing_cycle" class="form-select @error('billing_cycle') is-invalid @enderror" required>@foreach(['monthly'=>'Monthly','quarterly'=>'Quarterly','semiannual'=>'Semiannual','annual'=>'Annual','one_time'=>'One-time'] as $key=>$label)<option value="{{ $key }}" @selected(old('billing_cycle', $plan->billing_cycle ?? 'monthly') === $key)>{{ $label }}</option>@endforeach</select>@error('billing_cycle')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    </div></div></div>
    <div class="card mb-3"><div class="card-header"><div><h3 class="card-title">Resource Limits</h3><div class="text-secondary small">Maximum resources allowed under this plan.</div></div></div><div class="card-body"><div class="row g-3">
        @foreach(['max_branches'=>'Maximum Branches','max_users'=>'Maximum Users','max_clients'=>'Maximum Clients'] as $field=>$label)
            <div class="col-md-4"><label for="{{ $field }}" class="form-label required">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="number" min="0" max="2147483647" step="1" required class="form-control @error($field) is-invalid @enderror" placeholder="e.g. {{ $field === 'max_branches' ? '5' : ($field === 'max_users' ? '20' : '5000') }}" value="{{ old($field, $plan->$field ?? 0) }}">@error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        @endforeach
        <div class="col-12"><div class="text-secondary small">Zero is stored as 0. Decide whether it means “none” or “unlimited” in your application-wide entitlement enforcement before launching.</div></div>
    </div></div></div>
    <div class="card mb-3"><div class="card-header"><div><h3 class="card-title">Feature Entitlements</h3><div class="text-secondary small">Select globally enabled features included with this subscription plan.</div></div></div><div class="card-body">
        @forelse($featureFlags as $flag)
            <label class="form-check mb-2"><input type="checkbox" name="features[]" class="form-check-input" value="{{ $flag->code }}" @checked(in_array($flag->code, $currentFeatures, true))><span class="form-check-label"><strong>{{ $flag->name }}</strong> <span class="text-secondary small">({{ $flag->code }})</span></span></label>
        @empty<div class="alert alert-info mb-0">No globally enabled feature flags exist. <a href="{{ route('platform.features.create') }}">Create a feature</a> first, or save this plan without features.</div>@endforelse
        @error('features')<div class="text-danger small">{{ $message }}</div>@enderror
        @error('features.*')<div class="text-danger small">{{ $message }}</div>@enderror
        <div class="form-hint mt-2">Only globally enabled flags are selectable. Disabled flags already stored on a plan will be removed when this form is saved.</div>
    </div></div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Availability</h3></div><div class="card-body"><label class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked((bool) old('is_active', $plan->is_active ?? false))><span class="form-check-label">Active — available for new subscriptions</span></label><div class="form-hint">Deactivate a plan to stop offering it to new subscribers; existing subscriptions require separate business rules.</div></div></div>
    <div class="card"><div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('platform.plans.index') }}" class="btn btn-outline-secondary">Cancel</a><button type="submit" class="btn btn-primary">{{ $editing ? 'Save Changes' : 'Create Plan' }}</button></div></div>
</form></div></div>
@endsection
