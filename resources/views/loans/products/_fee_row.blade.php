@php
    $fee = (array) $fee;
    $feeId = $fee['id'] ?? null;
@endphp
<div class="border rounded p-3 mb-3 fee-row" data-existing="{{ $feeId ? '1' : '0' }}">
    @if($feeId)<input type="hidden" name="fees[{{ $index }}][id]" value="{{ $feeId }}">@endif
    <div class="d-flex justify-content-between align-items-center mb-2"><strong>Fee <span class="fee-number">{{ is_numeric($index) ? ((int)$index + 1) : '' }}</span></strong>
        @if($feeId)<span class="text-secondary small">Existing fee · set Active to No to deactivate</span>@else<button type="button" class="btn btn-sm btn-outline-danger remove-fee">Remove</button>@endif
    </div>
    <div class="text-secondary small mb-2">@if($feeId)Fee code: <strong>{{ $fee['fee_code'] ?? '—' }}</strong>@else Fee code is generated automatically when saved.@endif</div>
    <div class="row g-3">
        <div class="col-md-8"><label class="form-label">Fee Name <span class="text-danger">*</span></label><input placeholder="e.g. Processing fee" class="form-control" name="fees[{{ $index }}][name]" maxlength="255" value="{{ $fee['name'] ?? '' }}" required></div>
        <div class="col-md-4"><label class="form-label">Calculation Method <span class="text-danger">*</span></label><select class="form-select fee-method" name="fees[{{ $index }}][calculation_method]" required>@foreach($feeMethods as $option)<option value="{{ $option }}" @selected(($fee['calculation_method'] ?? 'fixed') === $option)>{{ ucwords(str_replace('_',' ', $option)) }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Fixed Amount</label><input placeholder="e.g. 10000" class="form-control" type="number" min="0" step="0.0001" name="fees[{{ $index }}][amount]" value="{{ $fee['amount'] ?? '' }}"></div>
        <div class="col-md-3"><label class="form-label">Percentage (%)</label><input placeholder="e.g. 1.5" class="form-control" type="number" min="0" max="100" step="0.00000001" name="fees[{{ $index }}][percentage]" value="{{ $fee['percentage'] ?? '' }}"></div>
        <div class="col-md-3"><label class="form-label">Charge Event <span class="text-danger">*</span></label><select class="form-select" name="fees[{{ $index }}][charge_event]" required>@foreach($feeEvents as $option)<option value="{{ $option }}" @selected(($fee['charge_event'] ?? 'disbursement') === $option)>{{ ucfirst($option) }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">GL Account</label><select class="form-select" name="fees[{{ $index }}][gl_account_id]"><option value="">Unassigned</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected((string)($fee['gl_account_id'] ?? '') === (string)$account->id)>{{ $account->account_code }} — {{ $account->account_name }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Refundable</label><select class="form-select" name="fees[{{ $index }}][is_refundable]"><option value="0" @selected(!(bool)($fee['is_refundable'] ?? false))>No</option><option value="1" @selected((bool)($fee['is_refundable'] ?? false))>Yes</option></select></div>
        <div class="col-md-3"><label class="form-label">Active</label><select class="form-select" name="fees[{{ $index }}][active]"><option value="1" @selected((bool)($fee['active'] ?? true))>Yes</option><option value="0" @selected(!(bool)($fee['active'] ?? true))>No</option></select></div>
    </div>
</div>
