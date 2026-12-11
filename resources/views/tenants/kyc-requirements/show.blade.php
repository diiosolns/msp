@extends('layouts.app')
@section('title','KYC Requirement Details')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header d-print-none mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">{{ $record->document_type }}</h2></div><div class="col-auto">@if(app(\App\Services\Tenants\TenantManagementAccess::class)->can('kyc', 'update'))<a class="btn btn-primary" href="{{ route('tenant.kyc-requirements.edit',$record->id) }}">Edit</a>@endif</div></div></div>
@include('tenants.partials.navigation') @include('tenants.partials.alerts')
<div class="card"><div class="card-header"><h3 class="card-title">Requirement details</h3></div><div class="card-body"><dl class="row"><dt class="col-sm-3">Required</dt><dd class="col-sm-9">{{ $record->is_required?'Yes':'No' }}</dd><dt class="col-sm-3">Expiry required</dt><dd class="col-sm-9">{{ $record->expiry_required?'Yes':'No' }}</dd></dl><h4>Validation metadata</h4><pre class="bg-light p-3 rounded">{{ json_encode($record->validation_rules ?? [],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre></div></div>
</div></div>
@endsection
