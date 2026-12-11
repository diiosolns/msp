@extends('layouts.tenant')

@section('title', 'Client Groups')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients</div>
                <h2 class="page-title">Client Groups</h2>
                <div class="text-secondary mt-1">Manage registered client groups across accessible branches.</div>
            </div>
            <div class="col-auto ms-auto d-print-none">
                @if(app(\App\Support\TenantAccess::class)->canManage('clients.groups.create'))<a href="{{ route('clients.groups.create') }}" class="btn btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14" /></svg>
                    New Group
                </a>@endif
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
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Registered Groups</h3>
                    <p class="card-subtitle">Search and filter groups by branch or status.</p>
                </div>
            </div>
            <div class="card-body border-bottom py-3">
                <form method="GET" action="{{ route('clients.groups.index') }}">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label for="search" class="form-label">Search</label>
                            <input type="search" id="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Group code, name or description">
                        </div>
                        <div class="col-md-3">
                            <label for="branch_id" class="form-label">Branch</label>
                            <select id="branch_id" name="branch_id" class="form-select">
                                <option value="">All accessible branches</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((string) request('branch_id') === (string) $branch->id)>
                                        {{ $branch->name }}{{ $branch->code ? ' ('.$branch->code.')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="status" class="form-label">Status</label>
                            <select id="status" name="status" class="form-select">
                                <option value="">All statuses</option>
                                <option value="active" @selected(request('status') === 'active')>Active</option>
                                <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary flex-fill">Filter</button>
                                <a href="{{ route('clients.groups.index') }}" class="btn btn-outline-secondary" title="Clear filters">Reset</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter table-mobile-md card-table">
                    <thead>
                        <tr>
                            <th>Group</th>
                            <th>Branch</th>
                            <th>Formation Date</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th class="w-1 text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $record)
                            <tr>
                                <td data-label="Group">
                                    <div class="d-flex align-items-center">
                                        <span class="avatar avatar-sm bg-blue-lt text-blue me-2">{{ strtoupper(substr($record->name, 0, 2)) }}</span>
                                        <div>
                                            <a href="{{ route('clients.groups.show', $record->id) }}" class="fw-medium text-reset">{{ $record->name }}</a>
                                            <div class="text-secondary small">{{ $record->group_code }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Branch" class="text-secondary">{{ $record->branch?->name ?? '—' }}</td>
                                <td data-label="Formation Date" class="text-secondary">{{ $record->formed_at?->format('d M Y') ?? '—' }}</td>
                                <td data-label="Status">
                                    <span class="badge {{ $record->status === 'active' ? 'bg-success-lt text-success' : 'bg-secondary-lt text-secondary' }}">
                                        {{ ucfirst($record->status) }}
                                    </span>
                                </td>
                                <td data-label="Created" class="text-secondary">{{ $record->created_at?->format('d M Y') ?? '—' }}</td>
                                <td class="text-end">
                                    <div class="btn-list flex-nowrap justify-content-end">
                                        <a href="{{ route('clients.groups.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a>
                                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.groups.update', $record->branch_id === null ? null : (int) $record->branch_id))<a href="{{ route('clients.groups.edit', $record->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a>@endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-5">
                                    <div class="text-secondary mb-2">No client groups found.</div>
                                    @if(app(\App\Support\TenantAccess::class)->canManage('clients.groups.create'))<a href="{{ route('clients.groups.create') }}" class="btn btn-outline-primary btn-sm">Create a Group</a>@endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($records->hasPages() || $records->total() > 0)
                <div class="card-footer d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <span class="text-secondary small">Showing {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} of {{ $records->total() }} groups</span>
                    {{ $records->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
