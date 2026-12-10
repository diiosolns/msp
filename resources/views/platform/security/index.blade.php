@extends('layouts.platform')
@section('title', 'Security Events')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Security Events', 'description' => 'Monitor security alerts and investigation records across institutions.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        <div class="card">
            <div class="card-header"><div class="w-100">
                <h3 class="card-title mb-2">Security Event Log</h3>
                <form method="GET" class="row g-2">
                    <div class="col-lg-3"><input name="search" type="search" class="form-control" value="{{ request('search') }}" placeholder="Event type or IP address"></div>
                    <div class="col-lg-2">@include('platform.audit-security.partials.tenant-filter')</div>
                    <div class="col-lg-2"><select name="severity" class="form-select"><option value="">All severities</option>@foreach($severities as $severity)<option value="{{ $severity }}" @selected(request('severity') === $severity)>{{ ucfirst($severity) }}</option>@endforeach</select></div>
                    <div class="col-lg-2"><input type="date" name="from" class="form-control" value="{{ request('from') }}" title="From date"></div>
                    <div class="col-lg-2"><input type="date" name="to" class="form-control" value="{{ request('to') }}" title="To date"></div>
                    <div class="col-auto"><button class="btn btn-primary">Filter</button></div>
                    <div class="col-auto"><a href="{{ route('platform.security.index') }}" class="btn">Reset</a></div>
                </form>
            </div></div>
            <div class="table-responsive"><table class="table table-vcenter table-striped card-table">
                <thead><tr><th>Date / Time</th><th>Tenant</th><th>User</th><th>Event Type</th><th>Severity</th><th>IP Address</th><th class="w-1">Actions</th></tr></thead>
                <tbody>@forelse($records as $record)
                    <tr><td>{{ $record->occurred_at }}</td><td>#{{ $record->tenant_id }}</td><td>{{ $record->user_id ?? '—' }}</td><td>{{ $record->event_type }}</td>
                        <td><span class="badge {{ in_array(strtolower($record->severity), ['critical', 'high', 'error']) ? 'bg-danger-lt' : (strtolower($record->severity) === 'warning' ? 'bg-warning-lt' : 'bg-blue-lt') }}">{{ ucfirst($record->severity) }}</span></td>
                        <td>{{ $record->ip_address ?? '—' }}</td><td><a href="{{ route('platform.security.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a></td></tr>
                @empty<tr><td colspan="7" class="text-center text-secondary py-5">No security events found.</td></tr>@endforelse</tbody>
            </table></div>
            @include('platform.audit-security.partials.pagination')
        </div>
    </div></div>
@endsection
