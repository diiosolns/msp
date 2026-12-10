@extends('layouts.tenant')
@section('title','Webhook event')
@section('content')
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Webhook event #{{ $record->id }}</h2><p class="text-secondary mb-0">View the recorded details and current processing status.</p></div><div class="col-auto ms-auto d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('payments.webhooks.index') }}">Back to register</a></div></div></div>
@include('payments.partials.detail',['heading'=>'Webhook event details','fields'=>['Provider'=>$record->provider,'Event ID'=>$record->provider_event_id,'Event type'=>$record->event_type,'Signature valid'=>$record->signature_valid,'Processing status'=>$record->processing_status,'Received'=>$record->received_at,'Processed'=>$record->processed_at,'Failure reason'=>$record->failure_reason,'Integration ID'=>$record->integration_id]])
<div class="alert alert-info">Raw webhook payloads and provider credentials are intentionally not displayed here. Inspect sensitive payloads through restricted integration diagnostics only.</div>
</div>
@endsection
