@extends('layouts.app')
@section('title',$record?'Edit KYC Requirement':'New KYC Requirement')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header d-print-none mb-3"><h2 class="page-title">{{ $record?'Edit KYC requirement':'New KYC requirement' }}</h2></div>
@include('tenants.partials.navigation') @include('tenants.partials.alerts')
<form method="POST" action="{{ $record ? route('tenant.kyc-requirements.update',$record->id) : route('tenant.kyc-requirements.store') }}" class="card">@csrf @if($record) @method('PUT') @endif
<div class="card-header"><h3 class="card-title">Document requirement</h3></div><div class="card-body"><div class="row g-3">
<div class="col-md-6"><label class="form-label required">Document type</label><input name="document_type" class="form-control" required value="{{ old('document_type',$record?->document_type) }}" placeholder="national_id"></div>
<div class="col-md-3"><label class="form-label">Required</label><select name="is_required" class="form-select"><option value="1" @selected(old('is_required',$record?->is_required ?? 1)==1)>Yes</option><option value="0" @selected(old('is_required',$record?->is_required ?? 1)==0)>No</option></select></div>
<div class="col-md-3"><label class="form-label">Expiry date required</label><select name="expiry_required" class="form-select"><option value="1" @selected(old('expiry_required',$record?->expiry_required ?? 0)==1)>Yes</option><option value="0" @selected(old('expiry_required',$record?->expiry_required ?? 0)==0)>No</option></select></div>
<div class="col-12"><label class="form-label">Validation rules (JSON)</label><textarea name="validation_rules_json" rows="7" class="form-control font-monospace">{{ old('validation_rules_json',json_encode($record?->validation_rules ?? [],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)) }}</textarea><small class="form-hint">Stored as metadata. Enforce these rules separately in your client document validation workflow.</small></div>
</div></div><div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('tenant.kyc-requirements.index') }}" class="btn">Cancel</a><button class="btn btn-primary">Save requirement</button></div></form>
</div></div>
@endsection
