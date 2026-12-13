@extends('layouts.tenant')
@section('title', 'User Details')
@section('content')

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / User Management</div>
                <h2 class="page-title">User Details</h2>
            </div>
            <div class="col-auto ms-auto">
                <div class="btn-list">
                    <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">
                        Back to Users
                    </a>
                    <a href="{{ route('users.edit', $membership->id) }}" class="btn btn-primary">
                        Edit User
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">

        @if (session('success'))
            <div class="alert alert-success" role="alert">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- User Profile Header --}}
        <div class="card mb-3">
            <div class="card-body">
                <div class="row align-items-center g-3">
                    <div class="col-auto">
                        <span class="avatar avatar-xl bg-primary-lt text-primary">
                            {{ strtoupper(substr($record->name ?? 'U', 0, 2)) }}
                        </span>
                    </div>
                    <div class="col">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h2 class="mb-0">{{ $record->name }}</h2>
                            @if ($membership->status === 'active')
                                <span class="badge bg-success-lt">Active</span>
                            @else
                                <span class="badge bg-danger-lt">Inactive</span>
                            @endif
                            @if ($membership->is_owner)
                                <span class="badge bg-purple-lt">Institution Owner</span>
                            @endif
                        </div>
                        <div class="text-secondary mt-1">
                            {{ $membership->job_title ?: 'Staff Member' }}
                            @if ($membership->employee_number)
                                <span class="mx-1">·</span>
                                {{ $membership->employee_number }}
                            @endif
                        </div>
                        <div class="text-secondary mt-1">{{ $record->email }}</div>
                    </div>
                    <div class="col-auto">
                        <div class="text-secondary small">Member Since</div>
                        <div class="fw-semibold">
                            {{ $membership->joined_at?->format('d M Y') ?? 'Not specified' }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">

            {{-- Left: User Timeline --}}
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-header">
                        <h3 class="card-title">User Timeline</h3>
                    </div>
                    <div class="card-body">
                        <ul class="timeline">

                            {{-- Membership Registration --}}
                            <li class="timeline-event">
                                <div class="timeline-event-icon bg-primary-lt text-primary">
                                    <i class="ti ti-user-plus"></i>
                                </div>
                                <div class="card timeline-event-card">
                                    <div class="card-body">
                                        <div class="text-secondary float-end small">
                                            {{ $membership->created_at?->format('d M Y, H:i') ?? 'N/A' }}
                                        </div>
                                        <h4 class="mb-2">User Registered</h4>
                                        <p class="text-secondary mb-0">
                                            The user was registered and assigned to the institution.
                                        </p>
                                    </div>
                                </div>
                            </li>

                            {{-- Institution Membership --}}
                            <li class="timeline-event">
                                <div class="timeline-event-icon bg-blue-lt text-blue">
                                    <i class="ti ti-building-bank"></i>
                                </div>
                                <div class="card timeline-event-card">
                                    <div class="card-body">
                                        <div class="text-secondary float-end small">
                                            {{ $membership->joined_at?->format('d M Y') ?? 'N/A' }}
                                        </div>
                                        <h4 class="mb-2">Institution Membership</h4>
                                        <p class="text-secondary mb-0">
                                            Joined the institution with
                                            <strong>{{ ucfirst($membership->status) }}</strong>
                                            membership status.
                                        </p>
                                    </div>
                                </div>
                            </li>

                            {{-- Assigned Branches --}}
                            @foreach ($branches as $branch)
                                <li class="timeline-event">
                                    <div class="timeline-event-icon bg-azure-lt text-azure">
                                        <i class="ti ti-building"></i>
                                    </div>
                                    <div class="card timeline-event-card">
                                        <div class="card-body">
                                            <h4 class="mb-2">Branch Assignment</h4>
                                            <p class="text-secondary mb-0">
                                                Assigned to <strong>{{ $branch->name }}</strong>
                                                @if ($branch->code)
                                                    ({{ $branch->code }})
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                </li>
                            @endforeach

                            {{-- Assigned Roles --}}
                            @foreach ($roles as $role)
                                <li class="timeline-event">
                                    <div class="timeline-event-icon bg-purple-lt text-purple">
                                        <i class="ti ti-shield-check"></i>
                                    </div>
                                    <div class="card timeline-event-card">
                                        <div class="card-body">
                                            <h4 class="mb-2">System Role</h4>
                                            <p class="text-secondary mb-0">
                                                Current assigned role:
                                                <strong>{{ $role->name }}</strong>
                                            </p>
                                        </div>
                                    </div>
                                </li>
                            @endforeach

                            {{-- Account Update --}}
                            @if ($record->updated_at && $record->created_at && $record->updated_at->gt($record->created_at))
                                <li class="timeline-event">
                                    <div class="timeline-event-icon bg-yellow-lt text-yellow">
                                        <i class="ti ti-settings"></i>
                                    </div>
                                    <div class="card timeline-event-card">
                                        <div class="card-body">
                                            <div class="text-secondary float-end small">
                                                {{ $record->updated_at->format('d M Y, H:i') }}
                                            </div>
                                            <h4 class="mb-2">Account Updated</h4>
                                            <p class="text-secondary mb-0">
                                                User account information was last updated.
                                            </p>
                                        </div>
                                    </div>
                                </li>
                            @endif

                        </ul>
                    </div>
                </div>
            </div>

            {{-- Right: User Information --}}
            <div class="col-lg-4">
                <div class="row row-cards">

                    {{-- Personal Information --}}
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <h3 class="card-title mb-3">Personal Information</h3>

                                <div class="mb-3">
                                    <i class="ti ti-user me-2 text-secondary"></i>
                                    Full Name:
                                    <strong>{{ $record->name }}</strong>
                                </div>

                                <div class="mb-3">
                                    <i class="ti ti-mail me-2 text-secondary"></i>
                                    Email:
                                    <strong class="text-break">{{ $record->email }}</strong>
                                </div>

                                <div class="mb-3">
                                    <i class="ti ti-phone me-2 text-secondary"></i>
                                    Phone:
                                    <strong>{{ $record->phone ?: 'Not specified' }}</strong>
                                </div>

                                <div>
                                    <i class="ti ti-id me-2 text-secondary"></i>
                                    Employee No:
                                    <strong>{{ $membership->employee_number ?: 'Not assigned' }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Institutional Information --}}
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <h3 class="card-title mb-3">Institutional Information</h3>

                                <div class="mb-3">
                                    <i class="ti ti-building-bank me-2 text-secondary"></i>
                                    Institution:
                                    <strong>
                                        {{ $currentTenant->name ?? $currentTenant->legal_name ?? 'Current Institution' }}
                                    </strong>
                                </div>

                                <div class="mb-3">
                                    <i class="ti ti-briefcase me-2 text-secondary"></i>
                                    Job Title:
                                    <strong>{{ $membership->job_title ?: 'Not specified' }}</strong>
                                </div>

                                <div class="mb-3">
                                    <i class="ti ti-building me-2 text-secondary"></i>
                                    Branch:
                                    @forelse ($branches as $branch)
                                        <span class="badge bg-blue-lt">{{ $branch->name }}</span>
                                    @empty
                                        <strong>Not assigned</strong>
                                    @endforelse
                                </div>

                                <div class="mb-3">
                                    <i class="ti ti-shield-check me-2 text-secondary"></i>
                                    Role:
                                    @forelse ($roles as $role)
                                        <span class="badge bg-purple-lt">{{ $role->name }}</span>
                                    @empty
                                        <strong>Not assigned</strong>
                                    @endforelse
                                </div>

                                <div>
                                    <i class="ti ti-circle-check me-2 text-secondary"></i>
                                    Membership Status:
                                    @if ($membership->status === 'active')
                                        <span class="badge bg-success-lt">Active</span>
                                    @else
                                        <span class="badge bg-danger-lt">Inactive</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Account Information --}}
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <h3 class="card-title mb-3">Account Information</h3>

                                <div class="mb-3">
                                    <i class="ti ti-calendar-plus me-2 text-secondary"></i>
                                    Registered:
                                    <strong>{{ $record->created_at?->format('d M Y') ?? 'N/A' }}</strong>
                                </div>

                                <div class="mb-3">
                                    <i class="ti ti-calendar-event me-2 text-secondary"></i>
                                    Joined Institution:
                                    <strong>{{ $membership->joined_at?->format('d M Y') ?? 'N/A' }}</strong>
                                </div>

                                <div class="mb-3">
                                    <i class="ti ti-clock me-2 text-secondary"></i>
                                    Last Updated:
                                    <strong>{{ $record->updated_at?->format('d M Y, H:i') ?? 'N/A' }}</strong>
                                </div>

                                <div class="mb-3">
                                    <i class="ti ti-login me-2 text-secondary"></i>
                                    Last Login:
                                    <strong>
                                        {{ $record->last_login_at ? \Illuminate\Support\Carbon::parse($record->last_login_at)->format('d M Y, H:i') : 'Never' }}
                                    </strong>
                                </div>

                                <div>
                                    <i class="ti ti-lock me-2 text-secondary"></i>
                                    Account Status:
                                    @if ($record->status === 'active')
                                        <span class="badge bg-success-lt">Active</span>
                                    @else
                                        <span class="badge bg-danger-lt">{{ ucfirst($record->status ?? 'Inactive') }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Actions --}}
                    

                </div>
            </div>

        
        </div>

        @include('users.partials.access-rights')
    </div>
</div>
@endsection
