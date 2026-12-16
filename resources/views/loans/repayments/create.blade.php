@extends('layouts.tenant')
@section('title', 'Record Loan Repayment')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="page-pretitle">Loans / Repayments</div><h2 class="page-title">New Repayment Instruction</h2></div></div>
<div class="page-body"><div class="container-xl">
    <div class="alert alert-info"><i class="ti ti-info-circle me-1"></i>This form records a <strong>pending</strong> repayment. Balances will change only after confirmed payment settlement and journal posting.</div>
    <div class="card"><form method="POST" action="{{ route('loans.repayments.store') }}" data-msp-check-url="{{ route('loans.repayments.index') }}">@csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
        <div class="card-header"><h3 class="card-title">Collection Details</h3></div>
        <div class="card-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label required" for="loan_id">Loan Account</label>
                <select class="form-select @error('loan_id') is-invalid @enderror" id="loan_id" name="loan_id" required>
                    <option value="">Select a loan</option>
                    @foreach($loans as $loan)
                    @php($client=$loan->client)
                    <option value="{{ $loan->id }}" @selected((string)old('loan_id',$selectedLoan)===(string)$loan->id)>{{ $loan->loan_number }} — {{ $client?->business_name ?: trim(($client?->first_name ?? '').' '.($client?->last_name ?? '')) }} ({{ $loan->currency_code }})</option>
                    @endforeach
                </select>@error('loan_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-hint">Only active or overdue loans are available. Up to 500 accounts are shown.</div>
            </div>
            <div class="col-md-3"><label class="form-label required" for="amount">Amount</label><input placeholder="e.g. 150000" class="form-control @error('amount') is-invalid @enderror" id="amount" name="amount" type="number" min="0.0001" step="0.0001" value="{{ old('amount') }}" required>@error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-3"><label class="form-label required" for="value_date">Value Date</label><input class="form-control @error('value_date') is-invalid @enderror" id="value_date" name="value_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('value_date', now()->toDateString()) }}" required>@error('value_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label required" for="payment_method">Payment Method</label><select class="form-select @error('payment_method') is-invalid @enderror" id="payment_method" name="payment_method" required>
                <option value="">Select payment method</option>
                @foreach(['cash'=>'Cash','bank_transfer'=>'Bank Transfer','mobile_money'=>'Mobile Money','card'=>'Card','cheque'=>'Cheque'] as $code=>$label)<option value="{{ $code }}" @selected(old('payment_method')===$code)>{{ $label }}</option>@endforeach
            </select>@error('payment_method')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div></div>
        <div class="card-footer d-flex gap-2"><button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Save Pending Repayment</button><a class="btn btn-outline-secondary" href="{{ route('loans.repayments.index') }}">Cancel</a></div>
    </form></div>
</div></div>
@endsection
