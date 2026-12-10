@extends('layouts.platform')
@section('title', 'Payment Webhook Event Details')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Payment Webhook Event Details'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.record-detail', ['heading' => 'Payment Webhook #'.$record->id, 'fields' => [
            'Tenant' => '#'.$record->tenant_id, 'Integration ID' => $record->integration_id, 'Provider' => $record->provider,
            'Provider Event ID' => $record->provider_event_id, 'Event Type' => $record->event_type,
            'Signature' => $record->signature_valid ? 'Valid' : 'Invalid', 'Processing Status' => $record->processing_status,
            'Received At' => $record->received_at, 'Processed At' => $record->processed_at,
            'Payload' => 'Hidden for security and privacy', 'Failure Reason' => 'Restricted; consult secured server logs',
        ]])
        <a class="btn" href="{{ route('platform.payment-webhook-events.index') }}">Back to Payment Events</a>
    </div></div>
@endsection
