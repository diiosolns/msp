@extends('layouts.tenant')
@section('title', 'Loan Applications')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Microfinance Management / Loans</div><h2 class="page-title">Loan Applications</h2><div class="text-secondary mt-1">Track requests, borrowers, products and application status.</div></div>
    <div class="col-auto ms-auto"><a href="{{ route('loans.applications.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i> New Application</a></div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <div class="card mb-3"><div class="card-body"><form action="{{ route('loans.applications.index') }}" method="GET" class="row g-2 align-items-end">
        <div class="col-md-5"><label class="form-label">Search</label><input name="search" value="{{ request('search') }}" class="form-control" placeholder="Application number, client, purpose"></div>
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucwords(str_replace('_', ' ', $status)) }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string) request('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill">Filter</button><a class="btn btn-outline-secondary" href="{{ route('loans.applications.index') }}">Reset</a></div>
    </form></div></div>
    <div class="card"><div class="table-responsive"><table class="table table-vcenter card-table table-hover">
        <thead><tr><th>Application</th><th>Client</th><th>Product</th><th>Branch</th><th class="text-end">Requested</th><th>Status</th><th>Created</th><th class="text-end">Actions</th></tr></thead>
        <tbody>@forelse($records as $record)
            <tr><td><a href="{{ route('loans.applications.show', $record->id) }}" class="fw-semibold">{{ $record->application_number }}</a></td>
            <td>{{ $record->client?->business_name ?: trim(($record->client?->first_name ?? '') . ' ' . ($record->client?->last_name ?? '')) }}<div class="text-secondary small">{{ $record->client?->client_number }}</div></td>
            <td>{{ $record->loanProduct?->name ?? '—' }}</td><td>{{ $record->branch?->name ?? '—' }}</td>
            <td class="text-end text-nowrap">{{ $record->loanProduct?->currency_code }} {{ \App\Support\Ui\Money::text($record->requested_amount, 2) }}</td>
            <td><span class="badge bg-blue-lt">{{ ucwords(str_replace('_', ' ', $record->status)) }}</span></td>
            <td class="text-secondary text-nowrap">{{ $record->created_at?->format('d M Y') }}</td>
            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.applications.show', $record->id) }}">View</a> @if(in_array($record->status, ['draft', 'returned'], true))<a class="btn btn-sm btn-outline-secondary" href="{{ route('loans.applications.edit', $record->id) }}">Edit</a>@endif</td></tr>
        @empty<tr><td colspan="8" class="text-center text-secondary py-5">No loan applications found.</td></tr>@endforelse</tbody>
    </table></div><div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2"><span class="text-secondary small">{{ $records->total() }} application(s)</span>{{ $records->links() }}</div></div>
</div></div>
@endsection
