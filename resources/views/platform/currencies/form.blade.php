@extends('layouts.platform')
@section('title', $record ? 'Edit Currency' : 'Create Currency')
@section('content')
    @include('platform.settings.partials.header', ['title' => $record ? 'Edit Currency' : 'Create Currency', 'description' => 'Maintain currencies supported by the platform and billing system.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.settings.partials.navigation')
        @include('platform.settings.partials.alerts')
        <form method="POST" action="{{ $record ? route('platform.currencies.update', $record->id) : route('platform.currencies.store') }}">
            @csrf
            @if($record) @method('PUT') @endif
            <div class="card">
                <div class="card-header"><h3 class="card-title">Currency Details</h3></div>
                <div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="code">ISO Currency Code</label><input id="code" name="code" class="form-control @error('code') is-invalid @enderror" value="{{ old('code', $record->code ?? '') }}" placeholder="e.g. TZS" maxlength="3" required><small class="form-hint">Three uppercase ISO 4217 letters.</small>@error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="name">Currency Name</label><input id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $record->name ?? '') }}" placeholder="e.g. Tanzanian Shilling" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="symbol">Symbol</label><input id="symbol" name="symbol" class="form-control @error('symbol') is-invalid @enderror" value="{{ old('symbol', $record->symbol ?? '') }}" placeholder="e.g. TSh" maxlength="20">@error('symbol')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="decimal_places">Decimal Places</label><input id="decimal_places" name="decimal_places" type="number" min="0" max="8" class="form-control @error('decimal_places') is-invalid @enderror" value="{{ old('decimal_places', $record->decimal_places ?? 2) }}" placeholder="e.g. 2" required><small class="form-hint">How many fractional digits are displayed (0–8).</small>@error('decimal_places')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check"><input type="checkbox" name="active" value="1" class="form-check-input" @checked(old('active', $record->active ?? false))><span class="form-check-label">Active for new use</span></label></div>

                </div></div>
                <div class="card-footer d-flex justify-content-end gap-2"><a href="{{ route('platform.currencies.index') }}" class="btn">Cancel</a><button type="submit" class="btn btn-primary">{{ $record ? 'Save Changes' : 'Create Currency' }}</button></div>
            </div>
        </form>
    </div></div>
@endsection
