@extends('layouts.platform')
@section('title', 'Webhook Details')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Webhook Details', 'description' => 'Review subscription configuration and recent deliveries.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.alerts')
        @if(session('new_webhook_secret'))<div class="alert alert-warning"><strong>Copy the webhook signing secret now.</strong> It cannot be shown again.<div class="mt-2"><code class="user-select-all text-break">{{ session('new_webhook_secret') }}</code></div></div>@endif
        @include('platform.audit-security.partials.record-detail', ['heading' => 'Webhook #'.$record->id, 'fields' => [
            'Institution' => '#'.$record->tenant_id, 'Event Type' => (\App\Support\FormOptions::webhookEvents()[$record->event_type] ?? $record->event_type).' ('.$record->event_type.')', 'Target URL' => $record->target_url,
            'Status' => $record->active ? 'Active' : 'Disabled', 'Signing Secret' => 'Encrypted at rest; not displayed', 'Created' => $record->created_at,
        ]])
        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Retry Policy</h3></div><div class="card-body"><pre class="mb-0 text-wrap">{{ json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div></div>
        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Recent Deliveries</h3></div><div class="table-responsive"><table class="table table-vcenter table-striped card-table">
            <thead><tr><th>Event ID</th><th>Status</th><th>Attempts</th><th>Response</th><th>Delivered At</th><th class="w-1">Actions</th></tr></thead>
            <tbody>@forelse($deliveries as $delivery)<tr><td>{{ $delivery->event_id }}</td><td>{{ ucfirst($delivery->status) }}</td><td>{{ $delivery->attempts }}</td><td>{{ $delivery->last_response_code ?? '—' }}</td><td>{{ $delivery->delivered_at ?? '—' }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.webhook-deliveries.show', $delivery->id) }}">View</a></td></tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-4">No deliveries recorded.</td></tr>@endforelse</tbody>
        </table></div><div class="card-footer">{{ $deliveries->links() }}</div></div>
        <div class="btn-list"><a class="btn" href="{{ route('platform.webhooks.index') }}">Back</a><a class="btn btn-outline-primary" href="{{ route('platform.webhooks.edit', $record->id) }}">Edit</a>
            <form method="POST" action="{{ route('platform.webhooks.destroy', $record->id) }}" onsubmit="return confirm('Delete this webhook? This is blocked when deliveries exist.')">@csrf @method('DELETE')<button class="btn btn-danger">Delete</button></form>
        </div>
    </div></div>
@endsection
