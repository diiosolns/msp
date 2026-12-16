@extends('layouts.app')
@section('title','Notification Details')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header"><h2 class="page-title">Notification #{{ $message->id }}</h2></div>
@include('notifications.partials.navigation') @include('notifications.partials.alerts')
<div class="row row-cards"><div class="col-lg-8"><div class="card"><div class="card-header"><h3 class="card-title">Message</h3></div><div class="card-body"><div class="datagrid">
@foreach(['channel'=>'Channel','recipient'=>'Recipient','subject'=>'Subject','status'=>'Status','scheduled_at'=>'Scheduled','sent_at'=>'Submitted','created_at'=>'Created','template_id'=>'Template ID'] as $key=>$label)<div class="datagrid-item"><div class="datagrid-title">{{ $label }}</div><div class="datagrid-content">{{ $message->$key??'—' }}</div></div>@endforeach
</div><hr><h4>Body</h4><pre class="bg-light p-3 rounded" style="white-space:pre-wrap">{{ $message->body }}</pre>
@if($message->failure_reason)<div class="alert alert-danger">{{ $message->failure_reason }}</div>@endif
</div></div></div><div class="col-lg-4"><div class="card"><div class="card-header"><h3 class="card-title">Actions</h3></div><div class="card-body"><p class="text-secondary">Queued messages are processed by the scheduled dispatcher.</p>
@if(in_array($message->status,['queued','scheduled']))<form method="POST" action="{{ route('notifications.cancel',$message->id) }}" onsubmit="return confirm('Cancel this pending notification?')">@csrf<button class="btn btn-danger w-100">Cancel message</button></form>@endif
@if($message->status==='failed' && \App\Services\Notifications\NotificationMessageService::deliveryUnknown($message))
<form method="POST" action="{{ route('notifications.retry',$message->id) }}" id="resend-unknown">@csrf
<div class="alert alert-warning">Delivery of this message is unknown: the recipient may already have it. Check the provider log for this recipient before resending.</div>
<label class="form-check mb-2"><input type="checkbox" class="form-check-input @error('confirm_unknown') is-invalid @enderror" name="confirm_unknown" value="1" id="confirm-unknown"><span class="form-check-label">I checked the provider log and the recipient did not receive this message.</span>@error('confirm_unknown')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</label>
<label class="form-label" for="resend-reason">Reason for resending</label>
<textarea placeholder="e.g. Client says SMS was not received" class="form-control mb-2 @error('resend_reason') is-invalid @enderror" name="resend_reason" id="resend-reason" rows="2" maxlength="500" required minlength="10">{{ old('resend_reason') }}</textarea>@error('resend_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
<button class="btn btn-warning w-100">Resend message</button></form>
@elseif($message->status==='failed')<form method="POST" action="{{ route('notifications.retry',$message->id) }}" onsubmit="return confirm('Retry this failed notification?')">@csrf<button class="btn btn-primary w-100">Retry message</button></form>@endif
</div></div></div><div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Delivery attempts</h3></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Attempt</th><th>Provider</th><th>Status</th><th>Response code</th><th>Time</th><th>Details</th></tr></thead><tbody>
@forelse($logs as $log)<tr><td>{{ $log->attempt_number }}</td><td>{{ $log->provider }}</td><td>{{ $log->status }}</td><td>{{ $log->response_code??'—' }}</td><td>{{ $log->created_at }}</td><td><a href="{{ route('notifications.delivery.show',$log->id) }}">View</a></td></tr>@empty<tr><td colspan="6" class="text-secondary text-center py-4">No delivery attempts yet.</td></tr>@endforelse
</tbody></table></div></div></div></div></div></div>
@endsection
