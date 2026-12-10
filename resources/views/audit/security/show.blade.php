@extends('layouts.app')
@section('title','Security Event #'.$record->id)
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header"><div class="row align-items-center"><div class="col"><h2 class="page-title">Security event #{{ $record->id }}</h2><div class="text-secondary mt-1">{{ $record->event_type }}</div></div><div class="col-auto ms-auto"><a href="{{ route('audit.security.index') }}" class="btn">Back to security events</a></div></div></div>
@include('audit.partials.nav')
<div class="row row-cards"><div class="col-lg-5"><div class="card"><div class="card-header"><h3 class="card-title">Event metadata</h3></div><div class="card-body"><dl class="row">
@foreach(['event_type'=>'Event type','severity'=>'Severity','user_id'=>'User ID','ip_address'=>'IP address','occurred_at'=>'Occurred at','created_at'=>'Recorded at'] as $key=>$label)<dt class="col-5 text-secondary">{{ $label }}</dt><dd class="col-7 text-break">{{ $record->{$key} ?? '—' }}</dd>@endforeach
</dl><h4>User agent</h4><p class="text-break text-secondary">{{ $record->user_agent ?? '—' }}</p></div></div></div>
<div class="col-lg-7"><div class="card"><div class="card-header"><h3 class="card-title">Event details (JSON)</h3></div><div class="card-body">@include('audit.partials.json',['value'=>$record->details])</div></div></div></div>
</div></div>
@endsection
