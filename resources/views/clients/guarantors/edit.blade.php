@extends('layouts.tenant')
@section('title', 'Edit Guarantor')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Guarantors</div>
                <h2 class="page-title">Edit Guarantor</h2>
                <div class="text-secondary mt-1">Update guarantor information and client association.</div>
            </div>
            <div class="col-auto ms-auto d-print-none"><a href="{{ route('clients.guarantors.show', $record->id) }}" class="btn btn-outline-secondary">Back to Details</a></div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger"><strong>Please correct the following errors.</strong>
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
<div class="row justify-content-center"><div class="col-xl-10">
<form method="POST" action="{{ route('clients.guarantors.update', $record->id) }}">
    @csrf
    @method('PUT')

<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Guarantor Details</h3></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="client_id">Associated Client @if (!$canLeaveUnassigned)<span class="text-danger">*</span>@endif</label>
                <select name="client_id" id="client_id" class="form-select @error('client_id') is-invalid @enderror" @if (!$canLeaveUnassigned) required @endif>
                    <option value="">{{ $canLeaveUnassigned ? 'Not assigned to a client' : 'Select a client' }}</option>
                    @foreach ($clients as $client)
                        @php($clientLabel = trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: $client->business_name ?: 'Unnamed client')
                        <option value="{{ $client->id }}" @selected((string) old('client_id', $record->client_id ?? request('client_id')) === (string) $client->id)>
                            {{ $client->client_number }} — {{ $clientLabel }}
                        </option>
                    @endforeach
                </select>
                @error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <small class="form-hint">Only clients in your accessible branches are listed. For large client lists, add server-side search.</small>
            </div>
            <div class="col-md-6">
                <label class="form-label required" for="full_name">Full Name</label>
                <input id="full_name" name="full_name" type="text" maxlength="255" required value="{{ old('full_name', $record->full_name ?? '') }}" class="form-control @error('full_name') is-invalid @enderror" placeholder="e.g. Asha Juma">
                @error('full_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label required" for="phone">Phone Number</label>
                <input id="phone" name="phone" type="tel" maxlength="50" required value="{{ old('phone', $record->phone ?? '') }}" class="form-control @error('phone') is-invalid @enderror" placeholder="e.g. +255 7XX XXX XXX">
                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="identity_number">Identity Number / Reference (optional)</label>
                <input id="identity_number" name="identity_number" type="password" autocomplete="off" maxlength="150" value="" class="form-control @error('identity_number') is-invalid @enderror" placeholder="{{ isset($record) ? 'Leave blank to retain existing reference' : 'Enter identity reference' }}">
                @error('identity_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <small class="form-hint">The application stores only a keyed hash, not the original identity number. @if(isset($record)) Blank retains the existing hash. @endif</small>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="relationship">Relationship to Client</label>
                <x-ui.select name="relationship" id="relationship" :options="\App\Support\FormOptions::relationships()" :value="old('relationship', $record->relationship ?? '')" searchable other placeholder="Select relationship…" other-placeholder="Type the relationship" />
                @error('relationship')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="occupation">Occupation</label>
                <input id="occupation" name="occupation" type="text" maxlength="255" value="{{ old('occupation', $record->occupation ?? '') }}" class="form-control @error('occupation') is-invalid @enderror" placeholder="e.g. Retail Trader">
                @error('occupation')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="monthly_income">Monthly Income (TZS)</label>
                <div class="input-group">
                    <span class="input-group-text">TZS</span>
                    <input id="monthly_income" name="monthly_income" type="number" min="0" step="0.0001" value="{{ old('monthly_income', $record->monthly_income ?? '') }}" class="form-control @error('monthly_income') is-invalid @enderror" placeholder="0.00">
                    @error('monthly_income')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label required" for="status">Status</label>
                <select id="status" name="status" required class="form-select @error('status') is-invalid @enderror">
                    <option value="active" @selected(old('status', $record->status ?? 'active') === 'active')>Active</option>
                    <option value="inactive" @selected(old('status', $record->status ?? 'active') === 'inactive')>Inactive</option>
                </select>
                @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label class="form-label" for="address">Address</label>
                <textarea id="address" name="address" rows="3" maxlength="5000" class="form-control @error('address') is-invalid @enderror" placeholder="Enter guarantor's address">{{ old('address', $record->address ?? '') }}</textarea>
                @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-end gap-2">
        <a href="{{ isset($record) ? route('clients.guarantors.show', $record->id) : route('clients.guarantors.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ isset($record) ? 'Save Changes' : 'Register Guarantor' }}</button>
    </div>
</div>
</form></div></div>
</div></div>
@endsection
