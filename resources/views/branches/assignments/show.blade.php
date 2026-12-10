@extends('layouts.app')
@section('title', 'Branch Assignment Details')
@section('content')
<div class="container-xl">
    <div class="page-header d-print-none">
        <div class="row align-items-center g-2">
            <div class="col"><div class="page-pretitle">Branch management</div><h2 class="page-title">Assignment #{{ $assignment->id }}</h2></div>
            <div class="col-auto ms-auto"><a href="{{ route('branches.assignments.index') }}" class="btn">Back to assignments</a></div>
        </div>
    </div>
    @include('branches.assignments.partials.alerts')
    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Assignment information</h3></div>
                <div class="card-body">
                    <div class="datagrid">
                        <div class="datagrid-item"><div class="datagrid-title">User</div><div class="datagrid-content">{{ $assignment->user?->name ?? 'User #'.$assignment->user_id }}</div></div>
                        <div class="datagrid-item"><div class="datagrid-title">Email</div><div class="datagrid-content">{{ $assignment->user?->email ?? '—' }}</div></div>
                        <div class="datagrid-item"><div class="datagrid-title">Branch</div><div class="datagrid-content">{{ $assignment->branch?->name ?? 'Branch #'.$assignment->branch_id }}</div></div>
                        <div class="datagrid-item"><div class="datagrid-title">Branch code</div><div class="datagrid-content">{{ $assignment->branch?->code ?? '—' }}</div></div>
                        <div class="datagrid-item"><div class="datagrid-title">Assignment status</div><div class="datagrid-content">{{ $assignment->ended_at ? 'Ended' : 'Active' }}</div></div>
                        <div class="datagrid-item"><div class="datagrid-title">Primary branch</div><div class="datagrid-content">{{ $assignment->is_primary && !$assignment->ended_at ? 'Yes' : 'No' }}</div></div>
                        <div class="datagrid-item"><div class="datagrid-title">Assigned at</div><div class="datagrid-content">{{ $assignment->assigned_at?->format('d M Y H:i') ?? '—' }}</div></div>
                        <div class="datagrid-item"><div class="datagrid-title">Ended at</div><div class="datagrid-content">{{ $assignment->ended_at?->format('d M Y H:i') ?? '—' }}</div></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Actions</h3></div>
                <div class="card-body">
                    @if($canManage && !$assignment->ended_at)
                        <div class="d-grid gap-2">
                            <a href="{{ route('branches.assignments.edit',$assignment->id) }}" class="btn btn-primary">Change primary branch</a>
                            <form method="POST" action="{{ route('branches.assignments.destroy',$assignment->id) }}" onsubmit="return confirm('End this assignment? This cannot be undone.');">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger w-100">End assignment</button>
                            </form>
                        </div>
                    @else
                        <p class="text-secondary mb-0">No actions available for this assignment.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
