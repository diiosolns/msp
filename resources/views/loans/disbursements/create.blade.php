@extends('layouts.tenant')
@section('title', 'New Disbursement Instruction')
@section('content')
<div class="page-body"><div class="container-xl">
    <div class="row align-items-center mb-3"><div class="col"><div class="page-pretitle">Loans / Disbursements</div><h2 class="page-title">New Disbursement Instruction</h2></div></div>
    <div class="row"><div class="col-lg-8">
        <div class="alert alert-warning">This form creates a <strong>pending instruction only</strong>. It does not send money, mark the loan as disbursed or post accounting entries.</div>
        @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('loans.disbursements.store') }}" class="card" data-msp-check-url="{{ route('loans.disbursements.index') }}">
            @csrf
            <div class="card-header"><h3 class="card-title">Payment instruction</h3></div>
            <div class="card-body"><div class="row g-3">
                <div class="col-12"><label for="loan_id" class="form-label required">Approved loan account</label>
                    <select id="loan_id" name="loan_id" required class="form-select @error('loan_id') is-invalid @enderror">
                        <option value="">Select a loan awaiting disbursement</option>
                        @foreach($loans as $loan)
                            <option value="{{ $loan->id }}" @selected((string)old('loan_id',request('loan_id')) === (string)$loan->id)>
                                {{ $loan->loan_number }} — {{ $loan->client?->business_name ?: trim(($loan->client?->first_name ?? '').' '.($loan->client?->last_name ?? '')) }} — {{ $loan->currency_code }} {{ \App\Support\Ui\Money::text($loan->principal_amount, 2) }}
                            </option>
                        @endforeach
                    </select>@error('loan_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-hint">The amount and currency are taken from the approved loan account.</div>
                </div>
                <div class="col-md-6"><label for="payment_method" class="form-label required">Payment method</label>
                    <select id="payment_method" name="payment_method" class="form-select @error('payment_method') is-invalid @enderror" required>
                        <option value="">Select method</option>
                        @foreach(['bank_transfer'=>'Bank transfer','mobile_money'=>'Mobile money','cash'=>'Cash','internal_transfer'=>'Internal transfer'] as $key=>$label)
                            <option value="{{ $key }}" @selected(old('payment_method') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>@error('payment_method')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6"><label for="destination_reference" class="form-label">Destination reference</label>
                    <input id="destination_reference" name="destination_reference" value="{{ old('destination_reference') }}" maxlength="255" class="form-control @error('destination_reference') is-invalid @enderror" placeholder="Account, wallet or approved payout reference">
                    @error('destination_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div></div>
            <div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('loans.disbursements.index') }}" class="btn btn-outline-secondary">Cancel</a><button class="btn btn-primary" type="submit">Create pending instruction</button></div>
        </form>
    </div></div>
</div></div>
@endsection
