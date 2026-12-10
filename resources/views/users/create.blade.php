@extends('layouts.tenant')
@section('title', 'Create User')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / User Management</div>
                <h2 class="page-title">Add New User</h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Back to Users</a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row justify-content-center">
            <div class="col-xl-9">
                <form method="POST" action="{{ $formAction ?? route('users.store') }}">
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
                                <h3 class="card-title">User Registration</h3>
                                <p class="card-subtitle">
                                    Enter the user's personal information, account details and institutional assignments.
                                </p>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="space-y">

                                {{-- Personal Information --}}
                                <div>
                                    <h4 class="mb-3">Personal Information</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="name" class="form-label required">Full Name</label>
                                            <input type="text" name="name" id="name"
                                                class="form-control @error('name') is-invalid @enderror"
                                                value="{{ old('name') }}"
                                                placeholder="Enter full name" maxlength="255"
                                                autocomplete="name" required autofocus>
                                            @error('name')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="phone" class="form-label">Phone Number</label>
                                            <input type="tel" name="phone" id="phone"
                                                class="form-control @error('phone') is-invalid @enderror"
                                                value="{{ old('phone') }}"
                                                placeholder="e.g. 0712345678" maxlength="30"
                                                autocomplete="tel">
                                            @error('phone')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Account Information --}}
                                <div>
                                    <h4 class="mb-3">Account Information</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="email" class="form-label required">Email Address</label>
                                            <input type="email" name="email" id="email"
                                                class="form-control @error('email') is-invalid @enderror"
                                                value="{{ old('email') }}"
                                                placeholder="user@example.com" maxlength="255"
                                                autocomplete="email" required>
                                            @error('email')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">This email address will be used to sign in to the system.</div>
                                        </div>

                                        <div class="col-md-6">
                                            <label for="employee_number" class="form-label">Employee Number</label>
                                            <input type="text" name="employee_number" id="employee_number"
                                                class="form-control @error('employee_number') is-invalid @enderror"
                                                value="{{ old('employee_number') }}"
                                                placeholder="e.g. EMP-001" maxlength="50">
                                            @error('employee_number')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="password" class="form-label required">Password</label>
                                            <input type="password" name="password" id="password"
                                                class="form-control @error('password') is-invalid @enderror"
                                                placeholder="Enter password" minlength="8"
                                                autocomplete="new-password" required>
                                            @error('password')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">Use a strong password with at least 8 characters.</div>
                                        </div>

                                        <div class="col-md-6">
                                            <label for="password_confirmation" class="form-label required">Confirm Password</label>
                                            <input type="password" name="password_confirmation" id="password_confirmation"
                                                class="form-control @error('password_confirmation') is-invalid @enderror"
                                                placeholder="Confirm password" minlength="8"
                                                autocomplete="new-password" required>
                                            @error('password_confirmation')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                {{-- Institutional Assignment --}}
                                <div>
                                    <h4 class="mb-3">Institutional Assignment</h4>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="branch_id" class="form-label required">Assigned Branch</label>
                                            <select name="branch_id" id="branch_id"
                                                class="form-select @error('branch_id') is-invalid @enderror" required>
                                                <option value="">Select Branch</option>
                                                @foreach ($branches ?? [] as $branch)
                                                    <option value="{{ $branch->id }}"
                                                        @selected(old('branch_id') == $branch->id)>
                                                        {{ $branch->name }}{{ !empty($branch->code) ? ' (' . $branch->code . ')' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('branch_id')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="role_id" class="form-label required">User Role</label>
                                            <select name="role_id" id="role_id"
                                                class="form-select @error('role_id') is-invalid @enderror" required>
                                                <option value="">Select Role</option>
                                                @foreach ($roles ?? [] as $role)
                                                    <option value="{{ $role->id }}"
                                                        @selected(old('role_id') == $role->id)>
                                                        {{ $role->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('role_id')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">The selected role determines the user's system permissions.</div>
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label for="job_title" class="form-label">Job Title</label>
                                            <input type="text" name="job_title" id="job_title"
                                                class="form-control @error('job_title') is-invalid @enderror"
                                                value="{{ old('job_title') }}"
                                                placeholder="e.g. Accountant" maxlength="50">
                                            @error('job_title')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="status" class="form-label required">Membership Status</label>
                                            <select name="status" id="status"
                                                class="form-select @error('status') is-invalid @enderror" required>
                                                <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                                                <option value="inactive" @selected(old('status') === 'inactive')>Inactive</option>
                                            </select>
                                            @error('status')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">Controls the user's membership status within this institution.</div>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">Institution</label>
                                            <input type="text" class="form-control"
                                                value="{{ $currentTenant->name ?? $currentTenant->legal_name ?? 'Current Institution' }}"
                                                readonly>
                                            <div class="form-text">The user will be assigned to the current institution.</div>
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label">Registered By</label>
                                            <input type="text" class="form-control"
                                                value="{{ auth()->user()?->name ?? 'System Administrator' }}"
                                                readonly>
                                            <div class="form-text">The user registering this account.</div>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <div class="card-footer">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div class="text-secondary small">Fields marked with * are required.</div>
                                <div class="btn-list">
                                    <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Cancel</a>
                                    <button type="submit" class="btn btn-primary">Create User</button>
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
