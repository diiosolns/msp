@extends('layouts.platform')
@section('title', $record ? 'Edit Webhook' : 'Create Webhook')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => $record ? 'Edit Webhook' : 'Create Webhook', 'description' => 'Configure outgoing event delivery destinations.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.alerts')
        <form method="POST" action="{{ $record ? route('platform.webhooks.update', $record->id) : route('platform.webhooks.store') }}">
            @csrf
            @if($record) @method('PUT') @endif
            <div class="card"><div class="card-header"><h3 class="card-title">Webhook Configuration</h3></div><div class="card-body"><div class="row g-3">
                <div class="col-md-6"><label class="form-label required">Institution</label>
                    @if($record)<input class="form-control" value="Tenant #{{ $record->tenant_id }}" disabled>
                    @else<select name="tenant_id" class="form-select @error('tenant_id') is-invalid @enderror" required><option value="">Select institution...</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected((string) old('tenant_id') === (string) $tenant->id)>{{ $tenant->legal_name }}</option>@endforeach</select>@endif
                </div>
                <div class="col-md-6"><label class="form-label required">Event Type</label><x-ui.select name="event_type" :options="\App\Support\FormOptions::webhookEvents()" :value="old('event_type', $record->event_type ?? '')" placeholder="Choose the event that triggers this webhook" required searchable :invalid="$errors->has('event_type')" /></div>
                <div class="col-12"><label class="form-label required">Target HTTPS URL</label><input type="url" name="target_url" class="form-control @error('target_url') is-invalid @enderror" placeholder="https://api.example.com/webhooks/microfinance" value="{{ old('target_url', $record->target_url ?? '') }}" required><div class="form-hint">Use a public HTTPS endpoint. The dispatcher must independently enforce DNS/IP protections against SSRF.</div></div>
                <div class="col-md-6"><label class="form-label">Retry Policy (JSON)</label><textarea name="retry_policy" rows="4" class="form-control @error('retry_policy') is-invalid @enderror" placeholder='{"max_attempts": 3, "backoff_seconds": 60}'>{{ old('retry_policy', $record->retry_policy ?? '') }}</textarea><div class="form-hint">Optional JSON configuration; actual retries require a configured webhook dispatcher.</div></div>
                <div class="col-md-6"><label class="form-label">Delivery Status</label><div class="form-check form-switch mt-2"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" class="form-check-input" @checked((bool) old('active', $record->active ?? false))><label class="form-check-label">Enable this webhook</label></div><div class="form-hint">Disable until the destination has been reviewed.</div></div>
            </div></div><div class="card-footer text-end"><a href="{{ route('platform.webhooks.index') }}" class="btn">Cancel</a><button class="btn btn-primary" type="submit">{{ $record ? 'Save Changes' : 'Create Webhook' }}</button></div></div>
        </form>
    </div></div>
@endsection
