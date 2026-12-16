{{-- A select built from an App\Support\FormOptions list (value => label, or group => [value => label]).
     A stored value missing from the list stays selectable as "(old value: …)". searchable: Tom Select type-to-filter.
     other: adds "Other (type it)" that reveals a text box named "<name>_other"; the controller resolves it with
     \App\Support\FormOptions::resolveOther(). --}}
@props([
    'name',
    'options' => [],
    'value' => null,
    'id' => null,
    'placeholder' => null,
    'required' => false,
    'searchable' => false,
    'other' => false,
    'otherLabel' => 'Other (type it)',
    'otherPlaceholder' => 'Type the value',
    'invalid' => null,
])
@php
    $id = $id ?? 'field-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name);
    $current = $value === null ? '' : (string) $value;
    $grouped = collect($options)->contains(fn ($v) => is_array($v));
    $flat = $grouped ? array_merge(...array_values(array_map(fn ($v) => (array) $v, $options))) : $options;
    $known = array_key_exists($current, $flat);
    if (!$known && $current !== '') {
        // Older records may hold another spelling ("spouse" for "Spouse"): select the listed value.
        foreach (array_keys($flat) as $key) {
            if (mb_strtolower((string) $key) === mb_strtolower($current)) { $current = (string) $key; $known = true; break; }
        }
    }
    // A value outside the list: with "Other" offered, show it in the Other box; otherwise keep it as an old value.
    $useOther = $other && $current !== '' && !$known;
    $selected = $useOther ? \App\Support\FormOptions::OTHER : $current;
    if (!$other && $current !== '' && !$known) {
        $options = $grouped ? $options + ['Current value' => [$current => "(old value: {$current})"]] : \App\Support\FormOptions::withCurrent($options, $current);
    }
    $otherName = preg_match('/\]$/', (string) $name) ? preg_replace('/\]$/', '_other]', (string) $name) : $name . '_other';
    $otherOld = old(str_replace(['[', ']'], ['.', ''], $otherName));
    $isInvalid = $invalid ?? $errors->has(str_replace(['[', ']'], ['.', ''], (string) $name));
@endphp
<select name="{{ $name }}" id="{{ $id }}"
    {{ $attributes->class(['form-select', 'is-invalid' => $isInvalid]) }}
    @if($required) required @endif
    @if($searchable) data-searchable @endif
    @if($other) data-other-target="{{ $id }}-other" @endif>
    <option value="">{{ $placeholder ?? 'Select…' }}</option>
    @foreach($options as $key => $label)
        @if(is_array($label))
            <optgroup label="{{ $key }}">
                @foreach($label as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}"{!! (string) $optionValue === $selected ? ' selected' : '' !!}>{{ $optionLabel }}</option>
                @endforeach
            </optgroup>
        @else
            <option value="{{ $key }}"{!! (string) $key === $selected ? ' selected' : '' !!}>{{ $label }}</option>
        @endif
    @endforeach
    @if($other)<option value="{{ \App\Support\FormOptions::OTHER }}"{!! $selected === \App\Support\FormOptions::OTHER ? ' selected' : '' !!}>{{ $otherLabel }}</option>@endif
</select>
@if($other)
    <input type="text" class="form-control mt-2 @if($selected !== \App\Support\FormOptions::OTHER) d-none @endif" id="{{ $id }}-other"
        name="{{ $otherName }}" maxlength="255" placeholder="{{ $otherPlaceholder }}" aria-label="{{ $otherPlaceholder }}"
        value="{{ $otherOld ?? ($useOther ? $current : '') }}">
@endif
@if($searchable)@include('partials.assets.tom-select')@endif
@include('partials.assets.select-enhance')
