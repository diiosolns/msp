@extends('layouts.tenant')

@section('title', 'Client Group Details')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Groups</div>
                <h2 class="page-title">{{ $record->name }}</h2>
                <div class="text-secondary mt-1">Group Code: {{ $record->group_code }}</div>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="{{ route('clients.groups.index') }}" class="btn btn-outline-secondary">Back to Groups</a>
                    @if(app(\App\Support\TenantAccess::class)->canManage('clients.groups.update', $record->branch_id === null ? null : (int) $record->branch_id))<a href="{{ route('clients.groups.edit', $record->id) }}" class="btn btn-primary">Edit Group</a>@endif
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        @if (session('success'))
            <div class="alert alert-success" role="alert">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif

        <div class="row row-cards">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Group Overview</h3>
                        <div class="card-actions">
                            <span class="badge {{ $record->status === 'active' ? 'bg-success-lt text-success' : 'bg-secondary-lt text-secondary' }}">
                                {{ ucfirst($record->status) }}
                            </span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-4">
                            <span class="avatar avatar-lg bg-blue-lt text-blue me-3">{{ strtoupper(substr($record->name, 0, 2)) }}</span>
                            <div>
                                <h3 class="mb-1">{{ $record->name }}</h3>
                                <div class="text-secondary">{{ $record->group_code }}</div>
                            </div>
                        </div>
                        <div class="datagrid">
                            <div class="datagrid-item">
                                <div class="datagrid-title">Group Code</div>
                                <div class="datagrid-content">{{ $record->group_code }}</div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Branch</div>
                                <div class="datagrid-content">{{ $record->branch?->name ?? '—' }}</div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Formation Date</div>
                                <div class="datagrid-content">{{ $record->formed_at?->format('d M Y') ?? 'Not specified' }}</div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Status</div>
                                <div class="datagrid-content">{{ ucfirst($record->status) }}</div>
                            </div>
                        </div>
                        <hr class="my-4">
                        <h4 class="mb-2">Description</h4>
                        <div class="text-secondary" style="white-space: pre-wrap;">{{ $record->description ?: 'No description provided.' }}</div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Record Information</h3></div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-5 text-secondary fw-normal">Record ID</dt>
                            <dd class="col-7">{{ $record->id }}</dd>
                            <dt class="col-5 text-secondary fw-normal">Created</dt>
                            <dd class="col-7">{{ $record->created_at?->format('d M Y, H:i') ?? '—' }}</dd>
                            <dt class="col-5 text-secondary fw-normal">Last Updated</dt>
                            <dd class="col-7 mb-0">{{ $record->updated_at?->format('d M Y, H:i') ?? '—' }}</dd>
                        </dl>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Group Management</h3></div>
                    <div class="card-body">
                        <p class="text-secondary">Edit group details or change its status to inactive when it is no longer operational.</p>
                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.groups.update', $record->branch_id === null ? null : (int) $record->branch_id))<a href="{{ route('clients.groups.edit', $record->id) }}" class="btn btn-outline-primary w-100">Edit Group Details</a>@endif
                        @if (Route::has('clients.groups.members'))
                            <a href="{{ route('clients.groups.members', $record->id) }}" class="btn btn-outline-secondary w-100 mt-2">Manage Members</a>
                        @endif
                        {{-- The registered resource excludes destroy, so no delete action is displayed. --}}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
