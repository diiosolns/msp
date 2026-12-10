@extends('layouts.tenant')

@section('title', 'Edit Client')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients</div>
                <h2 class="page-title">Edit Client</h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="{{ route('clients.index') }}" class="btn btn-outline-secondary">
                    Back to Clients
                </a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="mb-3 text-secondary small">
                    Client Number: <strong>{{ $record->client_number }}</strong>
                </div>
                <form method="POST" action="{{ route('clients.update', $record) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    @if ($errors->any())
                        <div class="alert alert-danger" role="alert">
                            <h4 class="alert-title">Please correct the following errors:</h4>
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="card">
                        <div class="card-header">
                            <div>
                                <h3 class="card-title">Edit Client Details</h3>
                                <p class="card-subtitle">
                                    Update the client's personal, contact and identification details.
                                </p>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="space-y">

                                {{-- Client Classification --}}
                                <div>
                                    <h4 class="mb-3">Client Classification</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="branch_id" class="form-label required">Branch</label>
                                            <select name="branch_id" id="branch_id"
                                                class="form-select js-tabler-select @error('branch_id') is-invalid @enderror" required>
                                                <option value="">Select Branch</option>
                                                @foreach ($branches ?? [] as $branch)
                                                    <option value="{{ $branch->id }}"
                                                        @selected(old('branch_id', $record->branch_id) == $branch->id)>
                                                        {{ $branch->name }} ({{ $branch->code }})
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('branch_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="client_type" class="form-label required">Client Type</label>
                                            <select name="client_type" id="client_type"
                                                class="form-select js-tabler-select @error('client_type') is-invalid @enderror" required>
                                                <option value="">Select Client Type</option>
                                                <option value="individual" @selected(old('client_type', $record->client_type) === 'individual')>Individual</option>
                                                <option value="business" @selected(old('client_type', $record->client_type) === 'business')>Business</option>
                                            </select>
                                            @error('client_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Personal Information --}}
                                <div>
                                    <h4 class="mb-3">Personal Information</h4>
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label for="first_name" class="form-label required">First Name</label>
                                            <input type="text" name="first_name" id="first_name"
                                                class="form-control @error('first_name') is-invalid @enderror"
                                                value="{{ old('first_name', $record->first_name) }}" placeholder="Enter first name"
                                                autocomplete="given-name" required>
                                            @error('first_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-4">
                                            <label for="middle_name" class="form-label">Middle Name</label>
                                            <input type="text" name="middle_name" id="middle_name"
                                                class="form-control @error('middle_name') is-invalid @enderror"
                                                value="{{ old('middle_name', $record->middle_name) }}" placeholder="Enter middle name">
                                            @error('middle_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-4">
                                            <label for="last_name" class="form-label required">Last Name</label>
                                            <input type="text" name="last_name" id="last_name"
                                                class="form-control @error('last_name') is-invalid @enderror"
                                                value="{{ old('last_name', $record->last_name) }}" placeholder="Enter last name"
                                                autocomplete="family-name" required>
                                            @error('last_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-4">
                                            <label for="gender" class="form-label required">Gender</label>
                                            <select name="gender" id="gender"
                                                class="form-select js-tabler-select @error('gender') is-invalid @enderror" required>
                                                <option value="">Select Gender</option>
                                                <option value="male" @selected(old('gender', $record->gender) === 'male')>Male</option>
                                                <option value="female" @selected(old('gender', $record->gender) === 'female')>Female</option>
                                            </select>
                                            @error('gender') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-4">
                                            <label for="date_of_birth" class="form-label">Date of Birth</label>
                                            <input type="date" name="date_of_birth" id="date_of_birth"
                                                class="form-control @error('date_of_birth') is-invalid @enderror"
                                                value="{{ old('date_of_birth', $record->date_of_birth?->format('Y-m-d')) }}" max="{{ date('Y-m-d') }}">
                                            @error('date_of_birth') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-4">
                                            <label for="marital_status" class="form-label">Marital Status</label>
                                            <select name="marital_status" id="marital_status"
                                                class="form-select js-tabler-select @error('marital_status') is-invalid @enderror">
                                                <option value="">Select Marital Status</option>
                                                @foreach (['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed'] as $value => $label)
                                                    <option value="{{ $value }}" @selected(old('marital_status', $record->marital_status) === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            @error('marital_status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="nationality" class="form-label">Nationality</label>
                                            <input type="text" name="nationality" id="nationality"
                                                class="form-control @error('nationality') is-invalid @enderror"
                                                value="{{ old('nationality', $record->nationality) }}" placeholder="Enter nationality">
                                            @error('nationality') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="business_name" class="form-label">Business Name</label>
                                            <input type="text" name="business_name" id="business_name"
                                                class="form-control @error('business_name') is-invalid @enderror"
                                                value="{{ old('business_name', $record->business_name) }}" placeholder="Enter business name, if applicable">
                                            @error('business_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Contact Information --}}
                                <div>
                                    <h4 class="mb-3">Contact Information</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="phone" class="form-label required">Primary Phone Number</label>
                                            <input type="tel" name="phone" id="phone"
                                                class="form-control @error('phone') is-invalid @enderror"
                                                value="{{ old('phone', $record->phone) }}" placeholder="e.g. 0712345678"
                                                autocomplete="tel" required>
                                            @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="alternate_phone" class="form-label">Alternate Phone Number</label>
                                            <input type="tel" name="alternate_phone" id="alternate_phone"
                                                class="form-control @error('alternate_phone') is-invalid @enderror"
                                                value="{{ old('alternate_phone', $record->alternate_phone) }}" placeholder="Enter alternate phone">
                                            @error('alternate_phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="email" class="form-label">Email Address</label>
                                            <input type="email" name="email" id="email"
                                                class="form-control @error('email') is-invalid @enderror"
                                                value="{{ old('email', $record->email) }}" placeholder="client@example.com"
                                                autocomplete="email">
                                            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Identification --}}
                                <div>
                                    <h4 class="mb-3">Identification & KYC</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="identification_type" class="form-label">Identification Type</label>
                                            <select name="identification_type" id="identification_type"
                                                class="form-select js-tabler-select @error('identification_type') is-invalid @enderror">
                                                <option value="">Select Identification Type</option>
                                                <option value="national_id" @selected(old('identification_type', $record->identification_type) === 'national_id')>National ID (NIDA)</option>
                                                <option value="passport" @selected(old('identification_type', $record->identification_type) === 'passport')>Passport</option>
                                                <option value="driving_license" @selected(old('identification_type', $record->identification_type) === 'driving_license')>Driving License</option>
                                                <option value="voter_id" @selected(old('identification_type', $record->identification_type) === 'voter_id')>Voter ID</option>
                                                <option value="other" @selected(old('identification_type', $record->identification_type) === 'other')>Other</option>
                                            </select>
                                            @error('identification_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="identification_number" class="form-label">Identification Number</label>
                                            <input type="text" name="identification_number" id="identification_number"
                                                class="form-control @error('identification_number') is-invalid @enderror"
                                                value="{{ old('identification_number', $record->identification_number) }}" placeholder="Enter identification number">
                                            @error('identification_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Residential Address --}}
                                <div>
                                    <h4 class="mb-3">Residential Address</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="region" class="form-label">Region</label>
                                            <input type="text" name="region" id="region"
                                                class="form-control @error('region') is-invalid @enderror"
                                                value="{{ old('region', $record->clientAddresses->firstWhere('is_primary',true)?->region) }}" placeholder="Enter region">
                                            @error('region') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="district" class="form-label">District</label>
                                            <input type="text" name="district" id="district"
                                                class="form-control @error('district') is-invalid @enderror"
                                                value="{{ old('district', $record->clientAddresses->firstWhere('is_primary',true)?->district) }}" placeholder="Enter district">
                                            @error('district') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="ward" class="form-label">Ward</label>
                                            <input type="text" name="ward" id="ward"
                                                class="form-control @error('ward') is-invalid @enderror"
                                                value="{{ old('ward', $record->clientAddresses->firstWhere('is_primary',true)?->ward) }}" placeholder="Enter ward">
                                            @error('ward') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="street" class="form-label">Street / Village</label>
                                            <input type="text" name="street" id="street"
                                                class="form-control @error('street') is-invalid @enderror"
                                                value="{{ old('street', $record->clientAddresses->firstWhere('is_primary',true)?->street) }}" placeholder="Enter street or village">
                                            @error('street') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-12">
                                            <label for="address" class="form-label">Physical Address</label>
                                            <textarea name="address" id="address" rows="2"
                                                class="form-control @error('address') is-invalid @enderror"
                                                placeholder="Enter physical address or landmarks">{{ old('address', $record->clientAddresses->firstWhere('is_primary',true)?->address_line) }}</textarea>
                                            @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                <div class="mb-3"><label class="form-label">Address Country</label><select class="form-select js-tabler-select" name="country_code"><option value="TZ" @selected(old('country_code', $record->clientAddresses->firstWhere('is_primary',true)?->country_code ?? 'TZ')==='TZ')>Tanzania</option><option value="KE" @selected(old('country_code')==='KE')>Kenya</option><option value="UG" @selected(old('country_code')==='UG')>Uganda</option><option value="RW" @selected(old('country_code')==='RW')>Rwanda</option><option value="BI" @selected(old('country_code')==='BI')>Burundi</option><option value="BW" @selected(old('country_code')==='BW')>Botswana</option><option value="OTHER" disabled>Other (extend list as required)</option></select></div>
                                {{-- Employment --}}
                                <div>
                                    <h4 class="mb-3">Employment & Income Information</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="occupation" class="form-label">Occupation</label>
                                            <input type="text" name="occupation" id="occupation"
                                                class="form-control @error('occupation') is-invalid @enderror"
                                                value="{{ old('occupation', $record->occupation) }}" placeholder="Enter occupation">
                                            @error('occupation') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="employer_name" class="form-label">Employer / Business</label>
                                            <input type="text" name="employer_name" id="employer_name"
                                                class="form-control @error('employer_name') is-invalid @enderror"
                                                value="{{ old('employer_name', $record->clientEmployment->first()?->employer_name) }}" placeholder="Enter employer or business">
                                            @error('employer_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>

                                        <div class="col-md-6"><label class="form-label">Employment Type</label><select name="employment_type" class="form-select js-tabler-select"><option value="employed">Employed</option><option value="self_employed">Self-employed</option><option value="contract">Contract</option><option value="other">Other</option></select></div>
                                        <div class="col-md-6">
                                            <label for="monthly_income" class="form-label">Estimated Monthly Income (TZS)</label>
                                            <input type="number" name="monthly_income" id="monthly_income"
                                                class="form-control @error('monthly_income') is-invalid @enderror"
                                                value="{{ old('monthly_income', $record->monthly_income) }}" min="0" step="0.01"
                                                placeholder="0.00">
                                            @error('monthly_income') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Multiple Next of Kin --}}
                                <div>@include('clients.partials.next-of-kin-fields')</div>

                                <hr class="my-4">

                                {{-- Additional Information --}}
                                <div>
                                    <h4 class="mb-3">Additional Information</h4>
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label for="notes" class="form-label">Remarks / Notes</label>
                                            <textarea name="notes" id="notes" rows="3"
                                                class="form-control @error('notes') is-invalid @enderror"
                                                placeholder="Enter any additional information">{{ old('notes', $record->notes) }}</textarea>
                                            @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <div class="card-footer">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div class="text-secondary small">
                                    Fields marked with * are required.
                                </div>
                                <div class="btn-list">
                                    <a href="{{ route('clients.show', $record) }}" class="btn btn-outline-secondary">
                                        Cancel
                                    </a>
                                    <button type="submit" class="btn btn-primary">
                                        Save Changes
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<link href="{{ asset('assets/libs/tom-select/dist/css/tom-select.bootstrap5.min.css') }}" rel="stylesheet">
<script src="{{ asset('assets/libs/tom-select/dist/js/tom-select.complete.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const initialize = (root = document) => {
        if (!window.TomSelect) return;
        root.querySelectorAll('select.js-kin-select, select.js-tabler-select').forEach(el => {
            if (!el.tomselect) new TomSelect(el, { create: false, allowEmptyOption: true, maxOptions: 250 });
        });
    };
    const container = document.getElementById('kin-rows');
    let nextIndex = Math.max(0, ...Array.from(container.querySelectorAll('.kin-row')).map(el => Number(el.dataset.row) || 0)) + 1;
    const renumber = () => container.querySelectorAll('.kin-title').forEach((el, i) => { el.textContent = `Contact ${i + 1}`; });
    initialize();
    document.getElementById('add-kin').addEventListener('click', () => {
        const fragment = document.getElementById('kin-template').innerHTML.replaceAll('__INDEX__', String(nextIndex));
        const wrapper = document.createElement('div'); wrapper.innerHTML = fragment;
        const row = wrapper.firstElementChild; row.dataset.row = nextIndex++;
        container.appendChild(row); initialize(row); renumber();
    });
    container.addEventListener('click', event => {
        const button = event.target.closest('.remove-kin'); if (!button) return;
        const row = button.closest('.kin-row');
        row.querySelectorAll('select').forEach(el => el.tomselect?.destroy());
        row.remove(); renumber();
    });
});
</script>

@endsection
