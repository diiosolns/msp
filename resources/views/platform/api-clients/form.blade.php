@extends('layouts.platform')
@section('title', $record ? 'Edit API Client' : 'Create API Client')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => $record ? 'Edit API Client' : 'Create API Client', 'description' => 'Assign institution access and permitted API abilities.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.alerts')
        <form method="POST" action="{{ $record ? route('platform.api-clients.update', $record->id) : route('platform.api-clients.store') }}">
            @csrf
            @if($record) @method('PUT') @endif
            <div class="card"><div class="card-header"><h3 class="card-title">API Client Configuration</h3></div>
                <div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required">Institution</label>
                        @if($record)
                            <input type="text" class="form-control" value="Tenant #{{ $record->tenant_id }}" disabled>
                        @else
                            <select name="tenant_id" class="form-select @error('tenant_id') is-invalid @enderror" required>
                                <option value="">Select an institution...</option>
                                @foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected((string) old('tenant_id') === (string) $tenant->id)>{{ $tenant->legal_name }}</option>@endforeach
                            </select>
                        @endif
                    </div>
                    <div class="col-md-6"><label class="form-label required">Client Name</label><input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $record->name ?? '') }}" placeholder="e.g. Accounting API Connector" maxlength="255" required></div>
                    <div class="col-md-6"><label class="form-label">Expires At</label><input type="datetime-local" name="expires_at" class="form-control @error('expires_at') is-invalid @enderror" value="{{ old('expires_at', isset($record->expires_at) ? \Illuminate\Support\Carbon::parse($record->expires_at)->format('Y-m-d\TH:i') : '') }}"><div class="form-hint">Leave blank for no automatic expiry.</div></div>
                    <div class="col-md-6"><label class="form-label">Allowed IP Addresses</label><textarea name="allowed_ips" rows="4" class="form-control @error('allowed_ips') is-invalid @enderror" placeholder="203.0.113.10&#10;2001:db8::1">{{ old('allowed_ips', $record ? implode("\n", json_decode($record->allowed_ips ?: '[]', true) ?: []) : '') }}</textarea><div class="form-hint">One IP address per line. Blank means no IP restriction (enforcement required in API middleware).</div></div>
                    <div class="col-12">
                        @php
                            $currentAbilities = $record ? (json_decode($record->abilities ?: '[]', true) ?: []) : [];
                            $selectedAbilities = (array) old('abilities', $currentAbilities);
                            $abilityOptions = \App\Support\FormOptions::apiAbilities();
                            foreach ($currentAbilities as $existingAbility) { if (!isset($abilityOptions[$existingAbility])) $abilityOptions[$existingAbility] = $existingAbility.' (old value)'; }
                        @endphp
                        <label class="form-label">Abilities / Scopes</label>
                        <input type="hidden" name="abilities_submitted" value="1">
                        <div class="row g-2 @error('abilities') is-invalid @enderror @error('abilities.*') is-invalid @enderror">
                            @foreach($abilityOptions as $abilityValue => $abilityLabel)
                                <div class="col-sm-6 col-lg-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="abilities[]" value="{{ $abilityValue }}" @checked(in_array($abilityValue, $selectedAbilities, true))><span class="form-check-label">{{ $abilityLabel }}</span></label></div>
                            @endforeach
                        </div>
                        @error('abilities')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @error('abilities.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="form-hint">Tick what this client may do. API authorization middleware must enforce these permissions.</div>
                    </div>
                </div></div>
                <div class="card-footer text-end"><a href="{{ route('platform.api-clients.index') }}" class="btn">Cancel</a><button class="btn btn-primary" type="submit">{{ $record ? 'Save Changes' : 'Create API Client' }}</button></div>
            </div>
        </form>
    </div></div>
@endsection
