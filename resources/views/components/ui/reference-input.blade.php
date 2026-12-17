@props(['name', 'entity', 'label', 'current' => null, 'editing' => false, 'maxlength' => 100, 'pattern' => null, 'col' => 'col-md-6'])
{{-- A code or number taken from Institution settings > Number sequences.
     Create: prefilled with the next number when a sequence is set up (sent back unchanged, a fresh number is
     allocated on save); when none is set up, left blank for the user to type one or accept the default.
     Edit: shows the current value; blank keeps it. --}}
@php
    $gen = \App\Services\Tenancy\ReferenceNumberGenerator::class;
    $suggested = $editing ? null : $gen::suggestion($entity);
    $value = old($name, $editing ? $current : $suggested);
    $entityLabel = strtolower(\App\Support\FormOptions::numberSequenceEntities()[$entity] ?? $entity);
    if ($editing) {
        $placeholder = 'Leave blank to keep the current value';
        $hint = 'Set by Institution settings, Number sequences when it was created.';
    } elseif ($suggested !== null) {
        $placeholder = 'Leave blank to use the next number';
        $hint = 'Next number from Institution settings, Number sequences. Change it only to use your own.';
    } else {
        $placeholder = 'Type one, or leave blank for ' . $gen::defaultExample($entity);
        $hint = 'No number sequence is set up for ' . $entityLabel . '. Type your own, or leave blank to start the default sequence (' . $gen::defaultExample($entity) . ').';
    }
@endphp
<div class="{{ $col }}">
    <label class="form-label" for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" class="form-control @error($name) is-invalid @enderror" value="{{ $value }}"
        placeholder="{{ $placeholder }}" maxlength="{{ $maxlength }}" @if($pattern) pattern="{{ $pattern }}" @endif data-sequence="{{ $entity }}">
    @if($suggested !== null)<input type="hidden" name="{{ $name }}_suggested" value="{{ $suggested }}">@endif
    <div class="form-hint">{{ $hint }}</div>
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
