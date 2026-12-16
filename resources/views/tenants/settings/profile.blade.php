@extends('layouts.app')
@section('title','Institution Profile')
@section('content')
<div class="page-body"><div class="container-xl">
    <div class="page-header d-print-none mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Institution profile</h2><div class="text-secondary mt-1">Identity, contact details and verified domains</div></div></div></div>
    @include('tenants.partials.navigation') @include('tenants.partials.alerts')
    <div class="row row-cards">
        <div class="col-lg-8"><form method="POST" action="{{ route('tenant.settings.profile.update') }}" enctype="multipart/form-data" class="card">@csrf @method('PUT')
            <div class="card-header"><h3 class="card-title">Institution details</h3></div>
            <div class="card-body"><div class="row g-3">
                <div class="col-md-6"><label class="form-label">Registered legal name</label><input class="form-control" value="{{ $institution->legal_name }}" disabled><small class="form-hint">Legal identity is managed by the platform administrator.</small></div>
                <div class="col-md-6"><label class="form-label">Institution code</label><input class="form-control" value="{{ $institution->code }}" disabled></div>
                <div class="col-md-6"><label class="form-label">Trading name</label><input placeholder="e.g. Upendo Microfinance" name="trading_name" class="form-control @error('trading_name') is-invalid @enderror" value="{{ old('trading_name',$institution->trading_name) }}"></div>
                <div class="col-md-6"><label class="form-label required">Email</label><input placeholder="e.g. info@upendo.co.tz" type="email" name="email" required class="form-control @error('email') is-invalid @enderror" value="{{ old('email',$institution->email) }}"></div>
                <div class="col-md-6"><label class="form-label">Phone</label><input placeholder="e.g. +255 712 345 678" name="phone" class="form-control" value="{{ old('phone',$institution->phone) }}"></div>
                <div class="col-md-6"><label class="form-label required">Timezone</label><select class="form-select" name="timezone" required>@foreach(DateTimeZone::listIdentifiers() as $zone)<option value="{{ $zone }}" @selected(old('timezone',$institution->timezone)===$zone)>{{ $zone }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label">Address</label><textarea placeholder="e.g. Plot 25, Nyerere Road, Dar es Salaam" name="address" class="form-control" rows="3">{{ old('address',$institution->address) }}</textarea></div>
                <div class="col-md-6"><label class="form-label" for="institution-logo">Logo (PNG, JPG, WebP; max 2 MB)</label><input type="file" id="institution-logo" name="logo" class="form-control @error('logo') is-invalid @enderror" accept="image/png,image/jpeg,image/webp">@error('logo')<div class="invalid-feedback">{{ $message }}</div>@enderror<small class="form-hint">Shown at the top of the menu for everyone in the institution.</small></div>
                <div class="col-md-6">@if($institution->logo_path)<label class="form-label">Current logo</label><img src="{{ \App\Support\Ui\ViewerIdentity::logoUrl($institution) }}" class="msp-logo-preview border rounded p-1" style="max-height:5rem;max-width:12rem;object-fit:contain" alt="Institution logo">@endif</div>
            </div></div>
            <div class="card-footer text-end">@if(app(\App\Services\Tenants\TenantManagementAccess::class)->can('profile', 'update'))<button class="btn btn-primary" type="submit">Save profile</button>@else<span class="text-secondary">Read-only profile.</span>@endif</div>
        </form></div>
        <div class="col-lg-4"><div class="card mb-3"><div class="card-header"><h3 class="card-title">Registration</h3></div><div class="card-body"><dl class="row mb-0"><dt class="col-6">Type</dt><dd class="col-6">{{ $institution->institution_type }}</dd><dt class="col-6">Status</dt><dd class="col-6"><span class="badge bg-blue-lt">{{ $institution->status }}</span></dd><dt class="col-6">Country</dt><dd class="col-6">{{ $institution->country_code }}</dd><dt class="col-6">Currency</dt><dd class="col-6">{{ $institution->currency_code }}</dd><dt class="col-6">License</dt><dd class="col-6">{{ $institution->license_number ?: '—' }}</dd><dt class="col-6">Expires</dt><dd class="col-6">{{ $institution->license_expiry?->format('Y-m-d') ?: '—' }}</dd></dl></div></div>
        <div class="card"><div class="card-header"><h3 class="card-title">Registered domains</h3></div><div class="list-group list-group-flush">@forelse($domains as $domain)<div class="list-group-item"><div class="fw-medium">{{ $domain->domain }} @if($domain->is_primary)<span class="badge bg-blue-lt">Primary</span>@endif</div><div class="text-secondary small">{{ $domain->status }} · {{ $domain->verified_at ? 'Verified' : 'Unverified' }}</div></div>@empty<div class="list-group-item text-secondary">No domains configured.</div>@endforelse</div><div class="card-footer text-secondary small">Domain ownership verification is managed separately.</div></div></div>
    </div>
</div></div>
@endsection
