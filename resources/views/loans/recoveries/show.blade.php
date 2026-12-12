@extends('layouts.tenant')
@section('title', 'Loan Recovery')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Loan Recovery #{{ $record->id }}</h2></div><div class="col-auto ms-auto"><a href="{{ route('loans.recoveries.index') }}" class="btn btn-outline-secondary">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Record Details</h3></div><div class="card-body"><div class="row g-4"><div class="col-md-6"><div class="text-secondary small">Loan Number</div><div class="fw-semibold">{{ $record->loan->loan_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Client</div><div class="fw-semibold">{{ $record->loan->client->client_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Write-Off ID</div><div class="fw-semibold">{{ $record->write_off_id }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Recovered Amount</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->amount, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Recovered At</div><div class="fw-semibold">{{ $record->recovered_at?->format("d M Y H:i") ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Payment Transaction ID</div><div class="fw-semibold">{{ $record->payment_transaction_id ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Journal Entry ID</div><div class="fw-semibold">{{ $record->journal_entry_id ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Status</div><div class="fw-semibold">{{ $record->status ? ucfirst($record->status) : 'Legacy' }}</div></div></div></div>
@if($record->status === 'pending' && Route::has('payments.settlements.create'))<div class="card-footer"><a class="btn btn-outline-primary" href="{{ route('payments.settlements.create', ['source_type' => 'loan_recovery', 'source_id' => $record->id]) }}">Open settlement</a></div>@endif
</div>

</div></div>
@endsection
