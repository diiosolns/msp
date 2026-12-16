@extends('layouts.tenant')
@section('title','Request Loan Write-Off')
@section('content')
<div class="page-header"><div class="container-xl"><h2 class="page-title">Request Loan Write-Off</h2></div></div>
<div class="page-body"><div class="container-xl"><div class="card"><form method="POST" action="{{ route('loans.write-offs.store') }}">@csrf
<div class="card-header"><h3 class="card-title">Write-Off Request</h3></div><div class="card-body"><div class="row g-3">
@if($errors->any())<div class="col-12"><div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>@endif
<div class="col-12"><div class="alert alert-info">This creates a request only. Financial balances are not reduced until an authorized accounting posting is confirmed.</div></div>
<div class="col-md-12"><label class="form-label required">Loan Account</label><select class="form-select" name="loan_id" required><option value="">Select loan</option>@foreach($loans as $loan)<option value="{{ $loan->id }}" @selected(old('loan_id',request('loan_id'))==$loan->id)>{{ $loan->loan_number }} — {{ $loan->currency_code }} {{ \App\Support\Ui\Money::text(\App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::add($loan->principal_outstanding, $loan->interest_outstanding, $loan->fees_outstanding, $loan->penalty_outstanding)), 2) }} outstanding</option>@endforeach</select></div>
<div class="col-12"><label class="form-label required">Reason for Write-Off</label><textarea placeholder="e.g. Over 360 days overdue, collateral sold, recovery efforts exhausted" name="reason" rows="5" minlength="10" maxlength="5000" class="form-control" required>{{ old('reason') }}</textarea></div>
</div></div><div class="card-footer d-flex gap-2"><button class="btn btn-primary">Submit Request</button><a class="btn" href="{{ route('loans.write-offs.index') }}">Cancel</a></div></form></div></div></div>
@endsection
