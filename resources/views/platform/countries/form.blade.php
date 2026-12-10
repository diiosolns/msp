@extends('layouts.platform')
@section('title', $record ? 'Edit Country' : 'Create Country')
@section('content')
    @include('platform.settings.partials.header', ['title' => $record ? 'Edit Country' : 'Create Country', 'description' => 'Manage country reference data and international dialing prefixes.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <form method="POST" action="{{ $record ? route('platform.countries.update', $record->id) : route('platform.countries.store') }}">
            @csrf
            @if($record) @method('PUT') @endif
            <div class="card">
                <div class="card-header"><h3 class="card-title">Country Details</h3></div>
                <div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="iso2">ISO 2 Code</label><input id="iso2" name="iso2" class="form-control @error('iso2') is-invalid @enderror" value="{{ old('iso2', $record->iso2 ?? '') }}" placeholder="e.g. TZ" maxlength="2" required><small class="form-hint">Two-letter ISO 3166-1 alpha-2 code.</small>@error('iso2')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="iso3">ISO 3 Code</label><input id="iso3" name="iso3" class="form-control @error('iso3') is-invalid @enderror" value="{{ old('iso3', $record->iso3 ?? '') }}" placeholder="e.g. TZA" maxlength="3" required><small class="form-hint">Three-letter ISO 3166-1 alpha-3 code.</small>@error('iso3')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="name">Country Name</label><input id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $record->name ?? '') }}" placeholder="e.g. Tanzania" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="dial_code">Dial Code</label><input id="dial_code" name="dial_code" class="form-control @error('dial_code') is-invalid @enderror" value="{{ old('dial_code', $record->dial_code ?? '') }}" placeholder="e.g. +255"><small class="form-hint">Include the plus sign and digits only.</small>@error('dial_code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>

                </div></div>
                <div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('platform.countries.index') }}" class="btn">Cancel</a><button type="submit" class="btn btn-primary">{{ $record ? 'Save Changes' : 'Create Country' }}</button></div>
            </div>
        </form>
    </div></div>
@endsection
