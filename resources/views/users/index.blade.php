
@extends('layouts.tenant')

@section('title', 'User Management')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management</div>
                <h2 class="page-title">User Management</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <a href="{{ route('users.create') }}" class="btn btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        class="icon">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    Add New User
                </a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">

        {{-- Notifications --}}
        @if (session('success'))
            <div class="alert alert-success alert-dismissible" role="alert">
                <div>{{ session('success') }}</div>
                <a class="btn-close" data-bs-dismiss="alert" aria-label="Close"></a>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible" role="alert">
                <div>{{ session('error') }}</div>
                <a class="btn-close" data-bs-dismiss="alert" aria-label="Close"></a>
            </div>
        @endif

        {{-- Search and Filters --}}
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('users.index') }}">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-7">
                            <label for="search" class="form-label">Search Users</label>
                            <input type="text" name="search" id="search"
                                class="form-control"
                                value="{{ request('search') }}"
                                placeholder="Search by name, email, phone or employee number">
                        </div>

                        <div class="col-md-3">
                            <label for="status" class="form-label">Account Status</label>
                            <select name="status" id="status" class="form-select">
                                <option value="">All Statuses</option>
                                <option value="active" @selected(request('status') === 'active')>Active</option>
                                <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <div class="btn-list flex-nowrap">
                                <button type="submit" class="btn btn-primary">Filter</button>
                                <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Reset</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- Users Summary --}}
        <div class="row row-cards mb-4">
            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-primary text-white avatar">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                                        <circle cx="9" cy="7" r="4"/>
                                        <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
                                    </svg>
                                </span>
                            </div>
                            <div class="col">
                                <div class="font-weight-medium">{{ number_format($users->total()) }}</div>
                                <div class="text-secondary">Users Matching Filters</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-success text-white avatar">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M5 12l5 5l10-10"/>
                                    </svg>
                                </span>
                            </div>
                            <div class="col">
                                <div class="font-weight-medium">
                                    {{ $users->getCollection()->where('status', 'active')->count() }}
                                </div>
                                <div class="text-secondary">Active on This Page</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-secondary text-white avatar">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="9"/>
                                        <path d="M12 7v5l3 2"/>
                                    </svg>
                                </span>
                            </div>
                            <div class="col">
                                <div class="font-weight-medium">
                                    {{ $users->getCollection()->where('status', 'inactive')->count() }}
                                </div>
                                <div class="text-secondary">Inactive on This Page</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- User Cards --}}
        <div class="row row-cards">
            @forelse ($users as $record)
                @php
                    $user = $record->user;
                    $fullName = $user?->name ?? 'Unnamed User';
                    $phone = $user?->phone ?? 'No Phone Number';
                    $email = $user?->email ?? 'No Email';
                
                    $nameParts = preg_split('/\s+/', trim($fullName));
                    $initials = strtoupper(
                        substr($nameParts[0] ?? '', 0, 1) .
                        substr($nameParts[1] ?? '', 0, 1)
                    );
                
                    $initials = $initials ?: 'U';
                    $isOwner = (bool) $record->is_owner;
                    $isActive = $record->status === 'active';
                @endphp

                <div class="col-md-6 col-lg-4">
                    <div class="card h-100">

                        {{-- Profile --}}
                        <div class="card-body p-4 text-center">
                            <span class="avatar avatar-xl mb-3 bg-primary-lt text-primary">
                                {{ $initials }}
                            </span>

                            <h3 class="m-0 mb-1">
                                <a href="{{ route('users.show', $record->id) }}"
                                    class="text-reset text-decoration-none">
                                    {{ $fullName ?: 'Unnamed User' }}
                                </a>
                            </h3>

                            <div class="text-secondary small mb-2">
                                {{ $phone ?: 'No Employee Number' }}
                            </div>

                            <div class="mb-3">
                                @if ($isOwner)
                                    <span class="badge bg-purple-lt">Institution Owner</span>
                                @else
                                    <span class="badge bg-blue-lt">Staff Member</span>
                                @endif

                                @if ($isActive)
                                    <span class="badge bg-success-lt">Active</span>
                                @else
                                    <span class="badge bg-secondary-lt">
                                        {{ ucfirst($record->status ?? 'Unknown') }}
                                    </span>
                                @endif
                            </div>

                            
                        </div>

                        {{-- Email and Call Actions --}}
                         {{-- <div class="d-flex border-top">
                            @if (!empty($email))
                                <a href="mailto:{{ $email }}" class="card-btn">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                        class="icon me-2 text-muted">
                                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                                        <path d="m3 7 9 6 9-6"/>
                                    </svg>
                                    Email
                                </a>
                            @else
                                <span class="card-btn text-secondary">No Email</span>
                            @endif

                            @if (!empty($phone))
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}"
                                    class="card-btn">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                        class="icon me-2 text-muted">
                                        <path d="M5 4h4l2 5l-2.5 1.5a11 11 0 0 0 5 5l1.5-2.5l5 2v4a2 2 0 0 1-2 2a16 16 0 0 1-15-15a2 2 0 0 1 2-2"/>
                                    </svg>
                                    Call
                                </a>
                            @else
                                <span class="card-btn text-secondary">No Phone</span>
                            @endif
                        </div> --}}

                        {{-- Management Actions --}}
                        <div class="d-flex border-top">
                            <a href="{{ route('users.show', $record->id) }}" class="card-btn">
                                View
                            </a>
                            <a href="{{ route('users.edit', $record->id) }}" class="card-btn">
                                Edit
                            </a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <div class="card">
                        <div class="card-body text-center py-5">
                            <div class="empty">
                                <div class="empty-icon">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                                        class="text-secondary">
                                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                                        <circle cx="9" cy="7" r="4"/>
                                        <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
                                    </svg>
                                </div>
                                <p class="empty-title">No users found</p>
                                <p class="empty-subtitle text-secondary">
                                    No users match your search criteria, or no users have been registered yet.
                                </p>
                                <div class="empty-action">
                                    <a href="{{ route('users.create') }}" class="btn btn-primary">
                                        Add New User
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforelse
        </div>

        {{-- Pagination --}}
        @if ($users->hasPages())
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-4">
                <div class="text-secondary small">
                    Showing {{ $users->firstItem() }}–{{ $users->lastItem() }}
                    of {{ number_format($users->total()) }} users
                </div>

                <nav aria-label="Users pagination">
                    <ul class="pagination mb-0">
                        {{-- Previous --}}
                        <li class="page-item {{ $users->onFirstPage() ? 'disabled' : '' }}">
                            <a class="page-link" href="{{ $users->previousPageUrl() ?: '#' }}"
                                aria-label="Previous page"
                                @if ($users->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>
                                &laquo;
                            </a>
                        </li>

                        {{-- Page Numbers --}}
                        @foreach ($users->getUrlRange(max(1, $users->currentPage() - 2), min($users->lastPage(), $users->currentPage() + 2)) as $page => $url)
                            <li class="page-item {{ $users->currentPage() === $page ? 'active' : '' }}">
                                <a class="page-link" href="{{ $url }}"
                                    @if ($users->currentPage() === $page) aria-current="page" @endif>
                                    {{ $page }}
                                </a>
                            </li>
                        @endforeach

                        {{-- Next --}}
                        <li class="page-item {{ !$users->hasMorePages() ? 'disabled' : '' }}">
                            <a class="page-link" href="{{ $users->nextPageUrl() ?: '#' }}"
                                aria-label="Next page"
                                @if (!$users->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>
                                &raquo;
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        @endif

    </div>
</div>
@endsection
