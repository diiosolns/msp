@extends('layouts.app')
@section('title','Compose Notification')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header"><h2 class="page-title">{{ $channel ? 'Compose '.strtoupper($channel) : 'Compose notification' }}</h2></div>
@include('notifications.partials.navigation') @include('notifications.partials.alerts')
<form class="card" method="POST" action="{{ $channel?route('notifications.'.$channel.'.store'):route('notifications.store') }}">@csrf
<div class="card-header"><h3 class="card-title">Message details</h3></div><div class="card-body"><div class="row g-3">
<div class="col-md-4"><label class="form-label required">Channel</label><select name="channel" class="form-select" required id="composeChannel">@foreach(['email','sms'] as $c)@if(!$channel || $channel===$c)<option value="{{ $c }}" @selected(old('channel',$channel??'email')===$c)>{{ strtoupper($c) }}</option>@endif @endforeach</select></div>
<div class="col-md-8"><label class="form-label required">Recipient</label><input name="recipient" class="form-control" required maxlength="255" value="{{ old('recipient') }}" placeholder="Email address or +255712345678"></div>
<div class="col-md-6"><label class="form-label">Template (optional)</label><select class="form-select" name="template_id" id="composeTemplate"><option value="">Write custom message</option>@foreach($templates as $t)<option value="{{ $t->id }}" data-channel="{{ $t->channel }}" @selected((string)old('template_id')===(string)$t->id)>{{ $t->code }} ({{ $t->locale }} / {{ strtoupper($t->channel) }})</option>@endforeach</select><div class="form-hint">Enabled templates are rendered when the message is queued.</div></div>
<div class="col-md-6"><label class="form-label">Schedule for (optional)</label><input type="datetime-local" name="scheduled_at" class="form-control" value="{{ old('scheduled_at') }}"><div class="form-hint">Uses your Laravel application's timezone.</div></div>
<div class="col-12"><label class="form-label">Template variables (JSON object)</label><textarea name="variables" rows="3" class="form-control font-monospace" placeholder='{"client_name":"Asha", "amount":"50000"}'>{{ old('variables') }}</textarea></div>
<div class="col-12"><label class="form-label">Email subject (custom messages)</label><input placeholder="e.g. Payment reminder" name="subject" class="form-control" maxlength="255" value="{{ old('subject') }}"></div>
<div class="col-12"><label class="form-label">Body (custom messages)</label><textarea placeholder="e.g. Your loan repayment is due tomorrow." name="body" rows="8" class="form-control">{{ old('body') }}</textarea><div class="form-hint">If a template is selected, the saved template subject/body override these fields.</div></div>
</div></div><div class="card-footer text-end"><a href="{{ route('notifications.index') }}" class="btn">Cancel</a><button type="submit" class="btn btn-primary">Queue notification</button></div></form></div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const channel = document.getElementById('composeChannel'), template = document.getElementById('composeTemplate');
  if (!channel || !template) return;
  function sync() { [...template.options].forEach(o => { if (o.value) o.hidden = o.dataset.channel !== channel.value; });
    if (template.selectedOptions[0]?.hidden) template.value = ''; }
  channel.addEventListener('change',sync); sync();
});
</script>
@endsection
