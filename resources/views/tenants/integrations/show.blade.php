@extends('layouts.app')
@section('title','Integration Details')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header d-print-none mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">{{ $record->display_name ?: $record->provider }}</h2></div><div class="col-auto">@if(app(\App\Services\Tenants\TenantManagementAccess::class)->can('integrations', 'update'))<a href="{{ route('tenant.integrations.edit',$record->id) }}" class="btn btn-primary">Edit</a>@endif</div></div></div>
@include('tenants.partials.navigation') @include('tenants.partials.alerts')
<div class="card"><div class="card-header"><h3 class="card-title">Integration details</h3></div><div class="card-body"><dl class="row"><dt class="col-sm-3">Provider</dt><dd class="col-sm-9">{{ $record->provider }}</dd><dt class="col-sm-3">Type</dt><dd class="col-sm-9">{{ $record->integration_type }}</dd><dt class="col-sm-3">Status</dt><dd class="col-sm-9"><span class="badge bg-blue-lt">{{ $record->status }}</span></dd><dt class="col-sm-3">Last synchronized</dt><dd class="col-sm-9">{{ $record->last_synced_at?->format('Y-m-d H:i') ?: 'Never' }}</dd><dt class="col-sm-3">Credentials</dt><dd class="col-sm-9">{{ $record->encrypted_credentials ? 'Configured (hidden)' : 'Not configured' }}</dd></dl><h4>Non-secret configuration</h4><pre class="bg-light p-3 rounded">{{ json_encode($record->configuration ?? [],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre></div></div>
</div></div>
@endsection
