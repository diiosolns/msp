@props(['name','label'=>null])<div class="mb-3">@if($label)<label class="form-label">{{ $label }}</label>@endif<input type="file" name="{{ $name }}" {{ $attributes->class(['form-control']) }}></div>
