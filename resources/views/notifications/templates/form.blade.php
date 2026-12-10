@extends('layouts.app')
@section('title',$template?'Edit Notification Template':'New Notification Template')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header"><h2 class="page-title">{{ $template?'Edit template':'Create template' }}</h2></div>
@include('notifications.partials.navigation') @include('notifications.partials.alerts')
<form class="card" method="POST" action="{{ $template?route('notifications.templates.update',$template->id):route('notifications.templates.store') }}">@csrf @if($template)@method('PUT')@endif
<div class="card-header"><h3 class="card-title">Template configuration</h3></div><div class="card-body"><div class="row g-3">
<div class="col-md-6"><label class="form-label required">Template code</label><input required name="code" class="form-control @error('code') is-invalid @enderror" maxlength="100" value="{{ old('code',$template->code??'') }}" placeholder="loan.payment_reminder"></div>
<div class="col-md-3"><label class="form-label required">Channel</label><select class="form-select" name="channel" required><option value="email" @selected(old('channel',$template->channel??'email')==='email')>Email</option><option value="sms" @selected(old('channel',$template->channel??'email')==='sms')>SMS</option></select></div>
<div class="col-md-3"><label class="form-label required">Locale</label><input required name="locale" class="form-control" maxlength="20" value="{{ old('locale',$template->locale??'en') }}" placeholder="en / sw_TZ"></div>
<div class="col-12"><label class="form-label">Email subject</label><input name="subject" class="form-control" maxlength="255" value="{{ old('subject',$template->subject??'') }}" placeholder="Payment reminder for {{ '{' }}{{ '{' }}client_name{{ '}' }}{{ '}' }}"></div>
<div class="col-12"><label class="form-label required">Message body</label><textarea name="body" class="form-control" rows="8" required>{{ old('body',$template->body??'') }}</textarea><div class="form-hint">Placeholders use the format <code>@{{client_name}}</code> (double braces in the saved template).</div></div>
<div class="col-12"><label class="form-label">Declared variables (JSON array)</label><textarea name="variables" class="form-control font-monospace" rows="3" placeholder='["client_name", "amount"]'>{{ old('variables',$template->variables??'[]') }}</textarea><div class="form-hint">Only declared variables can appear in the subject or body.</div></div>
<div class="col-12"><label class="form-check form-switch"><input type="hidden" name="enabled" value="0"><input type="checkbox" class="form-check-input" name="enabled" value="1" @checked(old('enabled',$template->enabled??0))><span class="form-check-label">Enabled for new messages</span></label></div>
</div></div><div class="card-footer text-end"><a class="btn" href="{{ route('notifications.templates.index') }}">Cancel</a><button class="btn btn-primary">{{ $template?'Save changes':'Create template' }}</button></div></form></div></div>
@endsection
