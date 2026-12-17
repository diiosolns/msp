@extends('layouts.tenant')
@section('title',($record?'Edit ':'Create ').$spec['title'])
@section('content')
@php
    // Selects take their choices from AccountingRegisterService::options(); long lists are searchable.
    $searchable=['gl','currencies','events','vendors','categories'];
    $virtual=$spec['route']==='accounting.mappings' ? \App\Services\Accounting\AccountingMasterDataService::mappingSources($record) : [];
    $hints=$spec['route']==='accounting.mappings' ? \App\Support\FormOptions::glSourceEventHints() : [];
@endphp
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
                        @if(isset($spec['sequence'][$field]))
                            <x-ui.reference-input :name="$field" :entity="$spec['sequence'][$field]" :label="$details[0]" :current="$record->{$field} ?? null" :editing="(bool) $record" maxlength="100" />
                            @continue
                        @endif
                        @php
                            [$label,$type,$rules,$placeholder,$hint]=$details;
                            $source=$details[5]??null;
                            $value=old($field,array_key_exists($field,$virtual)?$virtual[$field]:($record->{$field}??null));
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
                                @if($type==='select' && $source==='products')
                                    {{-- Loan and savings products share ids, so only the group of the chosen product type is enabled. --}}
                                    @php $currentType=old('product_type',$record->product_type??''); @endphp
                                    <select class="form-select @error($field) is-invalid @enderror" id="field-{{ $field }}" name="{{ $field }}" data-product-select>
                                        <option value="">{{ $placeholder }}</option>
                                        @foreach(\App\Support\FormOptions::glProductTypes() as $productType=>$typeLabel)
                                            <optgroup label="{{ $typeLabel }}" data-product-type="{{ $productType }}">
                                                @foreach(($options[$source]??collect())->where('type',$productType) as $option)
                                                    <option value="{{ $option['id'] }}" @selected($currentType===$productType && (string)$value===(string)$option['id'])>{{ $option['label'] }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                @elseif($type==='select')
                                    @php
                                        $list=[];
                                        foreach(($options[$source]??collect()) as $option){
                                            $group=data_get($option,'group');
                                            if($group){ $list[$group][(string)data_get($option,'id')]=data_get($option,'label'); }
                                            else { $list[(string)data_get($option,'id')]=data_get($option,'label'); }
                                        }
                                    @endphp
                                    <x-ui.select :name="$field" id="field-{{ $field }}" :options="$list" :value="$value" :required="$required"
                                        :searchable="in_array($source,$searchable,true)"
                                        :placeholder="$placeholder!=='' ? $placeholder : 'Select '.strtolower($label).'…'" />
                                @elseif($type==='textarea')
                                    <textarea class="form-control @error($field) is-invalid @enderror" id="field-{{ $field }}" name="{{ $field }}" rows="3" placeholder="{{ $placeholder }}" @if($required) required @endif>{{ $value }}</textarea>
                                @else
                                    <input class="form-control @error($field) is-invalid @enderror" id="field-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ $value }}" placeholder="{{ $placeholder }}" @if($type==='number') step="0.0001" min="0" @endif @if($required) required @endif>
                                @endif
                            @endif
                            <div class="form-hint" @if($field==='source_event') id="source-event-hint" data-default="{{ $hint }}" @endif>{{ $field==='source_event' && isset($hints[(string)$value]) ? $hints[(string)$value] : $hint }}</div>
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
@if($spec['route']==='accounting.mappings')
@include('accounting.partials.mapping-form-script',['hints'=>$hints])
@endif
@endsection
