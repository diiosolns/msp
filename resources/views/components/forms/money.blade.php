{{-- Money entry: up to four decimals, as the money services accept (SavingsMoney / Decimal); text input so the
     browser never rounds or rejects 0.0001. The currency is shown, not submitted. --}}
@props(['name','label'=>null,'value'=>null,'currency'=>'TZS','required'=>false])
@php($fieldId = $attributes->get('id', $name))
@php($invalid = $errors->has($name))
<div class="mb-3">@if($label)<label class="form-label" for="{{ $fieldId }}">{{ $label }} @if($required)<span class="text-danger" aria-hidden="true">*</span>@endif</label>@endif<div class="input-group {{ $invalid ? 'has-validation' : '' }}"><span class="input-group-text">{{ $currency }}</span><input type="text" inputmode="decimal" pattern="-?\d{1,16}(\.\d{1,4})?" id="{{ $fieldId }}" name="{{ $name }}" value="{{ old($name,$value) }}" {{ $attributes->except('id')->class(['form-control','text-end','is-invalid'=>$invalid]) }} @required($required) @if($invalid) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @endif>@error($name)<div class="invalid-feedback" id="{{ $fieldId }}-error">{{ $message }}</div>@enderror</div></div>
