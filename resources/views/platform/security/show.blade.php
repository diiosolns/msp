@extends('layouts.platform')
@section('title', 'Security Event Details')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Security Event Details'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.record-detail', ['heading' => 'Security Event #'.$record->id, 'fields' => [
            'Tenant' => '#'.$record->tenant_id, 'User ID' => $record->user_id, 'Event Type' => $record->event_type,
            'Severity' => ucfirst($record->severity), 'IP Address' => $record->ip_address, 'Occurred At' => $record->occurred_at,
        ]])
        <div class="card"><div class="card-header"><h3 class="card-title">Event Details (redacted)</h3></div>
            <div class="card-body"><pre class="mb-0 text-wrap">{{ json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div></div>
        <a href="{{ route('platform.security.index') }}" class="btn mt-3">Back to Security Events</a>
    </div></div>
@endsection
