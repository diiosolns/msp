@extends('layouts.app')
@section('title','Number Sequence')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header d-print-none mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">{{ $record->entity_type }}</h2></div><div class="col-auto">@if(app(\App\Services\Tenants\TenantManagementAccess::class)->can('sequences', 'update'))<a href="{{ route('tenant.number-sequences.edit',$record->id) }}" class="btn btn-primary">Edit</a>@endif</div></div></div>
@include('tenants.partials.navigation') @include('tenants.partials.alerts')
<div class="card"><div class="card-header"><h3 class="card-title">Sequence details</h3></div><div class="card-body"><dl class="row"><dt class="col-md-3">Entity</dt><dd class="col-md-9">{{ $record->entity_type }}</dd><dt class="col-md-3">Year</dt><dd class="col-md-9">{{ $record->year ?: 'No year' }}</dd><dt class="col-md-3">Prefix</dt><dd class="col-md-9">{{ $record->prefix ?: '—' }}</dd><dt class="col-md-3">Next number</dt><dd class="col-md-9">{{ $record->next_number }}</dd><dt class="col-md-3">Next formatted reference (preview only)</dt><dd class="col-md-9"><code>{{ ($record->prefix ?? '') . str_pad((string)$record->next_number,(int)$record->padding,'0',STR_PAD_LEFT) }}</code></dd></dl><div class="alert alert-info">This page does not consume a number. Applications must call the atomic sequence allocation service.</div></div></div>
</div></div>
@endsection
