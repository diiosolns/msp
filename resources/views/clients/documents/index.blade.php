@extends('layouts.tenant')
@section('title', 'Client Documents')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients</div>
                <h2 class="page-title">Client Documents</h2>
                <div class="text-secondary mt-1">Manage client identification and supporting documents.</div>
            </div>
            <div class="col-auto ms-auto">
                @if(app(\App\Support\TenantAccess::class)->canManage('clients.documents.create'))<a href="{{ route('clients.documents.create') }}" class="btn btn-primary">+ Upload Document</a>@endif
            </div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <div class="card mb-3"><div class="card-body">
        <form action="{{ route('clients.documents.index') }}" method="GET" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label" for="search">Search</label>
                <input class="form-control" type="search" id="search" name="search" value="{{ request('search') }}" placeholder="Document type, client name or number">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All statuses</option>
                    @foreach(['pending'=>'Pending', 'verified'=>'Verified', 'rejected'=>'Rejected', 'expired'=>'Expired'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button type="submit" class="btn btn-primary w-100">Filter</button></div>
            <div class="col-md-2"><a class="btn btn-outline-secondary w-100" href="{{ route('clients.documents.index') }}">Reset</a></div>
        </form>
    </div></div>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-vcenter table-mobile-md card-table">
                <thead><tr><th>Document</th><th>Client</th><th>Issued</th><th>Expires</th><th>File</th><th>Status</th><th class="w-1">Actions</th></tr></thead>
                <tbody>
                @forelse($records as $record)
                    @php($client = $record->client)
                    @php($clientName = $client ? (trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: ($client->business_name ?: 'Unnamed client')) : 'Unavailable')
                    <tr>
                        <td data-label="Document">
                            <a class="fw-semibold" href="{{ route('clients.documents.show', $record->id) }}">{{ \App\Support\FormOptions::documentTypeLabel($record->document_type) }}</a>
                            <div class="text-secondary small">Document #{{ $record->id }}</div>
                        </td>
                        <td data-label="Client">{{ $clientName }}<div class="text-secondary small">{{ $client?->client_number ?? '—' }}</div></td>
                        <td data-label="Issued">{{ $record->issued_at?->format('d M Y') ?? '—' }}</td>
                        <td data-label="Expires">{{ $record->expires_at?->format('d M Y') ?? '—' }}</td>
                        <td data-label="File"><span class="text-secondary small">{{ $record->mime_type ?? 'File' }}</span></td>
                        <td data-label="Status">
                            <span class="badge {{ $record->status === 'verified' ? 'bg-success-lt text-success' : ($record->status === 'pending' ? 'bg-yellow-lt text-yellow' : ($record->status === 'rejected' ? 'bg-danger-lt text-danger' : 'bg-secondary-lt text-secondary')) }}">{{ ucfirst($record->status) }}</span>
                        </td>
                        <td data-label="Actions"><div class="btn-list flex-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('clients.documents.show', $record->id) }}">View</a>
                            @if(app(\App\Support\TenantAccess::class)->canManage('clients.documents.update', ($record->client?->branch_id) === null ? null : (int) $record->client->branch_id))<a class="btn btn-sm btn-outline-secondary" href="{{ route('clients.documents.edit', $record->id) }}">Edit</a>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-5">No client documents found.</td></tr>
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
