@extends('layouts.platform')
@section('title', 'Activity Details')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Activity Details', 'description' => 'Review an immutable audit entry.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.record-detail', ['heading' => 'Audit Entry #'.$record->id, 'fields' => [
            'Tenant' => '#'.$record->tenant_id, 'Actor User ID' => $record->actor_user_id, 'Action' => $record->action,
            'Entity' => $record->entity_type, 'Entity ID' => $record->entity_id, 'IP Address' => $record->ip_address,
            'Correlation ID' => $record->correlation_id, 'Occurred At' => $record->occurred_at,
        ]])
        <div class="row row-cards">
            <div class="col-md-6"><div class="card"><div class="card-header"><h3 class="card-title">Before (redacted)</h3></div><div class="card-body"><pre class="mb-0 text-wrap">{{ json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div></div></div>
            <div class="col-md-6"><div class="card"><div class="card-header"><h3 class="card-title">After (redacted)</h3></div><div class="card-body"><pre class="mb-0 text-wrap">{{ json_encode($after, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div></div></div>
        </div>
        <a href="{{ route('platform.audit.index') }}" class="btn mt-3">Back to Activity Logs</a>
    </div></div>
@endsection
