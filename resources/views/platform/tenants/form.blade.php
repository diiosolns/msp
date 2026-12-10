
@extends('layouts.app')

@section('title', $tenant ? 'Edit Institution' : 'Register Institution')

@section('content')
    @php
        $isEdit = !empty($tenant);

        $identityFields = [
            'code' => [
                'label' => 'Institution Code',
                'placeholder' => 'e.g. INST-TZ-00001',
                'hint' => 'A unique internal identifier for the institution.',
                'required' => true,
            ],
            'slug' => [
                'label' => 'URL Slug',
                'placeholder' => 'e.g. nizy-microfinance',
                'hint' => 'Use lowercase letters, numbers, and hyphens only.',
                'required' => true,
            ],
            'legal_name' => [
                'label' => 'Legal Name',
                'placeholder' => 'e.g. Nizy Microfinance Limited',
                'hint' => 'Enter the institution name as registered with the relevant authority.',
                'required' => true,
            ],
            'trading_name' => [
                'label' => 'Trading Name',
                'placeholder' => 'e.g. Nizy Finance',
                'hint' => 'The name used for day-to-day business operations, if different.',
                'required' => false,
            ],
            'registration_number' => [
                'label' => 'Registration Number',
                'placeholder' => 'e.g. 123456789',
                'hint' => 'Business registration or incorporation number.',
                'required' => false,
            ],
            'tax_number' => [
                'label' => 'Tax Identification Number (TIN)',
                'placeholder' => 'e.g. 123-456-789',
                'hint' => 'Enter the tax identification number issued to the institution.',
                'required' => false,
            ],
            'license_number' => [
                'label' => 'Licence Number',
                'placeholder' => 'e.g. MFI/2026/001',
                'hint' => 'Enter the applicable financial services licence number.',
                'required' => false,
            ],
        ];

        $contactFields = [
            'email' => [
                'label' => 'Official Email Address',
                'type' => 'email',
                'placeholder' => 'e.g. info@example.co.tz',
                'required' => true,
            ],
            'phone' => [
                'label' => 'Contact Phone Number',
                'type' => 'tel',
                'placeholder' => 'e.g. +255 712 345 678',
                'required' => false,
            ],
            'country_code' => [
                'label' => 'Country Code',
                'type' => 'text',
                'placeholder' => 'e.g. TZ',
                'default' => 'TZ',
                'hint' => 'Use the ISO 3166-1 alpha-2 country code.',
                'required' => true,
            ],
            'currency_code' => [
                'label' => 'Currency Code',
                'type' => 'text',
                'placeholder' => 'e.g. TZS',
                'default' => 'TZS',
                'hint' => 'Use the ISO 4217 currency code.',
                'required' => true,
            ],
            'timezone' => [
                'label' => 'Timezone',
                'type' => 'text',
                'placeholder' => 'e.g. Africa/Dar_es_Salaam',
                'default' => 'Africa/Dar_es_Salaam',
                'hint' => 'Use a valid IANA timezone identifier.',
                'required' => true,
            ],
        ];
    @endphp

    <!-- Page Header -->
    <div class="page-header d-print-none">
        <div class="container-xl">
            <div class="row g-2 align-items-center">
                <div class="col">
                    <div class="page-pretitle">
                        Platform Administration / Institution Management
                    </div>

                    <h2 class="page-title">
                        {{ $isEdit ? 'Edit Institution' : 'Register Institution' }}
                    </h2>

                    <div class="text-secondary mt-1">
                        {{ $isEdit
                            ? 'Update institution registration, contact, and operational details.'
                            : 'Register a new financial institution on the Microfinance Management Platform.'
                        }}
                    </div>
                </div>

                <div class="col-auto ms-auto">
                    <a
                        href="{{ route('platform.tenants.index') }}"
                        class="btn btn-outline-secondary"
                    >
                        Back to Institutions
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Page Content -->
    <div class="page-body">
        <div class="container-xl">

            @include('platform.partials.tenant-navigation')
            @include('platform.partials.tenant-alerts')

            <form
                method="POST"
                action="{{ $isEdit
                    ? route('platform.tenants.update', $tenant->id)
                    : route('platform.tenants.store')
                }}"
            >
                @csrf

                @if($isEdit)
                    @method('PUT')
                @endif

                <!-- Institution Identity -->
                <div class="card mb-3">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">
                                Institution Identity
                            </h3>

                            <div class="text-secondary small mt-1">
                                Provide the institution's official registration
                                and identification details.
                            </div>
                        </div>
                    </div>

                    <div class="card-body">
                        <div class="row g-3">

                            @foreach($identityFields as $field => $config)
                                <div class="col-md-6">
                                    <label
                                        for="{{ $field }}"
                                        class="form-label {{ $config['required'] ? 'required' : '' }}"
                                    >
                                        {{ $config['label'] }}
                                    </label>

                                    <input
                                        type="text"
                                        id="{{ $field }}"
                                        name="{{ $field }}"
                                        class="form-control @error($field) is-invalid @enderror"
                                        value="{{ old($field, $tenant?->$field ?? '') }}"
                                        placeholder="{{ $config['placeholder'] }}"
                                        maxlength="255"
                                        @if($config['required']) required @endif
                                    >

                                    @error($field)
                                        <div class="invalid-feedback">
                                            {{ $message }}
                                        </div>
                                    @else
                                        <small class="form-hint">
                                            {{ $config['hint'] }}
                                        </small>
                                    @enderror
                                </div>
                            @endforeach

                            <!-- Institution Type -->
                            <div class="col-md-6">
                                <label for="institution_type" class="form-label required">
                                    Institution Type
                                </label>

                                <input
                                    type="text"
                                    id="institution_type"
                                    name="institution_type"
                                    class="form-control @error('institution_type') is-invalid @enderror"
                                    value="{{ old('institution_type', $tenant->institution_type ?? '') }}"
                                    placeholder="e.g. Microfinance Institution"
                                    maxlength="255"
                                    required
                                >

                                @error('institution_type')
                                    <div class="invalid-feedback">
                                        {{ $message }}
                                    </div>
                                @else
                                    <small class="form-hint">
                                        Specify the institution category as recognized
                                        by the platform, such as a microfinance institution
                                        or savings and credit cooperative.
                                    </small>
                                @enderror
                            </div>

                            <!-- Licence Expiry -->
                            <div class="col-md-6">
                                <label for="license_expiry" class="form-label">
                                    Licence Expiry Date
                                </label>

                                <input
                                    type="date"
                                    id="license_expiry"
                                    name="license_expiry"
                                    class="form-control @error('license_expiry') is-invalid @enderror"
                                    value="{{ old('license_expiry', $tenant->license_expiry ?? '') }}"
                                >

                                @error('license_expiry')
                                    <div class="invalid-feedback">
                                        {{ $message }}
                                    </div>
                                @else
                                    <small class="form-hint">
                                        Enter the expiry date of the institution's
                                        operating licence, where applicable.
                                    </small>
                                @enderror
                            </div>

                        </div>
                    </div>
                </div>

                <!-- Contact and Localization -->
                <div class="card mb-3">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">
                                Contact and Localization
                            </h3>

                            <div class="text-secondary small mt-1">
                                Configure the institution's official contact
                                information and regional settings.
                            </div>
                        </div>
                    </div>

                    <div class="card-body">
                        <div class="row g-3">

                            @foreach($contactFields as $field => $config)
                                <div class="col-md-6">
                                    <label
                                        for="{{ $field }}"
                                        class="form-label {{ $config['required'] ? 'required' : '' }}"
                                    >
                                        {{ $config['label'] }}
                                    </label>

                                    <input
                                        type="{{ $config['type'] }}"
                                        id="{{ $field }}"
                                        name="{{ $field }}"
                                        class="form-control @error($field) is-invalid @enderror"
                                        value="{{ old($field, $tenant?->$field ?? ($config['default'] ?? '')) }}"
                                        placeholder="{{ $config['placeholder'] }}"
                                        maxlength="255"
                                        @if($config['required']) required @endif
                                    >

                                    @error($field)
                                        <div class="invalid-feedback">
                                            {{ $message }}
                                        </div>
                                    @else
                                        @if(!empty($config['hint']))
                                            <small class="form-hint">
                                                {{ $config['hint'] }}
                                            </small>
                                        @endif
                                    @enderror
                                </div>
                            @endforeach

                            <!-- Physical Address -->
                            <div class="col-12">
                                <label for="address" class="form-label">
                                    Physical / Postal Address
                                </label>

                                <textarea
                                    id="address"
                                    name="address"
                                    class="form-control @error('address') is-invalid @enderror"
                                    rows="3"
                                    placeholder="e.g. Plot 25, Nyerere Road, P.O. Box 1234, Dar es Salaam, Tanzania"
                                >{{ old('address', $tenant->address ?? '') }}</textarea>

                                @error('address')
                                    <div class="invalid-feedback">
                                        {{ $message }}
                                    </div>
                                @else
                                    <small class="form-hint">
                                        Include the street, building or plot number,
                                        city, and postal address where applicable.
                                    </small>
                                @enderror
                            </div>

                        </div>
                    </div>
                </div>

                <!-- Institution Status -->
                <div class="card mb-3">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">
                                Institution Status
                            </h3>

                            <div class="text-secondary small mt-1">
                                Define the institution's current operational status.
                            </div>
                        </div>
                    </div>

                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="status" class="form-label required">
                                    Status
                                </label>

                                <select
                                    id="status"
                                    name="status"
                                    class="form-select @error('status') is-invalid @enderror"
                                    required
                                >
                                    @php
                                        $selectedStatus = old(
                                            'status',
                                            $tenant->status ?? 'pending'
                                        );
                                    @endphp

                                    <option value="pending" @selected($selectedStatus === 'pending')>
                                        Pending
                                    </option>

                                    <option value="active" @selected($selectedStatus === 'active')>
                                        Active
                                    </option>

                                    <option value="suspended" @selected($selectedStatus === 'suspended')>
                                        Suspended
                                    </option>

                                    <option value="inactive" @selected($selectedStatus === 'inactive')>
                                        Inactive
                                    </option>
                                </select>

                                @error('status')
                                    <div class="invalid-feedback">
                                        {{ $message }}
                                    </div>
                                @else
                                    <small class="form-hint">
                                        Select Pending for institutions awaiting
                                        onboarding approval. Use Active only when
                                        the institution is authorized to operate.
                                    </small>
                                @enderror
                            </div>
                        </div>

                        <div class="alert alert-info mt-3 mb-0" role="alert">
                            <strong>Administrative Note:</strong>
                            Institution activation should follow completion of
                            the required registration, verification, and
                            onboarding procedures.
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="card">
                    <div class="card-footer d-flex justify-content-end gap-2">
                        <a
                            href="{{ route('platform.tenants.index') }}"
                            class="btn btn-outline-secondary"
                        >
                            Cancel
                        </a>

                        <button type="submit" class="btn btn-primary">
                            {{ $isEdit ? 'Save Changes' : 'Register Institution' }}
                        </button>
                    </div>
                </div>

            </form>
        </div>
    </div>
@endsection
