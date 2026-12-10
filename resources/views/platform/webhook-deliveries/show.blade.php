@extends('layouts.platform')
@section('title', 'Webhook Delivery Details')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'Webhook Delivery Details'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.record-detail', ['heading' => 'Delivery #'.$record->id, 'fields' => [
            'Tenant' => '#'.$record->tenant_id, 'Subscription' => '#'.$record->subscription_id, 'Event ID' => $record->event_id,
            'Status' => ucfirst($record->status), 'Attempts' => $record->attempts, 'Last HTTP Response' => $record->last_response_code,
            'Next Attempt' => $record->next_attempt_at, 'Delivered At' => $record->delivered_at, 'Payload' => 'Hidden for security and privacy',
        ]])
        <a class="btn" href="{{ route('platform.webhook-deliveries.index') }}">Back to Deliveries</a>
    </div></div>
@endsection
