@extends('layouts.platform')
@section('title', 'Activity Logs')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Activity Logs', 'description' => 'Read-only audit trail of actions across institutions.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.alerts')
        <div class="card">
            <div class="card-header"><div class="w-100">
                <h3 class="card-title mb-2">Recorded Activities</h3>
                <form method="GET" class="row g-2">
                    <div class="col-lg-3"><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Action, entity or correlation ID"></div>
                    <div class="col-lg-2">@include('platform.audit-security.partials.tenant-filter')</div>
                    <div class="col-lg-2"><select name="action" class="form-select"><option value="">All actions</option>@foreach($actions as $action)<option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>@endforeach</select></div>
                    <div class="col-lg-2"><input type="date" name="from" value="{{ request('from') }}" class="form-control" title="From date"></div>
                    <div class="col-lg-2"><input type="date" name="to" value="{{ request('to') }}" class="form-control" title="To date"></div>
                    <div class="col-auto"><button class="btn btn-primary">Filter</button></div>
                    <div class="col-auto"><a href="{{ route('platform.audit.index') }}" class="btn">Reset</a></div>
                </form>
            </div></div>
            <div class="table-responsive"><table class="table table-vcenter table-striped card-table">
                <thead><tr><th>Date / Time</th><th>Tenant</th><th>Actor</th><th>Action</th><th>Entity</th><th>IP</th><th class="w-1">Actions</th></tr></thead>
                <tbody>@forelse($records as $record)
                    <tr>
                        <td>{{ $record->occurred_at }}</td><td>#{{ $record->tenant_id }}</td><td>{{ $record->actor_user_id ?? 'System' }}</td>
                        <td><span class="badge bg-blue-lt">{{ $record->action }}</span></td>
                        <td>{{ $record->entity_type }} #{{ $record->entity_id ?? '—' }}</td><td>{{ $record->ip_address ?? '—' }}</td>
                        <td><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.audit.show', $record->id) }}">View</a></td>
                    </tr>
                @empty<tr><td colspan="7" class="text-center text-secondary py-5">No audit records match the selected filters.</td></tr>@endforelse</tbody>
            </table></div>
            @include('platform.audit-security.partials.pagination')
        </div>
        <p class="text-secondary small mt-3">Audit history is read-only. Sensitive JSON fields are redacted in the detail view.</p>
    </div></div>
@endsection
