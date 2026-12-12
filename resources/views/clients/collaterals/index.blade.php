@extends('layouts.tenant')
@section('title', 'Client Collaterals')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients</div>
                <h2 class="page-title">Client Collaterals</h2>
                <div class="text-secondary mt-1">Manage pledged assets and ownership documentation.</div>
            </div>
            <div class="col-auto ms-auto">@if(app(\App\Support\TenantAccess::class)->canManage('clients.collaterals.create'))<a href="{{ route('clients.collaterals.create') }}" class="btn btn-primary">+ Register Collateral</a>@endif</div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('clients.collaterals.index') }}" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label for="search" class="form-label">Search</label>
                    <input type="search" name="search" id="search" value="{{ request('search') }}" class="form-control" placeholder="Asset type, description or client name/number">
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select name="status" id="status" class="form-select">
                        <option value="">All statuses</option>
                        @foreach(['active'=>'Active','inactive'=>'Inactive','released'=>'Released'] as $value=>$label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Filter</button></div>
                <div class="col-md-2"><a href="{{ route('clients.collaterals.index') }}" class="btn btn-outline-secondary w-100">Reset</a></div>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-vcenter table-mobile-md card-table">
                <thead><tr><th>Collateral</th><th>Client</th><th>Estimated Value</th><th>Valuation Date</th><th>Status</th><th class="w-1">Actions</th></tr></thead>
                <tbody>
                @forelse($records as $record)
                    @php($client = $record->client)
                    @php($clientName = $client ? (trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: ($client->business_name ?: 'Unnamed client')) : 'Not available')
                    <tr>
                        <td data-label="Collateral"><a class="fw-semibold" href="{{ route('clients.collaterals.show', $record->id) }}">{{ $record->collateral_type }}</a><div class="text-secondary small">#{{ $record->id }} · {{ \Illuminate\Support\Str::limit($record->description, 60) }}</div></td>
                        <td data-label="Client">{{ $clientName }}<div class="text-secondary small">{{ $client?->client_number ?? '—' }}</div></td>
                        <td data-label="Estimated Value" class="text-nowrap">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->estimated_value, 2) }}</td>
                        <td data-label="Valuation Date">{{ $record->valuation_date?->format('d M Y') ?? '—' }}</td>
                        <td data-label="Status"><span class="badge {{ $record->status === 'active' ? 'bg-success-lt text-success' : ($record->status === 'released' ? 'bg-blue-lt text-blue' : 'bg-secondary-lt text-secondary') }}">{{ ucfirst($record->status) }}</span></td>
                        <td data-label="Actions"><div class="btn-list flex-nowrap">
                            <a href="{{ route('clients.collaterals.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a>
                            @if(app(\App\Support\TenantAccess::class)->canManage('clients.collaterals.update', ($record->client?->branch_id) === null ? null : (int) $record->client->branch_id))<a href="{{ route('clients.collaterals.edit', $record->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-5">No collaterals found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($records->hasPages())
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="text-secondary small">Showing {{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }}</span>
                {{ $records->links() }}
            </div>
        @endif
    </div>
</div></div>
@endsection
