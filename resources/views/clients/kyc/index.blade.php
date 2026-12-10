
@extends('layouts.tenant')
@section('title', 'KYC Approval Queue')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row align-items-center">
            <div class="col">
                <div class="page-pretitle">Clients / Onboarding</div>
                <h2 class="page-title">KYC Approval Queue</h2>
            </div>
            <div class="col-auto">
                <a href="{{ route('clients.index') }}" class="btn btn-outline-secondary">Clients</a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        <div class="card">
            <div class="card-header">
                <form method="GET" action="{{ route('clients.kyc.index') }}" class="d-flex gap-2 ">
                    <input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Search client name or number">
                    <button class="btn btn-primary">Search</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#kycFilters">Advanced Filters</button>
                    <a href="{{ route('clients.kyc.index') }}" class="btn btn-outline-secondary">Reset</a>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Client</th>
                            <th>Branch</th>
                            <th>KYC Status</th>
                            <th>Assigned Reviewer</th>
                            <th>Submitted</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($records as $record)
                            <tr>
                                <td>
                                    <a href="{{ route('clients.show', $record) }}">{{ $record->client_number }}</a>
                                    <div class="text-secondary small">{{ trim($record->first_name . ' ' . $record->last_name) ?: $record->business_name }}</div>
                                </td>
                                <td>{{ $record->branch?->name ?? '—' }}</td>
                                <td>
                                    <span class="badge bg-{{ in_array($record->kyc_status, ['approved', 'verified']) ? 'success' : ($record->kyc_status === 'rejected' ? 'danger' : 'yellow') }}-lt">
                                        {{ ucwords(str_replace('_', ' ', $record->kyc_status)) }}
                                    </span>
                                </td>
                                <td>{{ $reviewers->firstWhere('id', $record->kyc_assigned_to)?->name ?? '—' }}</td>
                                <td>{{ $record->kyc_submitted_at?->format('d M Y') ?? '—' }}</td>
                                <td><a href="{{ route('clients.show', $record) }}#kyc-workflow" class="btn btn-sm btn-outline-primary">Open KYC</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">No clients match your filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer">{{ $records->links() }}</div>
        </div>
    </div>
</div>
<div class="modal modal-blur fade" id="kycFilters" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="GET" action="{{ route('clients.kyc.index') }}">
            <div class="modal-header">
                <h5 class="modal-title">Advanced KYC Filters</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">KYC Status</label>
                    <select class="form-select js-kyc-filter" name="kyc_status">
                        <option value="">All statuses</option>
                        @foreach(['pending', 'submitted', 'approved', 'verified', 'rejected', 'needs_review'] as $status)
                            <option value="{{ $status }}" @selected(request('kyc_status') === $status)>{{ ucwords(str_replace('_', ' ', $status)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Assigned Reviewer</label>
                    <select class="form-select js-kyc-filter" name="assigned_to">
                        <option value="">All reviewers</option>
                        @foreach($reviewers as $reviewer)
                            <option value="{{ $reviewer->id }}" @selected((string) request('assigned_to') === (string) $reviewer->id)>{{ $reviewer->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary">Apply Filters</button>
            </div>
        </form>
    </div>
</div>
<link href="{{ asset('assets/libs/tom-select/dist/css/tom-select.bootstrap5.min.css') }}" rel="stylesheet">
<script src="{{ asset('assets/libs/tom-select/dist/js/tom-select.complete.min.js') }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (!window.TomSelect) return;
        document.querySelectorAll('select.js-kyc-filter').forEach(el => {
            if (!el.tomselect) new TomSelect(el, { create: false, allowEmptyOption: true, dropdownParent: 'body' });
        });
    });
</script>
@endsection
