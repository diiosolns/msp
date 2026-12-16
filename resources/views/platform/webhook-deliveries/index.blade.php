@extends('layouts.platform')
@section('title', 'Webhook Deliveries')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Webhook Deliveries', 'description' => 'Inspect outgoing webhook delivery attempts and outcomes.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        <div class="card"><div class="card-header"><div class="w-100"><h3 class="card-title mb-2">Delivery History</h3>
            <form method="GET" class="row g-2"><div class="col-md-3">@include('platform.audit-security.partials.tenant-filter')</div>
                <div class="col-md-3"><input name="event_id" value="{{ request('event_id') }}" class="form-control" placeholder="Event UUID"></div>
                <div class="col-md-2"><x-ui.select name="status" id="filter-status" :options="$statusOptions ?? []" :value="request('status')" placeholder="All statuses" /></div>
                <div class="col-auto"><button class="btn btn-primary">Filter</button></div><div class="col-auto"><a href="{{ route('platform.webhook-deliveries.index') }}" class="btn">Reset</a></div>
            </form>
        </div></div>
        <div class="table-responsive"><table class="table table-vcenter table-striped card-table">
            <thead><tr><th>Event</th><th>Tenant</th><th>Subscription</th><th>Status</th><th>Attempts</th><th>HTTP</th><th>Next Attempt</th><th class="w-1">Actions</th></tr></thead>
            <tbody>@forelse($records as $record)
                <tr><td>{{ $record->event_id }}</td><td>#{{ $record->tenant_id }}</td><td>#{{ $record->subscription_id }}</td>
                    <td><span class="badge {{ $record->status === 'delivered' ? 'bg-success-lt' : ($record->status === 'failed' ? 'bg-danger-lt' : 'bg-warning-lt') }}">{{ ucfirst($record->status) }}</span></td>
                    <td>{{ $record->attempts }}</td><td>{{ $record->last_response_code ?? '—' }}</td><td>{{ $record->next_attempt_at ?? '—' }}</td>
                    <td><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.webhook-deliveries.show', $record->id) }}">View</a></td></tr>
            @empty<tr><td colspan="8" class="text-center text-secondary py-5">No delivery records found.</td></tr>@endforelse</tbody>
        </table></div>@include('platform.audit-security.partials.pagination')</div>
        <p class="text-secondary small mt-3">Delivery payloads are intentionally hidden from the administration interface.</p>
    </div></div>
@endsection
