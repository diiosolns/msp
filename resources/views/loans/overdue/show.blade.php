@extends('layouts.tenant')
@section('title', 'Overdue Loan')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Overdue Loan #{{ $record->id }}</h2></div><div class="col-auto ms-auto d-flex gap-2">
@if(app(\App\Support\TenantAccess::class)->canManage('loans.collections.manage', (int) $record->branch_id))<form method="POST" action="{{ route('loans.overdue.refresh-one', $record->id) }}">@csrf<button class="btn btn-outline-primary">Recompute days past due</button></form>@endif
@if(app(\App\Support\TenantAccess::class)->canManage('loans.penalties.assess', (int) $record->branch_id))<form method="POST" action="{{ route('loans.penalties.assess', $record->id) }}" onsubmit="return confirm('Assess the product late-payment penalty on late installments?');">@csrf<button class="btn btn-outline-warning">Assess penalties</button></form>@endif
<a href="{{ route('loans.overdue.index') }}" class="btn btn-outline-secondary">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Record Details</h3></div><div class="card-body"><div class="row g-4"><div class="col-md-6"><div class="text-secondary small">Loan Number</div><div class="fw-semibold">{{ $record->loan_number }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Client</div><div class="fw-semibold">{{ $record->client->client_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Branch</div><div class="fw-semibold">{{ $record->branch->name ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Days Past Due</div><div class="fw-semibold">{{ $record->days_past_due }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Principal Outstanding</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->principal_outstanding, 2) }} {{ $record->currency_code }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Interest Outstanding</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->interest_outstanding, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Fees Outstanding</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->fees_outstanding, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Penalty Outstanding</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->penalty_outstanding, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Status</div><div class="fw-semibold">{{ ucfirst($record->status) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Maturity</div><div class="fw-semibold">{{ $record->maturity_date?->format("d M Y") ?? "—" }}</div></div></div></div></div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Repayment Installments</h3></div><div class="table-responsive"><table class="table card-table table-vcenter"><thead><tr><th>#</th><th>Due</th><th>Total Due</th><th>Paid</th><th>Remaining</th><th>Status</th></tr></thead><tbody>
@forelse($record->loanSchedules as $item)
@php($due=\App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::add($item->principal_due, $item->interest_due, $item->fees_due, $item->penalty_due)))
@php($paid=\App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::add($item->principal_paid, $item->interest_paid, $item->fees_paid, $item->penalty_paid)))
<tr><td>{{ $item->installment_number }}</td><td>{{ $item->due_date?->format('d M Y') }}</td><td>{{ \App\Support\Ui\Money::text($due, 2) }}</td><td>{{ \App\Support\Ui\Money::text($paid, 2) }}</td><td>{{ \App\Support\Ui\Money::text(\App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::max('0', \App\Support\Money\Decimal::sub($due, $paid))), 2) }}</td><td>{{ ucfirst($item->status) }}</td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary">No installments.</td></tr>@endforelse
</tbody></table></div></div>
</div></div>
@endsection
