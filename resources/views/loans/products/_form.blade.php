@php
    $editing = isset($record);
    $current = $record ?? null;
    $feeRows = old('fees');
    if ($feeRows === null) {
        $feeRows = $editing ? $record->loanProductFees->map(fn ($fee) => $fee->toArray())->all() : [];
    }
@endphp
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Product Information</h3></div><div class="card-body">
    @if($editing)
    <div class="alert alert-info mb-3" role="note">Product code: <strong>{{ $record->code }}</strong> (set when the product was created and cannot be changed).</div>
    @endif
    <div class="row g-3">
    @unless($editing)<x-ui.reference-input name="code" entity="loan_product" label="Product code" maxlength="30" col="col-md-12" />@endunless
    <div class="col-md-9"><label for="name" class="form-label required">Product Name</label><input placeholder="e.g. Business Growth Loan" id="name" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="255" required value="{{ old('name', $current?->name) }}">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label for="currency_code" class="form-label required">Currency Code</label><x-ui.select name="currency_code" id="currency_code" :options="\App\Support\FormOptions::currencyOptions(old('currency_code', $current?->currency_code ?? 'TZS'), app(\App\Support\TenantAccess::class)->id())" :value="old('currency_code', $current?->currency_code ?? 'TZS')" required searchable placeholder="Select currency…" />@error('currency_code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-12"><label for="description" class="form-label">Description</label><textarea placeholder="e.g. Working-capital loan for small traders, repaid monthly" id="description" name="description" rows="2" class="form-control">{{ old('description', $current?->description) }}</textarea></div>
    <div class="col-md-3"><label for="status" class="form-label required">Status</label><select id="status" name="status" class="form-select" required>@foreach($statuses as $option)<option value="{{ $option }}" @selected(old('status', $current?->status ?? 'draft') === $option)>{{ ucfirst($option) }}</option>@endforeach</select></div>
    <div class="col-md-3"><label for="effective_from" class="form-label">Effective From</label><input id="effective_from" type="date" name="effective_from" class="form-control" value="{{ old('effective_from', $current?->effective_from?->format('Y-m-d')) }}"></div>
    <div class="col-md-3"><label for="effective_to" class="form-label">Effective To</label><input id="effective_to" type="date" name="effective_to" class="form-control" value="{{ old('effective_to', $current?->effective_to?->format('Y-m-d')) }}"></div>
</div></div></div>
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Principal, Term & Interest</h3></div><div class="card-body"><div class="row g-3">
    <div class="col-md-3"><label class="form-label required" for="min_principal">Minimum Principal</label><input placeholder="e.g. 100000" id="min_principal" type="number" min="0.0001" step="0.0001" name="min_principal" required class="form-control" value="{{ old('min_principal', $current?->min_principal) }}"></div>
    <div class="col-md-3"><label class="form-label required" for="max_principal">Maximum Principal</label><input placeholder="e.g. 5000000" id="max_principal" type="number" min="0.0001" step="0.0001" name="max_principal" required class="form-control" value="{{ old('max_principal', $current?->max_principal) }}"></div>
    <div class="col-md-2"><label class="form-label required" for="min_term">Minimum Term</label><input placeholder="e.g. 1" id="min_term" type="number" min="1" step="1" name="min_term" required class="form-control" value="{{ old('min_term', $current?->min_term ?? 1) }}"></div>
    <div class="col-md-2"><label class="form-label required" for="max_term">Maximum Term</label><input placeholder="e.g. 12" id="max_term" type="number" min="1" step="1" name="max_term" required class="form-control" value="{{ old('max_term', $current?->max_term ?? 12) }}"></div>
    <div class="col-md-2"><label class="form-label required" for="term_unit">Term Unit</label><select id="term_unit" name="term_unit" class="form-select" required>@foreach($termUnits as $option)<option value="{{ $option }}" @selected(old('term_unit', $current?->term_unit ?? 'months') === $option)>{{ ucfirst($option) }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label required" for="interest_method">Interest Method</label><select id="interest_method" name="interest_method" class="form-select" required>@foreach($interestMethods as $option)<option value="{{ $option }}" @selected(old('interest_method', $current?->interest_method ?? 'reducing_balance') === $option)>{{ ucwords(str_replace('_', ' ', $option)) }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label required" for="annual_interest_rate">Annual Interest Rate (%)</label><input placeholder="e.g. 24" id="annual_interest_rate" type="number" min="0" step="0.00000001" name="annual_interest_rate" required class="form-control" value="{{ old('annual_interest_rate', $current?->annual_interest_rate ?? 0) }}"></div>
    <div class="col-md-4"><label class="form-label required" for="repayment_frequency">Repayment Frequency</label><select id="repayment_frequency" name="repayment_frequency" class="form-select" required>@foreach($frequencies as $option)<option value="{{ $option }}" @selected(old('repayment_frequency', $current?->repayment_frequency ?? 'monthly') === $option)>{{ ucfirst($option) }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label required" for="grace_period_days">Grace Period (Days)</label><input placeholder="e.g. 7" id="grace_period_days" type="number" min="0" step="1" name="grace_period_days" required class="form-control" value="{{ old('grace_period_days', $current?->grace_period_days ?? 0) }}"></div>
    <div class="col-md-4"><label class="form-label" for="penalty_method">Penalty Method</label><select id="penalty_method" name="penalty_method" class="form-select">@foreach($penaltyMethods as $option)<option value="{{ $option }}" @selected(old('penalty_method', $current?->penalty_method ?? 'none') === $option)>{{ ucfirst($option) }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label" for="penalty_rate">Penalty Rate / Amount</label><input placeholder="e.g. 2" id="penalty_rate" type="number" min="0" step="0.00000001" name="penalty_rate" class="form-control" value="{{ old('penalty_rate', $current?->penalty_rate) }}"><small class="form-hint">Percentage for percentage method, currency amount for fixed method.</small></div>
</div></div></div>
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Rules & Accounting</h3></div><div class="card-body"><div class="row g-3">
    @foreach(['allow_early_repayment'=>'Allow Early Repayment','allow_rescheduling'=>'Allow Rescheduling','requires_guarantor'=>'Requires Guarantor','requires_collateral'=>'Requires Collateral'] as $field => $label)
        <div class="col-md-3"><label class="form-label" for="{{ $field }}">{{ $label }}</label><select id="{{ $field }}" name="{{ $field }}" class="form-select"><option value="0" @selected((string)old($field, $current?->{$field} ? '1' : '0') === '0')>No</option><option value="1" @selected((string)old($field, $current?->{$field} ? '1' : '0') === '1')>Yes</option></select></div>
    @endforeach
    {{-- The product's GL mapping JSON is kept in the database but never read by posting, so it is not edited here.
         Loan postings use Accounting > GL Mappings with product type "Loan products". --}}
    <div class="col-12"><div class="form-hint"><i class="ti ti-info-circle me-1"></i>Accounting for this product is set in <a href="{{ route('accounting.mappings.index') }}">GL Mappings</a> (choose product type "Loan products").</div></div>
</div></div></div>
<div class="card mb-3"><div class="card-header d-flex align-items-center justify-content-between"><div><h3 class="card-title mb-0">Product Fees</h3><div class="text-secondary small">Optional fees linked to this product; existing fees are deactivated rather than deleted.</div></div><button type="button" class="btn btn-outline-primary" id="add-fee">+ Add Fee</button></div>
    <div class="card-body"><div id="fee-rows">
        @foreach($feeRows as $index => $fee)
            @include('loans.products._fee_row', ['index' => $index, 'fee' => $fee])
        @endforeach
    </div><div class="text-secondary small" id="no-fees-message" @if(count($feeRows)) hidden @endif>No fees added. You can save the product without fees.</div>
    @error('fees')<div class="text-danger mt-2">{{ $message }}</div>@enderror
    @if($errors->has('fees.*'))<div class="alert alert-danger mt-3 mb-0">Check the fee fields below and correct the validation errors.</div>@endif
    </div>
</div>
<div class="d-flex gap-2 justify-content-end mb-4"><a href="{{ $editing ? route('loans.products.show', $record->id) : route('loans.products.index') }}" class="btn btn-outline-secondary">Cancel</a><button type="submit" class="btn btn-primary">{{ $editing ? 'Save Changes' : 'Create Loan Product' }}</button></div>
<template id="fee-row-template">@include('loans.products._fee_row', ['index' => '__INDEX__', 'fee' => []])</template>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const rows = document.getElementById('fee-rows');
    const template = document.getElementById('fee-row-template');
    const add = document.getElementById('add-fee');
    const message = document.getElementById('no-fees-message');
    let nextIndex = {{ count($feeRows) ? (max(array_map('intval', array_keys($feeRows))) + 1) : 0 }};
    function updateEmpty() { message.hidden = rows.children.length > 0; }
    add.addEventListener('click', function () {
        rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
        updateEmpty();
    });
    rows.addEventListener('click', function (event) {
        if (event.target.closest('.remove-fee')) {
            event.target.closest('.fee-row').remove();
            updateEmpty();
        }
    });
});
</script>
