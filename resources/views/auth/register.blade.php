@extends('layouts.auth')
@section('title', 'Register')
@section('content')
<main class="page page-center" id="content">
    <div class="container container-tight py-4">
        <!-- Logo -->
        <div class="text-center mb-4">
            <a href="{{ route('marketing.home') }}" class="navbar-brand navbar-brand-autodark">
                <span class="fw-bold text-primary fs-1">{{ config('app.name', 'Microfinance SaaS Platform') }}</span>
            </a>
        </div>
        <!-- Registration Form -->
        <form class="card card-md" action="{{ route('register') }}" method="POST" autocomplete="off" novalidate>
            @csrf
            <div class="card-body">
                <h1 class="card-title text-center mb-2">Create Your Account</h1>
                <p class="text-secondary text-center mb-4">Register your institution to get started with our Microfinance Management Platform.</p>
                <!-- General Errors -->
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <strong>Registration failed!</strong>
                        <p class="mb-0">Please correct the highlighted fields below.</p>
                        @foreach ($errors->get('registration') as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif
                <!-- Institution Name -->
                <div class="mb-3">
                    <label class="form-label" for="institution-name">Institution Name <span class="text-danger">*</span></label>
                    <input type="text" name="institution_name" id="institution-name"
                        class="form-control @error('institution_name') is-invalid @enderror"
                        placeholder="Enter institution name" value="{{ old('institution_name') }}" required>
                    @error('institution_name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <!-- Institution Type -->
                <div class="mb-3">
                    <label class="form-label" for="institution-type">Institution Type <span class="text-danger">*</span></label>
                    <select name="institution_type" id="institution-type"
                        class="form-select @error('institution_type') is-invalid @enderror" required>
                        <option value="">Select institution type</option>
                        @foreach(\App\Support\InstitutionOptions::types() as $value => $label)
                            <option value="{{ $value }}" @selected(old('institution_type') == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('institution_type')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <!-- Country, currency and timezone (Phase 9E) -->
                <div class="row g-2 mb-3">
                    @foreach([
                        'country_code' => ['Country', \App\Support\InstitutionOptions::countries(), \App\Support\InstitutionOptions::DEFAULT_COUNTRY, 'col-sm-6', true],
                        'currency_code' => ['Currency', \App\Support\InstitutionOptions::currencies(), \App\Support\InstitutionOptions::DEFAULT_CURRENCY, 'col-sm-6', true],
                        'timezone' => ['Timezone', \App\Support\InstitutionOptions::timezones(), \App\Support\InstitutionOptions::DEFAULT_TIMEZONE, 'col-12', false],
                    ] as $field => [$label, $options, $default, $col, $showCode])
                        <div class="{{ $col }}">
                            <label class="form-label" for="signup-{{ $field }}">{{ $label }} <span class="text-danger">*</span></label>
                            <select name="{{ $field }}" id="signup-{{ $field }}" class="form-select @error($field) is-invalid @enderror" required>
                                @foreach($options as $value => $text)
                                    <option value="{{ $value }}" @selected(old($field, $default) == $value)>{{ $showCode ? $value.' — '.$text : $text }}</option>
                                @endforeach
                            </select>
                            @error($field)
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    @endforeach
                </div>
                <!-- Administrator Name -->
                <div class="mb-3">
                    <label class="form-label" for="signup-name">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="signup-name"
                        class="form-control @error('name') is-invalid @enderror"
                        placeholder="Enter your full name" value="{{ old('name') }}" autocomplete="name" required>
                    @error('name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <!-- Email Address -->
                <div class="mb-3">
                    <label class="form-label" for="signup-email">Email Address <span class="text-danger">*</span></label>
                    <input type="email" name="email" id="signup-email"
                        class="form-control @error('email') is-invalid @enderror"
                        placeholder="Enter your email address" value="{{ old('email') }}" autocomplete="email" required>
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <!-- Phone Number -->
                <div class="mb-3">
                    <label class="form-label" for="signup-phone">Phone Number <span class="text-danger">*</span></label>
                    <input type="tel" name="phone" id="signup-phone"
                        class="form-control @error('phone') is-invalid @enderror"
                        placeholder="e.g. +255 7XX XXX XXX" value="{{ old('phone') }}" autocomplete="tel" required>
                    @error('phone')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <!-- Password -->
                <div class="mb-3">
                    <label class="form-label" for="signup-password">Password <span class="text-danger">*</span></label>
                    <div class="input-group input-group-flat @error('password') is-invalid @enderror">
                        <input type="password" name="password" id="signup-password"
                            class="form-control @error('password') is-invalid @enderror"
                            placeholder="Create a strong password" autocomplete="new-password" required>
                        <span class="input-group-text">
                            <button type="button" class="link-secondary input-group-link border-0 bg-transparent p-0"
                                title="Show password" aria-label="Show password" aria-pressed="false"
                                data-bs-toggle="tooltip" data-password-toggle="signup-password">
                                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round" class="icon icon-toggle-show">
                                    <path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0 -4 0" />
                                    <path d="M21 12c-2.4 4 -5.4 6 -9 6c-3.6 0 -6.6 -2 -9 -6c2.4 -4 5.4 -6 9 -6c3.6 0 6.6 2 9 6" />
                                </svg>
                                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round" class="icon icon-toggle-hide d-none">
                                    <path d="M10.585 10.587a2 2 0 0 0 2.829 2.828" />
                                    <path d="M16.681 16.673a8.717 8.717 0 0 1 -4.681 1.327c-3.6 0 -6.6 -2 -9 -6c1.272 -2.12 2.712 -3.678 4.32 -4.674m2.86 -1.146a9.055 9.055 0 0 1 1.82 -.18c3.6 0 6.6 2 9 6c-.666 1.11 -1.379 2.067 -2.138 2.87" />
                                    <path d="M3 3l18 18" />
                                </svg>
                            </button>
                        </span>
                    </div>
                    @error('password')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                    <div class="strength" data-bs-strength aria-label="Password strength">
                        <span class="strength-segment"></span><span class="strength-segment"></span>
                        <span class="strength-segment"></span><span class="strength-segment"></span>
                    </div>
                    <div class="strength-text"></div>
                </div>
                <!-- Confirm Password -->
                <div class="mb-3">
                    <label class="form-label" for="signup-password-confirmation">Confirm Password <span class="text-danger">*</span></label>
                    <input type="password" name="password_confirmation" id="signup-password-confirmation"
                        class="form-control @error('password_confirmation') is-invalid @enderror"
                        placeholder="Confirm your password" autocomplete="new-password" required>
                    @error('password_confirmation')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <!-- Terms and Conditions -->
                <div class="mb-3 form-check">
                    <input type="checkbox" name="terms" value="1" id="signup-terms"
                        class="form-check-input @error('terms') is-invalid @enderror"
                        {{ old('terms') ? 'checked' : '' }} required>
                    <label class="form-check-label d-inline" for="signup-terms">
                        I agree to the <a href="{{ url('/terms') }}" target="_blank" rel="noopener">Terms of Service</a>
                        and <a href="{{ url('/privacy') }}" target="_blank" rel="noopener">Privacy Policy</a>.
                    </label>
                    @error('terms')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
                <!-- Submit -->
                <div class="form-footer">
                    <button type="submit" class="btn btn-primary w-100">Create Institution Account</button>
                </div>
            </div>
        </form>
        <!-- Sign In -->
        <div class="text-center text-secondary mt-3">
            Already have an account? <a href="{{ route('login') }}">Sign in</a>
        </div>
    </div>
</main>

@endsection
