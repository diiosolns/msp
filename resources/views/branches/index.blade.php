@extends('layouts.tenant')

@section('title', 'Branches')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management</div>
                <h2 class="page-title">Branches</h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="{{ route('branches.create') }}" class="btn btn-primary">
                    Add New Branch
                </a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-header">
                <form method="GET" action="{{ route('branches.index') }}" class="w-100">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <input
                                type="search"
                                name="search"
                                class="form-control"
                                placeholder="Search by branch name or code..."
                                value="{{ request('search') }}"
                            >
                        </div>
                        <div class="col-md-3">
                            <select name="status" class="form-select">
                                <option value="">All Statuses</option>
                                <option value="active" @selected(request('status') === 'active')>
                                    Active
                                </option>
                                <option value="inactive" @selected(request('status') === 'inactive')>
                                    Inactive
                                </option>
                            </select>
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-primary">
                                Filter
                            </button>
                        </div>
                        <div class="col-auto">
                            <a href="{{ route('branches.index') }}" class="btn btn-outline-secondary">
                                Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-vcenter card-table table-striped">
                    <thead>
                        <tr>
                            <th>Branch Code</th>
                            <th>Branch Name</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($branches as $record)
                            <tr>
                                <td class="fw-medium">
                                    {{ $record->code ?? '—' }}
                                </td>
                                <td>{{ $record->name ?? '—' }}</td>
                                <td>{{ $record->phone ?? '—' }}</td>
                                <td>
                                    @php
                                        $status = $record->status ?? 'inactive';
                                        $badgeClass = match ($status) {
                                            'active' => 'bg-green-lt',
                                            'inactive' => 'bg-yellow-lt',
                                            default => 'bg-secondary-lt',
                                        };
                                    @endphp
                                    <span class="badge {{ $badgeClass }}">
                                        {{ ucfirst($status) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="btn-list justify-content-end">
                                        <a href="{{ route('branches.show', $record->id) }}"
                                           class="btn btn-sm btn-outline-primary">
                                            View
                                        </a>
                                        <a href="{{ route('branches.edit', $record->id) }}"
                                           class="btn btn-sm btn-outline-secondary">
                                            Edit
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-5">
                                    No branches found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($branches->hasPages())
                <div class="card-footer d-flex align-items-center">
                    <div class="text-secondary">
                        Showing {{ $branches->firstItem() }} to
                        {{ $branches->lastItem() }} of
                        {{ $branches->total() }} branches
                    </div>
                    <div class="ms-auto">
                        {{ $branches->links() }}
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
