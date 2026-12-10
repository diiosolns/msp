@props(['name','label'=>null,'options'=>[],'selected'=>null,'placeholder'=>'Select...','required'=>false])
<div class="mb-3">
    @if($label)<label class="form-label" for="{{ $name }}">{{ $label }}</label>@endif
    <select id="{{ $name }}" name="{{ $name }}" {{ $attributes->class(['form-select','is-invalid'=>$errors->has($name)]) }} @required($required)>
        <option value="">{{ $placeholder }}</option>
        @foreach($options as $key=>$text)<option value="{{ $key }}" @selected(old($name,$selected)==$key)>{{ $text }}</option>@endforeach
    </select>
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
