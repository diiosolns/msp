@extends('layouts.platform')

@section('title', $subscription ? 'Edit Subscription' : 'New Subscription')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle">Platform Administration / Billing</div>
        <h2 class="page-title">{{ $subscription ? 'Edit Subscription' : 'New Subscription' }}</h2>
        <p class="text-secondary mt-1">Assign a plan and specify the institution's subscription terms.</p>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        @include('platform.partials.subscriptions-navigation')
        @include('platform.partials.subscriptions-alerts')
        <form method="POST" action="{{ $subscription ? route('platform.subscriptions.update', $subscription->id) : route('platform.subscriptions.store') }}">
            @csrf
            @if($subscription) @method('PUT') @endif
            <div class="row justify-content-center">
                <div class="col-xl-10">
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">Institution &amp; Plan</h3></div>
                        <div class="card-body"><div class="row g-3">
                            <div class="col-md-6">
                                <label for="tenant_id" class="form-label required">Institution</label>
                                <select id="tenant_id" name="tenant_id" class="form-select @error('tenant_id') is-invalid @enderror" required>
                                    <option value="">Select an institution...</option>
                                    @foreach($tenants as $tenant)
                                        <option value="{{ $tenant->id }}" @selected((string)old('tenant_id', $subscription->tenant_id ?? request('tenant_id', '')) === (string)$tenant->id)>{{ $tenant->legal_name }} ({{ $tenant->code }})</option>
                                    @endforeach
                                </select>
                                @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Choose the institution that will be billed.</small>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="plan_id" class="form-label required">Subscription Plan</label>
                                <select id="plan_id" name="plan_id" class="form-select @error('plan_id') is-invalid @enderror" required>
                                    <option value="">Select a subscription plan...</option>
                                    @foreach($plans as $plan)
                                        <option value="{{ $plan->id }}" @selected((string)old('plan_id', $subscription->plan_id ?? '') === (string)$plan->id) @disabled(!$subscription && !$plan->is_active)>{{ $plan->name }} ({{ $plan->code }}){{ $plan->is_active ? '' : ' — Inactive' }}</option>
                                    @endforeach
                                </select>
                                @error('plan_id')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Only active plans can be selected for a new subscription.</small>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="billing_currency" class="form-label required">Billing Currency</label>
                                <x-ui.select name="billing_currency" id="billing_currency" :options="\App\Support\FormOptions::currencyOptions(old('billing_currency', $subscription->billing_currency ?? 'TZS'))" :value="old('billing_currency', $subscription->billing_currency ?? 'TZS')" required searchable placeholder="Select currency…" />
                                @error('billing_currency')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Three-letter ISO currency code; confirm it matches the commercial agreement.</small>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="agreed_price" class="form-label required">Agreed Price</label>
                                <input id="agreed_price" type="number" min="0" step="0.0001" name="agreed_price" class="form-control @error('agreed_price') is-invalid @enderror" value="{{ old('agreed_price', $subscription->agreed_price ?? '') }}" placeholder="e.g. 250000.00" required>
                                @error('agreed_price')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Contracted price for the plan's billing cycle. No invoice is generated automatically.</small>@enderror
                            </div>
                        </div></div>
                    </div>
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">Subscription Dates &amp; Status</h3></div>
                        <div class="card-body"><div class="row g-3">
                            <div class="col-md-6">
                                <label for="status" class="form-label required">Status</label>
                                <select id="status" name="status" class="form-select @error('status') is-invalid @enderror" required>
                                    @foreach($statuses as $status)
                                        <option value="{{ $status }}" @selected(old('status', $subscription->status ?? 'pending') === $status)>{{ ucwords(str_replace('_', ' ', $status)) }}</option>
                                    @endforeach
                                </select>
                                @error('status')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Use Pending until the subscription is ready to become effective.</small>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="starts_at" class="form-label required">Start Date &amp; Time</label>
                                <input id="starts_at" type="datetime-local" name="starts_at" class="form-control @error('starts_at') is-invalid @enderror" value="{{ old('starts_at', $subscription?->starts_at ? \Illuminate\Support\Carbon::parse($subscription->starts_at)->format('Y-m-d\TH:i') : '') }}" required>
                                @error('starts_at')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Local platform time; must be earlier than the expiry date.</small>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="ends_at" class="form-label">End Date &amp; Time</label>
                                <input id="ends_at" type="datetime-local" name="ends_at" class="form-control @error('ends_at') is-invalid @enderror" value="{{ old('ends_at', $subscription?->ends_at ? \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('Y-m-d\TH:i') : '') }}">
                                @error('ends_at')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Leave blank only for an open-ended agreement.</small>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="trial_ends_at" class="form-label">Trial End Date &amp; Time</label>
                                <input id="trial_ends_at" type="datetime-local" name="trial_ends_at" class="form-control @error('trial_ends_at') is-invalid @enderror" value="{{ old('trial_ends_at', $subscription?->trial_ends_at ? \Illuminate\Support\Carbon::parse($subscription->trial_ends_at)->format('Y-m-d\TH:i') : '') }}">
                                @error('trial_ends_at')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Optional; must fall within the subscription period.</small>@enderror
                            </div>
                            <div class="col-12">
                                <label for="metadata" class="form-label">Additional Metadata (JSON)</label>
                                <textarea id="metadata" name="metadata" class="form-control font-monospace @error('metadata') is-invalid @enderror" rows="4" placeholder='{"contract_reference":"AGR-2026-001","notes":"Annual agreement"}'>{{ old('metadata', $subscription?->metadata ? json_encode(json_decode($subscription->metadata), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '') }}</textarea>
                                @error('metadata')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Optional valid JSON object. Do not include passwords, payment credentials or other secrets.</small>@enderror
                            </div>
                        </div></div>
                    </div>
                    <div class="alert alert-info">Changes to subscription terms do not automatically create invoices, record payments or charge customers. Coordinate financial changes with the billing workflow.</div>
                    <div class="card"><div class="card-footer text-end"><a href="{{ route('platform.subscriptions.index') }}" class="btn btn-outline-secondary">Cancel</a><button type="submit" class="btn btn-primary">{{ $subscription ? 'Save Changes' : 'Create Subscription' }}</button></div></div>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
