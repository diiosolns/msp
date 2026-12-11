@props(['name','label'=>null,'type'=>'text','value'=>null,'required'=>false,'help'=>null])
@php($fieldId = $attributes->get('id', $name))
@php($invalid = $errors->has($name))
<div class="mb-3">
    @if($label)<label class="form-label" for="{{ $fieldId }}">{{ $label }} @if($required)<span class="text-danger" aria-hidden="true">*</span>@endif</label>@endif
    <input type="{{ $type }}" id="{{ $fieldId }}" name="{{ $name }}" value="{{ old($name, $value) }}"
           {{ $attributes->except('id')->class(['form-control', 'is-invalid' => $invalid]) }} @required($required)
           @if($invalid) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @elseif($help) aria-describedby="{{ $fieldId }}-help" @endif>
    @if($help && !$invalid)<div class="form-hint" id="{{ $fieldId }}-help">{{ $help }}</div>@endif
    @error($name)<div class="invalid-feedback" id="{{ $fieldId }}-error">{{ $message }}</div>@enderror
</div>
