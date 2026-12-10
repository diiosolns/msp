@extends('layouts.tenant')
@section('title',($record?'Edit ':'Create ').$spec['title'])
@section('content')
<div class="container-xl py-3">
    <div class="mb-3"><h2 class="page-title">{{ $record?'Edit':'Create' }} {{ $spec['title'] }}</h2>
        <div class="text-secondary">Complete the fields below. Fields marked * are required.</div></div>
    <form method="POST" action="{{ $record?route($spec['route'].'.update',$record->id):route($spec['route'].'.store') }}">
        @csrf @if($record) @method('PUT') @endif
        <div class="card"><div class="card-header"><h3 class="card-title">Record information</h3></div>
            <div class="card-body">
                @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Please correct the following:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                <div class="row g-3">
                    @foreach($spec['fields'] as $field=>$details)
                        @php
                            [$label,$type,$rules,$placeholder,$hint]=$details;
                            $source=$details[5]??null;
                            $value=old($field,$record->{$field}??null);
                            $required=str_contains($rules,'required');
                        @endphp
                        <div class="{{ $type==='textarea'?'col-12':'col-md-6' }}">
                            @if($type==='checkbox')
                                <label class="form-check form-switch mt-3">
                                    <input type="hidden" name="{{ $field }}" value="0">
                                    <input type="checkbox" name="{{ $field }}" value="1" class="form-check-input @error($field) is-invalid @enderror" @checked((bool)old($field,$record->{$field}??false))>
                                    <span class="form-check-label">{{ $label }}</span>
                                </label>
                            @else
                                <label class="form-label" for="field-{{ $field }}">{{ $label }} @if($required)<span class="text-danger">*</span>@endif</label>
                                @if($type==='select')
                                    <select class="form-select @error($field) is-invalid @enderror" id="field-{{ $field }}" name="{{ $field }}" @if($required) required @endif>
                                        <option value="">Select {{ strtolower($label) }}...</option>
                                        @foreach(($options[$source]??collect()) as $option)
                                            <option value="{{ data_get($option,'id') }}" @selected((string)$value===(string)data_get($option,'id'))>{{ data_get($option,'label') }}</option>
                                        @endforeach
                                    </select>
                                @elseif($type==='textarea')
                                    <textarea class="form-control @error($field) is-invalid @enderror" id="field-{{ $field }}" name="{{ $field }}" rows="3" placeholder="{{ $placeholder }}" @if($required) required @endif>{{ $value }}</textarea>
                                @else
                                    <input class="form-control @error($field) is-invalid @enderror" id="field-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ $value }}" placeholder="{{ $placeholder }}" @if($type==='number') step="0.0001" min="0" @endif @if($required) required @endif>
                                @endif
                            @endif
                            <div class="form-hint">{{ $hint }}</div>
                            @error($field)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                </div>
                @if($spec['route']==='accounting.expenses')<div class="alert alert-info mt-3 mb-0"><i class="ti ti-info-circle me-1"></i> Saving creates or updates a draft expense. It does not approve, pay, or post the expense.</div>@endif
            </div>
            <div class="card-footer d-flex justify-content-end gap-2"><a class="btn btn-outline-secondary" href="{{ route($spec['route'].'.index') }}">Cancel</a><button class="btn btn-primary" type="submit">{{ $record?'Save changes':'Create record' }}</button></div>
        </div>
    </form>
</div>
@endsection
