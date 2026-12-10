@extends('layouts.app')
@section('title',$record?'Edit Integration':'New Integration')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header d-print-none mb-3"><h2 class="page-title">{{ $record?'Edit integration':'New integration' }}</h2></div>
@include('tenants.partials.navigation') @include('tenants.partials.alerts')
<form method="POST" action="{{ $record ? route('tenant.integrations.update',$record->id) : route('tenant.integrations.store') }}" class="card">@csrf @if($record) @method('PUT') @endif
<div class="card-header"><h3 class="card-title">Provider configuration</h3></div><div class="card-body"><div class="row g-3">
<div class="col-md-6"><label class="form-label required">Provider</label><input name="provider" class="form-control" required value="{{ old('provider',$record?->provider) }}" @if($record) readonly @endif></div>
<div class="col-md-6"><label class="form-label required">Integration type</label><input name="integration_type" class="form-control" required value="{{ old('integration_type',$record?->integration_type) }}" @if($record) readonly @endif></div>
<div class="col-md-6"><label class="form-label">Display name</label><input name="display_name" class="form-control" value="{{ old('display_name',$record?->display_name) }}"></div>
<div class="col-md-6"><label class="form-label required">Status</label><select name="status" class="form-select">@foreach(['inactive','pending','active','disabled'] as $s)<option value="{{ $s }}" @selected(old('status',$record?->status ?? 'inactive')===$s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
<div class="col-12"><label class="form-label">Configuration (JSON object)</label><textarea name="configuration_json" class="form-control font-monospace" rows="6">{{ old('configuration_json',json_encode($record?->configuration ?? new stdClass(),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)) }}</textarea><small class="form-hint">Non-secret configuration only. Do not put API keys or passwords here.</small></div>
<div class="col-12"><label class="form-label">{{ $record?'Replace encrypted credentials (leave blank to keep existing)':'Credentials / API token (encrypted at rest)' }}</label><textarea name="credentials" class="form-control" rows="3" autocomplete="off"></textarea><small class="form-hint">Credentials are never displayed after saving.</small></div>
</div></div><div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('tenant.integrations.index') }}" class="btn">Cancel</a><button class="btn btn-primary">Save integration</button></div></form>
</div></div>
@endsection
