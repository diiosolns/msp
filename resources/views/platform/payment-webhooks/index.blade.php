@extends('layouts.platform')
@section('title', 'Payment Webhook Events')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Payment Webhook Events', 'description' => 'Monitor inbound payment provider events and signature verification.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        <div class="card"><div class="card-header"><div class="w-100"><h3 class="card-title mb-2">Inbound Payment Events</h3>
            <form method="GET" class="row g-2"><div class="col-md-3"><input name="search" type="search" value="{{ request('search') }}" class="form-control" placeholder="Provider or event reference"></div>
                <div class="col-md-3">@include('platform.audit-security.partials.tenant-filter')</div>
                <div class="col-md-2"><x-ui.select name="status" id="filter-status" :options="['pending' => 'Pending', 'processed' => 'Processed', 'failed' => 'Failed']" :value="request('status')" placeholder="All processing statuses" /></div>
                <div class="col-auto"><button class="btn btn-primary">Filter</button></div><div class="col-auto"><a href="{{ route('platform.payment-webhook-events.index') }}" class="btn">Reset</a></div>
            </form>
        </div></div>
        <div class="table-responsive"><table class="table table-vcenter table-striped card-table">
            <thead><tr><th>Received</th><th>Tenant</th><th>Provider</th><th>Event</th><th>Signature</th><th>Processing</th><th class="w-1">Actions</th></tr></thead>
            <tbody>@forelse($records as $record)
                <tr><td>{{ $record->received_at }}</td><td>#{{ $record->tenant_id }}</td><td>{{ $record->provider }}</td>
                    <td>{{ $record->event_type }}<div class="text-secondary small">{{ $record->provider_event_id }}</div></td>
                    <td><span class="badge {{ $record->signature_valid ? 'bg-success-lt' : 'bg-danger-lt' }}">{{ $record->signature_valid ? 'Valid' : 'Invalid' }}</span></td>
                    <td>{{ ucfirst($record->processing_status) }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.payment-webhook-events.show', $record->id) }}">View</a></td></tr>
            @empty<tr><td colspan="7" class="text-center text-secondary py-5">No payment webhook events found.</td></tr>@endforelse</tbody>
        </table></div>@include('platform.audit-security.partials.pagination')</div>
        <p class="text-secondary small mt-3">Inbound payloads and potentially sensitive failure reasons are not exposed on this page.</p>
    </div></div>
@endsection
