@extends('layouts.tenant')

@section('title', 'Branches Details')

@section('content')
    <!-- Page Header -->
    <div class="page-header d-print-none">
        <div class="container-xl">
            <div class="row g-2 align-items-center">
                <div class="col">
                    <div class="page-pretitle">Microfinance Management</div>
                    <h2 class="page-title">Branches Details</h2>
                </div>
                <div class="col-auto ms-auto">
                    <div class="btn-list"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Page Body -->
    <div class="page-body">
        <div class="container-xl">
            <div class="row row-cards">
                <!-- Branch Details -->
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Details</h3>
                        </div>
                        <div class="card-body">
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Code</div>
                                <div class="col-sm-8 fw-medium">{{ $record->code ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Name</div>
                                <div class="col-sm-8 fw-medium">{{ $record->name ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Branch Manager</div>
                                <div class="col-sm-8 fw-medium">{{ $record->manager_user_id ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Phone</div>
                                <div class="col-sm-8 fw-medium">{{ $record->phone ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Status</div>
                                <div class="col-sm-8 fw-medium">{{ $record->status ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Region</div>
                                <div class="col-sm-8 fw-medium">{{ $record->region ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">District</div>
                                <div class="col-sm-8 fw-medium">{{ $record->district ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Location</div>
                                <div class="col-sm-8 fw-medium">{{ $record->address ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Opening Date</div>
                                <div class="col-sm-8 fw-medium">{{ $record->opened_at ?? '—' }}</div>
                            </div>
                            <div class="row py-2 border-bottom">
                                <div class="col-sm-4 text-secondary">Created On</div>
                                <div class="col-sm-8 fw-medium">{{ $record->created_at ?? '—' }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Actions</h3>
                        </div>
                        <div class="card-body d-grid gap-2">
                            @php($branchAccess = app(\App\Support\TenantAccess::class))
                            @if($branchAccess->canManage('branches.update') && $branchAccess->hasInstitutionWideAccess())
                                <a href="{{ route('branches.edit', $record->id) }}" class="btn btn-primary">Edit</a>
                            @endif
                            @if($branchAccess->canManage('branches.assign_users'))
                                <a href="{{ route('branches.assignments.create', ['branch_id' => $record->id]) }}" class="btn btn-outline-primary">Assign Employees</a>
                            @endif
                            {{-- Phase 8: the former placeholder links (href="#") now open real screens or the browser's print dialog. --}}
                            <button type="button" class="btn btn-outline-secondary" onclick="window.print()">Print</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
