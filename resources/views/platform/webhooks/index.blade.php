@extends('layouts.platform')
@section('title', 'Webhook Subscriptions')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Webhook Subscriptions', 'description' => 'Manage outgoing webhook destinations and subscriptions.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.alerts')
        <div class="card">
            <div class="card-header"><div class="w-100">
                <div class="d-flex align-items-center justify-content-between mb-2"><h3 class="card-title">Webhook Subscriptions</h3><a href="{{ route('platform.webhooks.create') }}" class="btn btn-primary">Create Webhook</a></div>
                <form method="GET" class="row g-2">
                    <div class="col-md-4"><input type="search" name="search" class="form-control" placeholder="Event type or destination" value="{{ request('search') }}"></div>
                    <div class="col-md-3">@include('platform.audit-security.partials.tenant-filter')</div>
                    <div class="col-md-2"><select name="active" class="form-select"><option value="">All statuses</option><option value="1" @selected(request('active') === '1')>Active</option><option value="0" @selected(request('active') === '0')>Disabled</option></select></div>
                    <div class="col-auto"><button class="btn btn-primary">Filter</button></div><div class="col-auto"><a href="{{ route('platform.webhooks.index') }}" class="btn">Reset</a></div>
                </form>
            </div></div>
            <div class="table-responsive"><table class="table table-vcenter table-striped card-table">
                <thead><tr><th>Institution</th><th>Event Type</th><th>Destination</th><th>Status</th><th>Created</th><th class="w-1">Actions</th></tr></thead>
                <tbody>@forelse($records as $record)
                    <tr><td>#{{ $record->tenant_id }}</td><td><strong>{{ \App\Support\FormOptions::webhookEvents()[$record->event_type] ?? $record->event_type }}</strong><div class="small text-secondary">{{ $record->event_type }}</div></td><td class="text-break">{{ $record->target_url }}</td>
                        <td><span class="badge {{ $record->active ? 'bg-success-lt' : 'bg-secondary-lt' }}">{{ $record->active ? 'Active' : 'Disabled' }}</span></td>
                        <td>{{ $record->created_at ?? '—' }}</td><td><a href="{{ route('platform.webhooks.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a></td></tr>
                @empty<tr><td colspan="6" class="text-center text-secondary py-5">No webhook subscriptions found.</td></tr>@endforelse</tbody>
            </table></div>
            @include('platform.audit-security.partials.pagination')
        </div>
    </div></div>
@endsection
