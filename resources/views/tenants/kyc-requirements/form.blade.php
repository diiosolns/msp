@extends('layouts.app')
@section('title',$record?'Edit KYC Requirement':'New KYC Requirement')
@section('content')
@php
    // One shared list; a type another requirement already uses is left out (the current record keeps its own).
    $configuredTypes = \App\Services\Clients\KycRequirements::configuredTypes(app(\App\Support\TenantAccess::class)->id());
    $used = array_map([\App\Services\Clients\KycRequirements::class, 'normalise'], array_diff($configuredTypes, [(string) $record?->document_type]));
    $documentTypes = array_filter(\App\Support\FormOptions::documentTypes(), fn ($label, $key) => !in_array($key, $used, true), ARRAY_FILTER_USE_BOTH);
@endphp
<div class="page-body"><div class="container-xl"><div class="page-header d-print-none mb-3"><h2 class="page-title">{{ $record?'Edit KYC requirement':'New KYC requirement' }}</h2></div>
@include('tenants.partials.navigation') @include('tenants.partials.alerts')
<form method="POST" action="{{ $record ? route('tenant.kyc-requirements.update',$record->id) : route('tenant.kyc-requirements.store') }}" class="card">@csrf @if($record) @method('PUT') @endif
<div class="card-header"><h3 class="card-title">Document requirement</h3></div><div class="card-body"><div class="row g-3">
<div class="col-md-6"><label class="form-label required" for="document_type">Document type</label><x-ui.select name="document_type" id="document_type" :options="$documentTypes" :value="old('document_type',$record?->document_type)" required searchable placeholder="Select document type…" />@if(count($configuredTypes))<div class="form-hint">Already configured: {{ implode(', ', array_map(fn ($t) => \App\Support\FormOptions::documentTypeLabel($t), $configuredTypes)) }}.</div>@endif @error('document_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
<div class="col-md-3"><label class="form-label">Required</label><select name="is_required" class="form-select"><option value="1" @selected(old('is_required',$record?->is_required ?? 1)==1)>Yes</option><option value="0" @selected(old('is_required',$record?->is_required ?? 1)==0)>No</option></select></div>
<div class="col-md-3"><label class="form-label">Expiry date required</label><select name="expiry_required" class="form-select"><option value="1" @selected(old('expiry_required',$record?->expiry_required ?? 0)==1)>Yes</option><option value="0" @selected(old('expiry_required',$record?->expiry_required ?? 0)==0)>No</option></select></div>

</div></div><div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('tenant.kyc-requirements.index') }}" class="btn">Cancel</a><button class="btn btn-primary">Save requirement</button></div></form>
</div></div>
@endsection
