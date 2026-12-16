@extends('layouts.tenant')
@section('title', 'Loan Reschedules')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2"><div class="col">
    <div class="page-pretitle">Loans / Portfolio Management</div><h2 class="page-title">Loan Rescheduling</h2>
    <div class="text-secondary mt-1">Track rescheduling requests, approval decisions and effective changes.</div>
</div><div class="col-auto ms-auto">@if(Route::has('loans.reschedules.create'))<a href="{{ route('loans.reschedules.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Request reschedule</a>@endif
@if(Route::has('loans.schedules.index'))<a href="{{ route('loans.schedules.index') }}" class="btn btn-outline-primary">Repayment schedules</a>@endif</div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <div class="row row-cards mb-3">
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Matching requests</div><div class="h1 mb-0">{{ number_format($summary['total']) }}</div></div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Pending review</div><div class="h1 mb-0">{{ number_format($summary['pending']) }}</div></div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Effective reschedules</div><div class="h1 mb-0">{{ number_format($summary['effective']) }}</div></div></div></div>
    </div>
    <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('loans.reschedules.index') }}" class="row g-2 align-items-end">
        <div class="col-md-5"><label class="form-label">Search loan number or reason</label><input class="form-control" name="search" value="{{ request('search') }}" maxlength="150"></div>
        <div class="col-md-3"><label class="form-label">Loan</label><x-ui.select name="loan_id" id="filter-loan" :options="$loanOptions ?? []" :value="request('loan_id')" placeholder="All loans" searchable /></div>
        <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div>
    </form></div></div>
    <div class="card"><div class="table-responsive"><table class="table table-vcenter card-table table-hover"><thead><tr><th>Loan</th><th>Reason</th><th>Old maturity</th><th>New maturity</th><th>Status</th><th>Requested</th><th class="text-end">Action</th></tr></thead><tbody>
    @forelse($records as $record)<tr><td><div class="fw-semibold">{{ $record->loan_number }}</div><div class="text-secondary small">Request #{{ $record->id }}</div></td>
        <td>{{ \Illuminate\Support\Str::limit($record->reason, 75) }}</td><td>{{ $record->old_maturity_date ?? '—' }}</td><td>{{ $record->new_maturity_date }}</td>
        <td><span class="badge {{ $record->status === 'effective' ? 'bg-green-lt' : ($record->status === 'rejected' ? 'bg-red-lt' : 'bg-yellow-lt') }}">{{ ucfirst($record->status) }}</span></td>
        <td>{{ $record->created_at }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.reschedules.show', $record->id) }}">View</a></td>
    </tr>@empty<tr><td colspan="7" class="text-center text-secondary py-5">No rescheduling requests found.</td></tr>@endforelse
    </tbody></table></div><div class="card-footer">{{ $records->links() }}</div></div>
</div></div>
@endsection
