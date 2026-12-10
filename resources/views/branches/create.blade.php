@extends('layouts.tenant')

@section('title', 'Create Branch')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Branches</div>
                <h2 class="page-title">Add New Branch</h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="{{ route('branches.index') }}" class="btn btn-outline-secondary">
                    Back to Branches
                </a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row justify-content-center">
            <div class="col-xl-9">
                <form method="POST" action="{{ $formAction ?? route('branches.store') }}">
                    @csrf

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
                                <h3 class="card-title">Branch Registration</h3>
                                <p class="card-subtitle">
                                    Enter the branch details to register a new branch under your institution.
                                </p>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="space-y">

                                {{-- Branch Information --}}
                                <div>
                                    <h4 class="mb-3">Branch Information</h4>
                                    <div class="row g-3">
                                        <div class="col-md-8">
                                            <label for="name" class="form-label required">Branch Name</label>
                                            <input type="text" name="name" id="name"
                                                class="form-control @error('name') is-invalid @enderror"
                                                value="{{ old('name') }}"
                                                placeholder="Enter branch name"
                                                maxlength="255" required autofocus>
                                            @error('name')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-md-4">
                                            <label for="status" class="form-label">Branch Status</label>
                                            <select name="status" id="status"
                                                class="form-select @error('status') is-invalid @enderror">
                                                <option value="active" @selected(old('status', 'active') === 'active')>
                                                    Active
                                                </option>
                                                <option value="inactive" @selected(old('status') === 'inactive')>
                                                    Inactive
                                                </option>
                                            </select>
                                            @error('status')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-12">
                                            <div class="form-text">
                                                A unique branch code will be generated automatically when the branch is registered.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Contact Information --}}
                                <div>
                                    <h4 class="mb-3">Contact Information</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="phone" class="form-label">Phone Number</label>
                                            <input type="tel" name="phone" id="phone"
                                                class="form-control @error('phone') is-invalid @enderror"
                                                value="{{ old('phone') }}"
                                                placeholder="e.g. 0712345678"
                                                maxlength="30" autocomplete="tel">
                                            @error('phone')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="email" class="form-label">Email Address</label>
                                            <input type="email" name="email" id="email"
                                                class="form-control @error('email') is-invalid @enderror"
                                                value="{{ old('email') }}"
                                                placeholder="branch@example.com"
                                                maxlength="255" autocomplete="email">
                                            @error('email')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Location Information --}}
                                <div>
                                    <h4 class="mb-3">Branch Location</h4>
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label for="address" class="form-label">Physical Address</label>
                                            <textarea name="address" id="address" rows="4"
                                                class="form-control @error('address') is-invalid @enderror"
                                                placeholder="Enter branch location, street, ward, district, region and nearby landmarks"
                                                maxlength="500">{{ old('address') }}</textarea>
                                            @error('address')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">
                                                Provide sufficient location details to identify the branch.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Registration Information --}}
                                <div>
                                    <h4 class="mb-3">Registration Information</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Institution</label>
                                            <input type="text" class="form-control"
                                                value="{{ $currentTenant->name ?? $currentTenant->legal_name ?? 'Current Institution' }}"
                                                readonly>
                                            <div class="form-text">
                                                The branch will be registered under your current institution.
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">Branch Code</label>
                                            <input type="text" class="form-control"
                                                value="Automatically Generated" readonly>
                                            <div class="form-text">
                                                A unique branch code will be assigned upon registration.
                                            </div>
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
                                    <a href="{{ route('branches.index') }}" class="btn btn-outline-secondary">
                                        Cancel
                                    </a>
                                    <button type="submit" class="btn btn-primary">
                                        Save Branch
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
@endsection
