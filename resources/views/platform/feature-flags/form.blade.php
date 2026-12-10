@extends('layouts.platform')
@section('title', $record ? 'Edit Feature Flag' : 'Create Feature Flag')
@section('content')
    @include('platform.settings.partials.header', ['title' => $record ? 'Edit Feature Flag' : 'Create Feature Flag', 'description' => 'Manage globally available features used by subscription plan entitlements.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <form method="POST" action="{{ $record ? route('platform.feature-flags.update', $record->id) : route('platform.feature-flags.store') }}">
            @csrf
            @if($record) @method('PUT') @endif
            <div class="card">
                <div class="card-header"><h3 class="card-title">Feature Flag Details</h3></div>
                <div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="code">Feature Code</label><input id="code" name="code" class="form-control @error('code') is-invalid @enderror" value="{{ old('code', $record->code ?? '') }}" placeholder="e.g. LOAN_APPROVALS" required><small class="form-hint">Stable identifier used by plans and application feature gates.</small>@error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="name">Feature Name</label><input id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $record->name ?? '') }}" placeholder="e.g. Loan Approvals" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><label class="form-label" for="configuration">JSON Configuration</label><textarea id="configuration" name="configuration" rows="5" class="form-control font-monospace @error('configuration') is-invalid @enderror" placeholder='e.g. {"approval_levels": 2}'>{{ old('configuration', $record->configuration ?? '') }}</textarea><small class="form-hint">Optional valid JSON object or array. Do not store credentials here.</small>@error('configuration')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><input type="hidden" name="enabled" value="0"><label class="form-check"><input type="checkbox" name="enabled" value="1" class="form-check-input" @checked(old('enabled', $record->enabled ?? false))><span class="form-check-label">Globally enabled</span></label><small class="form-hint">Enabling a flag does not automatically grant it to every plan.</small></div>

                </div></div>
                <div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('platform.feature-flags.index') }}" class="btn">Cancel</a><button type="submit" class="btn btn-primary">{{ $record ? 'Save Changes' : 'Create Feature Flag' }}</button></div>
            </div>
        </form>
    </div></div>
@endsection
