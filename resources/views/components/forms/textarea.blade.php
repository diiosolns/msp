@props(['name','label'=>null,'value'=>null,'rows'=>3,'required'=>false])
@php($fieldId = $attributes->get('id', $name))
@php($invalid = $errors->has($name))
<div class="mb-3">@if($label)<label class="form-label" for="{{ $fieldId }}">{{ $label }} @if($required)<span class="text-danger" aria-hidden="true">*</span>@endif</label>@endif<textarea id="{{ $fieldId }}" name="{{ $name }}" rows="{{ $rows }}" {{ $attributes->except('id')->class(['form-control','is-invalid'=>$invalid]) }} @required($required) @if($invalid) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @endif>{{ old($name,$value) }}</textarea>@error($name)<div class="invalid-feedback" id="{{ $fieldId }}-error">{{ $message }}</div>@enderror</div>
