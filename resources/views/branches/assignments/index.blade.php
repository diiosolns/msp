@extends('layouts.app')
@section('title', 'Branch Assignments')
@section('content')
<div class="container-xl">
    <div class="page-header d-print-none">
        <div class="row align-items-center g-2">
            <div class="col">
                <div class="page-pretitle">Branch management</div>
                <h2 class="page-title">User Branch Assignments</h2>
                <div class="text-secondary mt-1">Manage branch access, primary branches and assignment history.</div>
            </div>
            @if($canManage)
                <div class="col-auto ms-auto">
                    <a href="{{ route('branches.assignments.create') }}" class="btn btn-primary">+ Assign User</a>
                </div>
            @endif
        </div>
    </div>
    @include('branches.assignments.partials.alerts')
    <div class="card">
        <div class="card-header"><h3 class="card-title">Assignments</h3><div class="card-actions"><span class="badge bg-azure-lt">{{ number_format($assignments->total()) }} records</span></div></div>
        <div class="card-body border-bottom py-3">
            <form method="GET" action="{{ route('branches.assignments.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-6 col-lg-5">
                    <label class="form-label" for="assignment-search">Search users or branches</label>
                    <input id="assignment-search" class="form-control" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Name, email, branch name or code">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="assignment-per-page">Show</label>
                    <select id="assignment-per-page" class="form-select" name="per_page">
                        @foreach([10,25,50,100] as $count)
                            <option value="{{ $count }}" @selected((int)($filters['per_page'] ?? 25)===$count)>{{ $count }} entries</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto"><button type="submit" class="btn btn-primary">Search</button></div>
                <div class="col-auto"><button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#assignmentFiltersModal">Advanced Filters</button></div>
                <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route('branches.assignments.index') }}">Reset</a></div>
                @foreach(['branch_id','user_id','state','period','from','to'] as $key)
                    @if(isset($filters[$key]) && $filters[$key] !== '')<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif
                @endforeach
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-selectable card-table table-vcenter text-nowrap datatable">
                <thead><tr><th class="w-1">#</th><th>User</th><th>Branch</th><th>Primary</th><th>Assigned</th><th>Ended</th><th>Status</th><th class="w-1">Actions</th></tr></thead>
                <tbody>
                @forelse($assignments as $assignment)
                    <tr>
                        <td class="text-secondary">{{ $assignment->id }}</td>
                        <td>
                            <div class="fw-medium">{{ $assignment->user?->name ?? 'User #'.$assignment->user_id }}</div>
                            <div class="text-secondary small">{{ $assignment->user?->email ?? '' }}</div>
                        </td>
                        <td>
                            <div class="fw-medium">{{ $assignment->branch?->name ?? 'Branch #'.$assignment->branch_id }}</div>
                            <div class="text-secondary small">{{ $assignment->branch?->code ?? '' }}</div>
                        </td>
                        <td>@if($assignment->is_primary && !$assignment->ended_at)<span class="badge bg-blue-lt">Primary</span>@else<span class="text-secondary">—</span>@endif</td>
                        <td>{{ $assignment->assigned_at?->format('d M Y, H:i') ?? '—' }}</td>
                        <td>{{ $assignment->ended_at?->format('d M Y, H:i') ?? '—' }}</td>
                        <td>@if($assignment->ended_at)<span class="badge bg-secondary-lt">Ended</span>@else<span class="badge bg-success-lt">Active</span>@endif</td>
                        <td>
                            <div class="btn-list flex-nowrap">
                                <a class="btn btn-sm" href="{{ route('branches.assignments.show',$assignment->id) }}">View</a>
                                @if($canManage && !$assignment->ended_at)
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-sm dropdown-toggle" data-bs-toggle="dropdown">Actions</button>
                                        <div class="dropdown-menu dropdown-menu-end">
                                            <a class="dropdown-item" href="{{ route('branches.assignments.edit',$assignment->id) }}">Change primary status</a>
                                            <form method="POST" action="{{ route('branches.assignments.destroy',$assignment->id) }}" onsubmit="return confirm('End this assignment? The record will be retained.');">
                                                @csrf @method('DELETE')
                                                <button class="dropdown-item text-danger" type="submit">End assignment</button>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-5">No assignments match your filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center flex-wrap gap-2">
            <p class="m-0 text-secondary">Showing <strong>{{ $assignments->firstItem() ?? 0 }}</strong> to <strong>{{ $assignments->lastItem() ?? 0 }}</strong> of <strong>{{ $assignments->total() }}</strong> entries</p>
            <div class="ms-auto">{{ $assignments->links() }}</div>
        </div>
    </div>
</div>
@include('branches.assignments.partials.filters')
@endsection
