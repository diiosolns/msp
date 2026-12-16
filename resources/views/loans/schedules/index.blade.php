@extends('layouts.tenant')
@section('title', 'Repayment Schedules')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Loans / Repayment Management</div><h2 class="page-title">Repayment Schedules</h2>
        <div class="text-secondary mt-1">Monitor installment due dates, amounts and repayment progress.</div></div>
    <div class="col-auto ms-auto d-print-none">
        @if(Route::has('loans.accounts.index'))<a class="btn btn-outline-primary" href="{{ route('loans.accounts.index') }}"><i class="ti ti-wallet me-1"></i>Loan Accounts</a>@endif
        @if(Route::has('loans.reschedules.index'))<a class="btn btn-primary" href="{{ route('loans.reschedules.index') }}"><i class="ti ti-calendar-repeat me-1"></i>Reschedules</a>@endif
    </div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="row row-cards mb-3">
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Matching installments</div><div class="h1 mb-0">{{ number_format($summary['installments']) }}</div></div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Principal due (all currencies)</div><div class="h2 mb-0">{{ \App\Support\Ui\Money::text($summary['principal_due'], 2) }}</div><div class="text-secondary small">Filter to a single loan for meaningful totals</div></div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Interest due (all currencies)</div><div class="h2 mb-0">{{ \App\Support\Ui\Money::text($summary['interest_due'], 2) }}</div><div class="text-secondary small">Not a receivable ledger balance</div></div></div></div>
    </div>
    <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('loans.schedules.index') }}" class="row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label" for="search">Loan number or product</label><input class="form-control" id="search" name="search" value="{{ request('search') }}" maxlength="150" placeholder="e.g. LN-2026-0012"></div>
        <div class="col-md-2"><label class="form-label" for="loan_id">Loan</label><x-ui.select name="loan_id" id="loan_id" :options="$loanOptions ?? []" :value="request('loan_id')" placeholder="All loans" searchable /></div>
        <div class="col-md-2"><label class="form-label" for="status">Status</label><select class="form-select" name="status" id="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" for="due_from">Due from</label><input class="form-control" type="date" id="due_from" name="due_from" value="{{ request('due_from') }}"></div>
        <div class="col-md-2"><label class="form-label" for="due_to">Due to</label><input class="form-control" type="date" id="due_to" name="due_to" value="{{ request('due_to') }}"></div>
        <div class="col-md-1"><button class="btn btn-primary w-100" type="submit">Filter</button></div>
        <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="overdue_only" value="1" @checked(request('overdue_only') === '1')><span class="form-check-label">Past due, not fully paid</span></label></div>
    </form></div></div>
    <div class="card"><div class="table-responsive"><table class="table table-vcenter card-table table-hover">
        <thead><tr><th>Loan</th><th>Installment</th><th>Due date</th><th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Other dues</th><th>Status</th><th class="text-end">Action</th></tr></thead>
        <tbody>@forelse($records as $record)<tr>
            <td><div class="fw-semibold">{{ $record->loan_number }}</div><div class="text-secondary small">{{ $record->product_name ?? '—' }}</div></td>
            <td>#{{ $record->installment_number }}</td><td>{{ $record->due_date }}</td>
            <td class="text-end">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->principal_due, 2) }}</td>
            <td class="text-end">{{ \App\Support\Ui\Money::text($record->interest_due, 2) }}</td>
            <td class="text-end">{{ \App\Support\Ui\Money::text(\App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::add($record->fees_due, $record->penalty_due)), 2) }}</td>
            <td><span class="badge {{ $record->status === 'paid' ? 'bg-green-lt' : 'bg-azure-lt' }}">{{ ucfirst(str_replace('_', ' ', $record->status)) }}</span></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.schedules.show', $record->id) }}">View</a></td>
        </tr>@empty<tr><td colspan="8" class="text-center text-secondary py-5">No installments found.</td></tr>@endforelse</tbody>
    </table></div><div class="card-footer">{{ $records->links() }}</div></div>
</div></div>
@endsection
