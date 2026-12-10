@extends('layouts.app')
@section('title','Audit Record #'.$record->id)
@section('content')
<div class="page-body"><div class="container-xl">
<div class="page-header"><div class="row align-items-center"><div class="col"><h2 class="page-title">Audit record #{{ $record->id }}</h2><div class="text-secondary mt-1">Recorded {{ $record->occurred_at }}</div></div><div class="col-auto ms-auto"><a href="{{ route('audit.index') }}" class="btn">Back to audit logs</a></div></div></div>
@include('audit.partials.nav')
<div class="row row-cards"><div class="col-lg-5"><div class="card"><div class="card-header"><h3 class="card-title">Event metadata</h3></div><div class="card-body"><dl class="row">
@foreach(['action'=>'Action','actor_user_id'=>'Actor user ID','entity_type'=>'Entity type','entity_id'=>'Entity ID','ip_address'=>'IP address','correlation_id'=>'Correlation ID','occurred_at'=>'Occurred at','created_at'=>'Recorded at'] as $key=>$label)
<dt class="col-5 text-secondary">{{ $label }}</dt><dd class="col-7 text-break">{{ $record->{$key} ?? '—' }}</dd>
@endforeach
</dl><h4>User agent</h4><p class="text-break text-secondary">{{ $record->user_agent ?? '—' }}</p></div></div></div>
<div class="col-lg-7"><div class="card mb-3"><div class="card-header"><h3 class="card-title">Before values</h3></div><div class="card-body">@include('audit.partials.json',['value'=>$record->before_values])</div></div><div class="card"><div class="card-header"><h3 class="card-title">After values</h3></div><div class="card-body">@include('audit.partials.json',['value'=>$record->after_values])</div></div></div>
</div></div></div>
@endsection
