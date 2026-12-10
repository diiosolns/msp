@extends('layouts.tenant')
@section('title', 'Loan Penalty')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Loan Penalty #{{ $record->id }}</h2></div><div class="col-auto ms-auto"><a href="{{ route('loans.penalties.index') }}" class="btn btn-outline-secondary">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Record Details</h3></div><div class="card-body"><div class="row g-4"><div class="col-md-6"><div class="text-secondary small">Loan Number</div><div class="fw-semibold">{{ $record->loan->loan_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Rule Code</div><div class="fw-semibold">{{ $record->rule_code }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Installment ID</div><div class="fw-semibold">{{ $record->schedule_id ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Assessed Amount</div><div class="fw-semibold">{{ number_format((float)$record->assessed_amount,2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Waived Amount</div><div class="fw-semibold">{{ number_format((float)$record->waived_amount,2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Paid Amount</div><div class="fw-semibold">{{ number_format((float)$record->paid_amount,2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Outstanding</div><div class="fw-semibold">{{ number_format(max(0,(float)$record->assessed_amount-(float)$record->waived_amount-(float)$record->paid_amount),2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Status</div><div class="fw-semibold">{{ ucfirst($record->status) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Assessed At</div><div class="fw-semibold">{{ $record->assessed_at?->format("d M Y H:i") ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Waived By</div><div class="fw-semibold">{{ $record->waivedBy->email ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Waiver Reason</div><div class="fw-semibold">{{ $record->waiver_reason ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Journal Entry ID</div><div class="fw-semibold">{{ $record->journal_entry_id ?? "—" }}</div></div></div></div></div>

</div></div>
@endsection
