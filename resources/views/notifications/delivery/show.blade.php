@extends('layouts.app')
@section('title','Delivery Attempt')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header"><h2 class="page-title">Delivery attempt #{{ $log->id }}</h2></div>
@include('notifications.partials.navigation')
<div class="card"><div class="card-header"><h3 class="card-title">Provider response</h3></div><div class="card-body"><div class="datagrid">
@foreach(['message_id'=>'Message ID','recipient'=>'Recipient','channel'=>'Channel','provider'=>'Provider','provider_message_id'=>'Provider message ID','attempt_number'=>'Attempt','status'=>'Attempt status','message_status'=>'Current message status','response_code'=>'Response code','delivered_at'=>'Delivered at','created_at'=>'Attempt time'] as $key=>$label)<div class="datagrid-item"><div class="datagrid-title">{{ $label }}</div><div class="datagrid-content">{{ $log->$key??'—' }}</div></div>@endforeach
</div><hr><h4>Stored response metadata</h4><pre class="bg-light p-3 rounded" style="white-space:pre-wrap">{{ $log->response_payload??'—' }}</pre><div class="text-secondary">A successful provider submission does not confirm delivery to the recipient.</div></div><div class="card-footer"><a class="btn" href="{{ route('notifications.show',$log->message_id) }}">Back to message</a></div></div></div></div>
@endsection
