@extends('layouts.tenant')

@section('title', 'Clients')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management</div>
                <h2 class="page-title">Clients</h2>
            </div>
            <div class="col-auto ms-auto">
                @if(app(\App\Support\TenantAccess::class)->canManage('clients.create'))
                <a href="{{ route('clients.create') }}" class="btn btn-primary">
                    Add New Client
                </a>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-header">
                <form method="GET" action="{{ route('clients.index') }}" class="w-100">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <input
                                type="search"
                                name="search"
                                class="form-control"
                                placeholder="Search clients..."
                                value="{{ request('search') }}"
                            >
                        </div>
                        <div class="col-auto"><button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#clientAdvancedFilters">Advanced Filters</button></div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-primary">
                                Filter
                            </button>
                        </div>
                        <div class="col-auto">
                            <a href="{{ route('clients.index') }}" class="btn btn-outline-secondary">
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
                            <th>Client No.</th>
                            <th>Client Name</th>
                            <th>Phone</th>
                            <th>Branch</th>
                            <th>KYC</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($clients as $record)
                            <tr>
                                <td class="fw-medium">
                                    {{ $record->client_number ?? '—' }}
                                </td>
                                <td>
                                    {{ trim(implode(' ', array_filter([
                                        $record->first_name,
                                        $record->middle_name,
                                        $record->last_name
                                    ]))) ?: ($record->business_name ?? '—') }}
                                </td>
                                <td>{{ $record->phone ?? '—' }}</td>
                                <td>{{ $record->branch?->name ?? '—' }}</td>
                                <td>
                                    @php
                                        $kyc = $record->kyc_status ?? 'rejected';
                                        $badgeClass = match ($kyc) {
                                            'verified', 'approved' => 'bg-green-lt',
                                            'submitted' => 'bg-blue-lt',
                                            'needs_review' => 'bg-yellow-lt',
                                            'rejected' => 'bg-red-lt',
                                            'pending' => 'bg-yellow-lt',
                                            default => 'bg-secondary-lt',
                                        };
                                    @endphp
                                    <span class="badge {{ $badgeClass }}">
                                        {{ ucfirst($kyc) }}
                                    </span>
                                </td>
                                <td>
                                    @php
                                        $status = $record->status ?? 'inactive';
                                        $badgeClass = match ($status) {
                                            'active' => 'bg-green-lt',
                                            'suspended' => 'bg-red-lt',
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
                                        <a href="{{ route('clients.show', $record->id) }}"
                                           class="btn btn-sm btn-outline-primary">
                                            View
                                        </a>
                                        @if(app(\App\Support\TenantAccess::class)->canManage('clients.update', $record->branch_id === null ? null : (int) $record->branch_id))
                                        <a href="{{ route('clients.edit', $record->id) }}"
                                           class="btn btn-sm btn-outline-secondary">
                                            Edit
                                        </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-5">
                                    No clients found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($clients->hasPages())
                <div class="card-footer d-flex align-items-center">
                    <div class="text-secondary">
                        Showing {{ $clients->firstItem() }} to
                        {{ $clients->lastItem() }} of
                        {{ $clients->total() }} clients
                    </div>
                    <div class="ms-auto">
                        {{ $clients->links() }}
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="clientAdvancedFilters" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form method="GET" class="modal-content" action="{{ route('clients.index') }}"><div class="modal-header"><h5 class="modal-title">Advanced Client Filters</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="mb-3"><label class="form-label">Status</label><select name="status" class="form-select js-client-filter"><option value="">All</option>@foreach(['pending','active','inactive','suspended'] as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div><div class="mb-3"><label class="form-label">KYC Status</label><select name="kyc_status" class="form-select js-client-filter"><option value="">All</option>@foreach(['pending','submitted','approved','verified','rejected','needs_review'] as $status)<option value="{{ $status }}" @selected(request('kyc_status')===$status)>{{ ucwords(str_replace('_',' ',$status)) }}</option>@endforeach</select></div><div class="mb-3"><label class="form-label">Client Type</label><select name="client_type" class="form-select js-client-filter"><option value="">All</option><option value="individual" @selected(request('client_type')==='individual')>Individual</option><option value="business" @selected(request('client_type')==='business')>Business</option></select></div><div class="mb-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select js-client-filter"><option value="">All accessible branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id')===(string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></div></div><div class="modal-footer"><button class="btn btn-primary">Apply Filters</button></div></form></div></div>
<link href="{{ asset('assets/libs/tom-select/dist/css/tom-select.bootstrap5.min.css') }}" rel="stylesheet"><script src="{{ asset('assets/libs/tom-select/dist/js/tom-select.complete.min.js') }}"></script><script>document.addEventListener('DOMContentLoaded',()=>{if(!window.TomSelect)return;document.querySelectorAll('select.js-client-filter').forEach(el=>{if(!el.tomselect)new TomSelect(el,{create:false,allowEmptyOption:true,dropdownParent:'body'});});});</script>

@endsection
