@extends('layouts.platform')
@section('title', $setting ? 'Edit Setting' : 'Create Setting')
@section('content')
    @include('platform.settings.partials.header', ['title' => $setting ? 'Edit Setting' : 'Create Setting', 'description' => 'Configure a global setting. Use valid JSON for non-secret values.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <form method="POST" action="{{ $setting ? route('platform.settings.update', $setting->id) : route('platform.settings.store') }}">
            @csrf
            @if($setting) @method('PUT') @endif
            <div class="card">
                <div class="card-header"><h3 class="card-title">Setting Information</h3></div>
                <div class="card-body"><div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="key">Setting Key</label>
                        <input id="key" name="key" type="text" class="form-control @error('key') is-invalid @enderror" value="{{ old('key', $setting->key ?? '') }}" placeholder="e.g. platform.support_email" maxlength="255" @if($setting) readonly @endif required>
                        @error('key')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">Unique identifier. Cannot be changed after creation.</small>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="description">Description</label>
                        <input id="description" name="description" type="text" class="form-control @error('description') is-invalid @enderror" value="{{ old('description', $setting->description ?? '') }}" placeholder="e.g. Public support email shown in the application">
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-check">
                            <input type="hidden" name="is_secret" value="0">
                            <input type="checkbox" name="is_secret" value="1" class="form-check-input" @checked(old('is_secret', $setting->is_secret ?? false)) @if($setting) disabled @endif>
                            <span class="form-check-label">Protected secret (encrypted at rest)</span>
                        </label>
                        @if($setting)<input type="hidden" name="is_secret" value="{{ (int) $setting->is_secret }}">@endif
                        <small class="form-hint">Classification cannot be changed after creation. Secrets are never shown again; enter a new value to rotate.</small>
                    </div>
                    <div class="col-12">
                        <label class="form-label {{ $setting && $setting->is_secret ? '' : 'required' }}" for="value">{{ $setting && $setting->is_secret ? 'Replacement Secret (optional)' : 'Setting Value' }}</label>
                        @if($setting && $setting->is_secret)
                            <input id="value" name="value" type="password" autocomplete="new-password" class="form-control @error('value') is-invalid @enderror" placeholder="Leave blank to keep existing secret">
                        @else
                            <textarea id="value" name="value" rows="5" class="form-control font-monospace @error('value') is-invalid @enderror" placeholder='Examples: "support@example.com", true, 30, {"mode":"standard"}' required>{{ old('value', $setting && !$setting->is_secret ? $setting->value : '') }}</textarea>
                        @endif
                        @error('value')<div class="invalid-feedback">{{ $message }}</div>@else<small class="form-hint">For general settings, enter valid JSON. For a plain string, include double quotes. For secrets, enter the raw secret text without JSON quotes.</small>@enderror
                    </div>
                </div></div>
                <div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('platform.settings') }}" class="btn">Cancel</a><button type="submit" class="btn btn-primary">{{ $setting ? 'Save Changes' : 'Create Setting' }}</button></div>
            </div>
        </form>
    </div></div>
@endsection
