@csrf
@if(isset($record))@method('PUT')@endif
<div class="row g-3">
@php
    $tenantId = app(\App\Support\TenantAccess::class)->id();
    $textFields = ['name' => ['Name', 'e.g. Regular Savings', 160]];
    $selectFields = [
        'product_type' => ['Product type', \App\Support\FormOptions::savingsProductTypes(), false, 'Select product type…'],
        'currency_code' => ['Currency', \App\Support\FormOptions::currencyOptions($record->currency_code ?? null, $tenantId), true, 'Select currency…'],
        'interest_calculation' => ['Interest calculation method', \App\Support\FormOptions::savingsInterestCalculations(), false, 'Select calculation method…'],
        'interest_posting_frequency' => ['Interest posting frequency', \App\Support\FormOptions::savingsPostingFrequencies(), false, 'Select posting frequency…'],
    ];
    $defaults = ['currency_code' => \Illuminate\Support\Facades\DB::table('tenant_institutions')->where('id', $tenantId)->value('currency_code'), 'interest_posting_frequency' => 'monthly'];
@endphp
<x-ui.reference-input name="code" entity="savings_product" label="Code" :current="$record->code ?? null" :editing="isset($record)" maxlength="40" />
@foreach($textFields as $key => [$label, $placeholder, $max])
<div class="col-md-6"><label class="form-label required" for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" class="form-control @error($key) is-invalid @enderror" value="{{ old($key,$record->{$key} ?? '') }}" placeholder="{{ $placeholder }}" required maxlength="{{ $max }}">@error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
@endforeach
@foreach($selectFields as $key => [$label, $options, $searchable, $placeholder])
<div class="col-md-6"><label class="form-label required" for="{{ $key }}">{{ $label }}</label><x-ui.select :name="$key" :id="$key" :options="$options" :value="old($key, $record->{$key} ?? ($defaults[$key] ?? null))" required :searchable="$searchable" :placeholder="$placeholder" />@error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
@endforeach
@php $numberPlaceholders=['min_opening_balance'=>'e.g. 10000','min_balance'=>'e.g. 5000','annual_interest_rate'=>'e.g. 3','withdrawal_limit'=>'e.g. 3 (0 = unlimited)','withdrawal_fee'=>'e.g. 1000']; @endphp
@foreach(['min_opening_balance'=>'Minimum opening balance','min_balance'=>'Minimum balance','annual_interest_rate'=>'Annual interest rate (%)','withdrawal_limit'=>'Daily withdrawal count limit (0 = unlimited)','withdrawal_fee'=>'Withdrawal fee'] as $key=>$label)
<div class="col-md-4"><label class="form-label" for="{{ $key }}">{{ $label }}</label><input type="number" step="{{ $key==='annual_interest_rate' ? '0.00000001' : ($key==='withdrawal_limit' ? '1' : '0.0001') }}" min="0" id="{{ $key }}" name="{{ $key }}" class="form-control" placeholder="{{ $numberPlaceholders[$key] }}" value="{{ old($key,$record->{$key} ?? ($key==='withdrawal_limit' ? 0 : '')) }}" @if(!in_array($key,['withdrawal_limit','withdrawal_fee'])) required @endif></div>
@endforeach
<div class="col-md-4"><label class="form-label required">Status</label><select name="status" class="form-select"><option value="active" @selected(old('status',$record->status ?? 'active')==='active')>Active</option><option value="inactive" @selected(old('status',$record->status ?? '')==='inactive')>Inactive</option></select></div>
</div>
<div class="card-footer px-0 mt-3"><button class="btn btn-primary" type="submit">Save product</button><a href="{{ route('savings.products.index') }}" class="btn btn-outline-secondary">Cancel</a></div>
