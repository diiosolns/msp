@php
    $existingKin = isset($record) ? $record->clientContacts->where('is_emergency', true)->values()->map(fn($c) => $c->only(['id','full_name','relationship','phone','email','address']))->all() : [];
    $kinRows = old('next_of_kin', $existingKin);
    if (empty($kinRows)) $kinRows = [['full_name'=>'','relationship'=>'','phone'=>'','email'=>'','address'=>'']];
@endphp
<div class="d-flex align-items-center justify-content-between mb-3">
    <div><h4 class="mb-1">Next of Kin / Emergency Contacts</h4><div class="text-secondary small">Add one or more contacts. These are stored in client_contacts.</div></div>
    <button type="button" class="btn btn-outline-primary btn-sm" id="add-kin">Add Another</button>
</div>
<div id="kin-rows" class="d-grid gap-3">
    @foreach($kinRows as $i => $kin)
        <div class="card kin-row" data-row="{{ $i }}"><div class="card-body"><div class="d-flex justify-content-between align-items-center mb-2"><strong class="kin-title">Contact {{ $loop->iteration }}</strong><button type="button" class="btn btn-outline-danger btn-sm remove-kin">Remove</button></div>
            @if(!empty($kin['id']))<input type="hidden" name="next_of_kin[{{ $i }}][id]" value="{{ $kin['id'] }}">@endif
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label required">Full Name</label><input class="form-control" name="next_of_kin[{{ $i }}][full_name]" value="{{ $kin['full_name'] ?? '' }}" maxlength="255" required></div>
                <div class="col-md-6"><label class="form-label required">Relationship</label><select class="form-select js-kin-select" name="next_of_kin[{{ $i }}][relationship]" required><option value="">Select relationship</option>@foreach(['spouse'=>'Spouse','parent'=>'Parent','sibling'=>'Sibling','child'=>'Child','relative'=>'Relative','guardian'=>'Guardian','other'=>'Other'] as $value=>$label)<option value="{{ $value }}" @selected(($kin['relationship'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label required">Phone</label><input class="form-control" name="next_of_kin[{{ $i }}][phone]" value="{{ $kin['phone'] ?? '' }}" maxlength="255" required></div>
                <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="next_of_kin[{{ $i }}][email]" value="{{ $kin['email'] ?? '' }}" maxlength="255"></div>
                <div class="col-12"><label class="form-label">Address</label><textarea class="form-control" rows="2" name="next_of_kin[{{ $i }}][address]">{{ $kin['address'] ?? '' }}</textarea></div>
            </div>
        </div></div>
    @endforeach
</div>
<template id="kin-template"><div class="card kin-row"><div class="card-body"><div class="d-flex justify-content-between align-items-center mb-2"><strong class="kin-title">Contact</strong><button type="button" class="btn btn-outline-danger btn-sm remove-kin">Remove</button></div><div class="row g-3">
    <div class="col-md-6"><label class="form-label required">Full Name</label><input class="form-control" name="next_of_kin[__INDEX__][full_name]" maxlength="255" required></div>
    <div class="col-md-6"><label class="form-label required">Relationship</label><select class="form-select js-kin-select" name="next_of_kin[__INDEX__][relationship]" required><option value="">Select relationship</option><option value="spouse">Spouse</option><option value="parent">Parent</option><option value="sibling">Sibling</option><option value="child">Child</option><option value="relative">Relative</option><option value="guardian">Guardian</option><option value="other">Other</option></select></div>
    <div class="col-md-6"><label class="form-label required">Phone</label><input class="form-control" name="next_of_kin[__INDEX__][phone]" maxlength="255" required></div>
    <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="next_of_kin[__INDEX__][email]" maxlength="255"></div>
    <div class="col-12"><label class="form-label">Address</label><textarea class="form-control" name="next_of_kin[__INDEX__][address]" rows="2"></textarea></div>
</div></div></div></template>
@error('next_of_kin')<div class="text-danger small">{{ $message }}</div>@enderror
@foreach($errors->getMessages() as $field=>$messages)
    @if(str_starts_with($field,'next_of_kin.'))<div class="text-danger small">{{ $field }}: {{ $messages[0] }}</div>@endif
@endforeach
