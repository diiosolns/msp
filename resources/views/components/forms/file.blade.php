@props(['name','label'=>null])
@php($fieldId = $attributes->get('id', $name))
@php($invalid = $errors->has($name))
<div class="mb-3">@if($label)<label class="form-label" for="{{ $fieldId }}">{{ $label }}</label>@endif<input type="file" id="{{ $fieldId }}" name="{{ $name }}" {{ $attributes->except('id')->class(['form-control','is-invalid'=>$invalid]) }} @if($invalid) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @endif>@error($name)<div class="invalid-feedback" id="{{ $fieldId }}-error">{{ $message }}</div>@enderror</div>
