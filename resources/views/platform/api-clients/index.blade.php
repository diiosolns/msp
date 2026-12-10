@extends('layouts.platform')
@section('title', 'API Clients')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'API Clients', 'description' => 'Manage API credentials and access permissions across institutions.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.alerts')
        <div class="card">
            <div class="card-header"><div class="w-100">
                <div class="d-flex align-items-center justify-content-between mb-2"><h3 class="card-title">Registered API Clients</h3><a href="{{ route('platform.api-clients.create') }}" class="btn btn-primary">Create API Client</a></div>
                <form method="GET" class="row g-2">
                    <div class="col-md-4"><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search client name or key"></div>
                    <div class="col-md-3">@include('platform.audit-security.partials.tenant-filter')</div>
                    <div class="col-md-2"><select name="status" class="form-select"><option value="">All statuses</option>@foreach(['active', 'expired', 'revoked'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
                    <div class="col-auto"><button class="btn btn-primary">Filter</button></div><div class="col-auto"><a href="{{ route('platform.api-clients.index') }}" class="btn">Reset</a></div>
                </form>
            </div></div>
            <div class="table-responsive"><table class="table table-vcenter table-striped card-table">
                <thead><tr><th>Client</th><th>Institution</th><th>Client Key</th><th>Status</th><th>Expires At</th><th class="w-1">Actions</th></tr></thead>
                <tbody>@forelse($records as $record)
                    @php($status = $record->revoked_at ? 'revoked' : ($record->expires_at && $record->expires_at <= now()->toDateTimeString() ? 'expired' : 'active'))
                    <tr><td><strong>{{ $record->name }}</strong></td><td>#{{ $record->tenant_id }}</td><td><code>{{ $record->client_key }}</code></td>
                        <td><span class="badge {{ $status === 'active' ? 'bg-success-lt' : 'bg-danger-lt' }}">{{ ucfirst($status) }}</span></td>
                        <td>{{ $record->expires_at ?? 'Never' }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.api-clients.show', $record->id) }}">View</a></td></tr>
                @empty<tr><td colspan="6" class="text-center text-secondary py-5">No API clients match your filters.</td></tr>@endforelse</tbody>
            </table></div>
            @include('platform.audit-security.partials.pagination')
        </div>
    </div></div>
@endsection
