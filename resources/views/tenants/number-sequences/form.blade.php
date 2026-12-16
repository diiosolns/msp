@extends('layouts.app')
@section('title',$record?'Edit Number Sequence':'New Number Sequence')
@section('content')
<div class="page-body"><div class="container-xl"><div class="page-header d-print-none mb-3"><h2 class="page-title">{{ $record?'Edit number sequence':'New number sequence' }}</h2></div>
@include('tenants.partials.navigation') @include('tenants.partials.alerts')
<form method="POST" action="{{ $record ? route('tenant.number-sequences.update',$record->id) : route('tenant.number-sequences.store') }}" class="card">@csrf @if($record) @method('PUT') @endif
<div class="card-header"><h3 class="card-title">Sequence configuration</h3></div><div class="card-body"><div class="row g-3">
<div class="col-md-6"><label class="form-label required">Entity type</label><x-ui.select name="entity_type" id="entity_type" :options="\App\Support\FormOptions::numberSequenceEntities()" :value="old('entity_type',$record?->entity_type)" required placeholder="Select record type…" /></div>
<div class="col-md-6"><label class="form-label">Prefix</label><input name="prefix" class="form-control" value="{{ old('prefix',$record?->prefix) }}" placeholder="LN-"></div>
<div class="col-md-4"><label class="form-label required">Year (0 for no year)</label><input placeholder="e.g. 2026" type="number" name="year" min="0" max="9999" required class="form-control" value="{{ old('year',$record?->year ?? date('Y')) }}"></div>
<div class="col-md-4"><label class="form-label required">Next number</label><input placeholder="e.g. 1" type="number" name="next_number" min="1" required class="form-control" value="{{ old('next_number',$record?->next_number ?? 1) }}"><small class="form-hint">Cannot decrease after creation.</small></div>
<div class="col-md-4"><label class="form-label required">Padding</label><input placeholder="e.g. 6 (gives 000001)" type="number" name="padding" min="0" max="18" required class="form-control" value="{{ old('padding',$record?->padding ?? 6) }}"></div>
</div></div><div class="card-footer d-flex justify-content-end gap-2"><a class="btn" href="{{ route('tenant.number-sequences.index') }}">Cancel</a><button class="btn btn-primary">Save sequence</button></div></form>
</div></div>
@endsection
