@props(['name','label'=>null,'options'=>[],'selected'=>null,'placeholder'=>'Select...','required'=>false])
@php($fieldId = $attributes->get('id', $name))
@php($invalid = $errors->has($name))
<div class="mb-3">
    @if($label)<label class="form-label" for="{{ $fieldId }}">{{ $label }} @if($required)<span class="text-danger" aria-hidden="true">*</span>@endif</label>@endif
    <select id="{{ $fieldId }}" name="{{ $name }}" {{ $attributes->except('id')->class(['form-select','is-invalid'=>$invalid]) }} @required($required)
            @if($invalid) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @endif>
        <option value="">{{ $placeholder }}</option>
        @foreach($options as $key=>$text)<option value="{{ $key }}" @selected(old($name,$selected)==$key)>{{ $text }}</option>@endforeach
    </select>
    @error($name)<div class="invalid-feedback" id="{{ $fieldId }}-error">{{ $message }}</div>@enderror
</div>
