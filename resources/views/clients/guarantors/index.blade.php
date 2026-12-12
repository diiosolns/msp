@extends('layouts.tenant')
@section('title', 'Client Guarantors')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Guarantors</div>
                <h2 class="page-title">Client Guarantors</h2>
                <div class="text-secondary mt-1">Manage guarantor records for clients within your institution.</div>
            </div>
            <div class="col-auto ms-auto d-print-none">@if(app(\App\Support\TenantAccess::class)->canManage('clients.guarantors.create'))<a href="{{ route('clients.guarantors.create') }}" class="btn btn-primary">+ New Guarantor</a>@endif</div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger"><strong>Please correct the following errors.</strong>
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
<div class="card">
    <div class="card-header"><h3 class="card-title">Registered Guarantors</h3></div>
    <div class="card-body border-bottom py-3">
        <form method="GET" action="{{ route('clients.guarantors.index') }}" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label" for="search">Search</label>
                <input id="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Name, phone, relationship or client number">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('clients.guarantors.index') }}" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter table-mobile-md card-table">
            <thead><tr><th>Guarantor</th><th>Phone</th><th>Associated Client</th><th>Relationship</th><th>Status</th><th>Monthly Income</th><th class="w-1">Actions</th></tr></thead>
            <tbody>
                @forelse($records as $record)
                    <tr>
                        <td data-label="Guarantor"><a href="{{ route('clients.guarantors.show', $record->id) }}" class="fw-semibold">{{ $record->full_name }}</a><div class="text-secondary small">#{{ $record->id }}</div></td>
                        <td data-label="Phone">{{ $record->phone }}</td>
                        <td data-label="Client">
                            @if($record->client)
                                @php($clientName = trim(implode(' ', array_filter([$record->client->first_name, $record->client->middle_name, $record->client->last_name]))) ?: $record->client->business_name ?: 'Unnamed client')
                                <div>{{ $clientName }}</div><div class="text-secondary small">{{ $record->client->client_number }}</div>
                            @else<span class="text-secondary">Not assigned</span>@endif
                        </td>
                        <td data-label="Relationship">{{ $record->relationship ?: '—' }}</td>
                        <td data-label="Status"><span class="badge {{ $record->status === 'active' ? 'bg-success-lt text-success' : 'bg-secondary-lt text-secondary' }}">{{ ucfirst($record->status) }}</span></td>
                        <td data-label="Monthly Income">{{ $record->monthly_income !== null ? 'TZS '.\App\Support\Ui\Money::text($record->monthly_income, 2) : '—' }}</td>
                        <td data-label="Actions"><div class="btn-list flex-nowrap">
                            <a href="{{ route('clients.guarantors.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a>
                            @if(app(\App\Support\TenantAccess::class)->canManage('clients.guarantors.update', ($record->client?->branch_id) === null ? null : (int) $record->client->branch_id))<a href="{{ route('clients.guarantors.edit', $record->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-5">No guarantors found. @if(app(\App\Support\TenantAccess::class)->canManage('clients.guarantors.create'))<a href="{{ route('clients.guarantors.create') }}">Register a guarantor</a>@endif.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div class="text-secondary small">{{ $records->total() }} guarantor(s)</div>
        <div>{{ $records->links() }}</div>
    </div>
</div>
</div></div>
@endsection
