@props(['name','label'=>null,'type'=>'text','value'=>null,'required'=>false])
<div class="mb-3">
    @if($label)<label class="form-label" for="{{ $name }}">{{ $label }} @if($required)<span class="text-danger">*</span>@endif</label>@endif
    <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $value) }}"
           {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }} @required($required)>
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
