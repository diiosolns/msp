@extends('layouts.tenant')
@section('title', 'Edit User')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / User Management</div>
                <h2 class="page-title">Edit User</h2>
                <div class="text-secondary mt-1">{{ $record->name }}</div>
            </div>
            <div class="col-auto ms-auto">
                <a href="{{ route('users.show', $membership->id) }}" class="btn btn-outline-secondary">
                    Back to User
                </a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row justify-content-center">
            <div class="col-xl-9">
                <form method="POST" action="{{ $formAction ?? route('users.update', $membership->id) }}">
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
                                <h3 class="card-title">Update User Information</h3>
                                <p class="card-subtitle">
                                    Update the user's personal information, account details and institutional assignments.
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
                                                value="{{ old('name', $record->name) }}"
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
                                                value="{{ old('phone', $record->phone) }}"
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
                                                value="{{ old('email', $record->email) }}"
                                                placeholder="user@example.com" maxlength="255"
                                                autocomplete="email" required>
                                            @error('email')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">This email address is used to sign in to the system.</div>
                                        </div>

                                        <div class="col-md-6">
                                            <label for="employee_number" class="form-label">Employee Number</label>
                                            <input type="text" name="employee_number" id="employee_number"
                                                class="form-control @error('employee_number') is-invalid @enderror"
                                                value="{{ old('employee_number', $membership->employee_number) }}"
                                                placeholder="e.g. EMP-001" maxlength="50">
                                            @error('employee_number')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="password" class="form-label">New Password</label>
                                            <input type="password" name="password" id="password"
                                                class="form-control @error('password') is-invalid @enderror"
                                                placeholder="Enter new password" minlength="8"
                                                autocomplete="new-password">
                                            @error('password')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">Leave blank to keep the existing password.</div>
                                        </div>

                                        <div class="col-md-6">
                                            <label for="password_confirmation" class="form-label">Confirm New Password</label>
                                            <input type="password" name="password_confirmation" id="password_confirmation"
                                                class="form-control @error('password_confirmation') is-invalid @enderror"
                                                placeholder="Confirm new password" minlength="8"
                                                autocomplete="new-password">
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
                                                        @selected((string) old('branch_id', $assignedBranchId) === (string) $branch->id)>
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
                                                        @selected((string) old('role_id', $assignedRoleId) === (string) $role->id)>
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
                                                value="{{ old('job_title', $membership->job_title) }}"
                                                placeholder="e.g. Accountant" maxlength="50">
                                            @error('job_title')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-md-6">
                                            <label for="status" class="form-label required">Membership Status</label>
                                            <select name="status" id="status"
                                                class="form-select @error('status') is-invalid @enderror"
                                                @disabled($membership->is_owner) required>
                                                <option value="active" @selected(old('status', $membership->status) === 'active')>Active</option>
                                                <option value="inactive" @selected(old('status', $membership->status) === 'inactive')>Inactive</option>
                                            </select>
                                            @if ($membership->is_owner)
                                                <input type="hidden" name="status" value="active">
                                            @endif
                                            @error('status')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div class="form-text">
                                                {{ $membership->is_owner ? 'The institution owner must remain active.' : 'Controls membership access within this institution.' }}
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">Institution</label>
                                            <input type="text" class="form-control"
                                                value="{{ $currentTenant->name ?? $currentTenant->legal_name ?? 'Current Institution' }}"
                                                readonly>
                                            <div class="form-text">The institution associated with this user.</div>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">Updated By</label>
                                            <input type="text" class="form-control"
                                                value="{{ auth()->user()?->name ?? 'System Administrator' }}"
                                                readonly>
                                            <div class="form-text">The administrator making these changes.</div>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <div class="card-footer">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div class="text-secondary small">Fields marked with * are required.</div>
                                <div class="btn-list">
                                    <a href="{{ route('users.show', $membership->id) }}" class="btn btn-outline-secondary">Cancel</a>
                                    <button type="submit" class="btn btn-primary">Save Changes</button>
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
