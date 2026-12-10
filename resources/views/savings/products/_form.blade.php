@csrf
@if(isset($record))@method('PUT')@endif
<div class="row g-3">
@foreach(['code'=>'Code','name'=>'Name','product_type'=>'Product type','currency_code'=>'Currency code','interest_calculation'=>'Interest calculation method','interest_posting_frequency'=>'Interest posting frequency'] as $key=>$label)
<div class="col-md-6"><label class="form-label required" for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" class="form-control @error($key) is-invalid @enderror" value="{{ old($key,$record->{$key} ?? '') }}" required maxlength="160">@error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
@endforeach
@foreach(['min_opening_balance'=>'Minimum opening balance','min_balance'=>'Minimum balance','annual_interest_rate'=>'Annual interest rate (%)','withdrawal_limit'=>'Daily withdrawal count limit (0 = unlimited)','withdrawal_fee'=>'Withdrawal fee'] as $key=>$label)
<div class="col-md-4"><label class="form-label" for="{{ $key }}">{{ $label }}</label><input type="number" step="{{ $key==='annual_interest_rate' ? '0.00000001' : ($key==='withdrawal_limit' ? '1' : '0.0001') }}" min="0" id="{{ $key }}" name="{{ $key }}" class="form-control" value="{{ old($key,$record->{$key} ?? ($key==='withdrawal_limit' ? 0 : '')) }}" @if(!in_array($key,['withdrawal_limit','withdrawal_fee'])) required @endif></div>
@endforeach
<div class="col-md-4"><label class="form-label required">Status</label><select name="status" class="form-select"><option value="active" @selected(old('status',$record->status ?? 'active')==='active')>Active</option><option value="inactive" @selected(old('status',$record->status ?? '')==='inactive')>Inactive</option></select></div>
</div>
<div class="card-footer px-0 mt-3"><button class="btn btn-primary" type="submit">Save product</button><a href="{{ route('savings.products.index') }}" class="btn btn-outline-secondary">Cancel</a></div>
