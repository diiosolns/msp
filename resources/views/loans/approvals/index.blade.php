@extends('layouts.tenant')
@section('title', 'Loan Approval Queue')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Loans / Approval Management</div>
                <h2 class="page-title">Loan Approval Queue</h2>
                <div class="text-secondary mt-1">Review submitted loan applications and record authorized decisions.</div>
            </div>
            <div class="col-auto ms-auto">
                @if(Route::has('loans.approvals.history'))
                    <a href="{{ route('loans.approvals.history') }}" class="btn btn-outline-primary">
                        <i class="ti ti-history me-1"></i> Approval History
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger"><strong>Unable to record decision:</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="card mb-3"><div class="card-body">
        <form method="GET" action="{{ route('loans.approvals.index') }}" class="row g-2 align-items-end">
            <div class="col-md-6"><label class="form-label">Search</label><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Application number, client name or client number"></div>
            <div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">All accessible branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id') === (string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
            <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-fill">Filter</button><a href="{{ route('loans.approvals.index') }}" class="btn btn-outline-secondary">Reset</a></div>
        </form>
    </div></div>
    <div class="card">
        <div class="card-header"><h3 class="card-title">Awaiting Decision</h3><div class="card-actions text-secondary">{{ $records->total() }} application(s)</div></div>
        <div class="table-responsive"><table class="table table-vcenter card-table table-hover">
            <thead><tr><th>Application</th><th>Client</th><th>Loan Product</th><th>Branch</th><th class="text-end">Requested</th><th>Status</th><th>Submitted</th><th class="text-end">Action</th></tr></thead>
            <tbody>
            @forelse($records as $record)
                <tr>
                    <td><a class="fw-semibold" href="{{ route('loans.applications.show', $record->id) }}">{{ $record->application_number }}</a></td>
                    <td>{{ $record->client?->business_name ?: trim(($record->client?->first_name ?? '') . ' ' . ($record->client?->last_name ?? '')) }}<div class="text-secondary small">{{ $record->client?->client_number }}</div></td>
                    <td>{{ $record->loanProduct?->name ?? '—' }}</td>
                    <td>{{ $record->branch?->name ?? '—' }}</td>
                    <td class="text-end text-nowrap">{{ $record->loanProduct?->currency_code ?? '' }} {{ \App\Support\Ui\Money::text($record->requested_amount, 2) }}</td>
                    <td><span class="badge bg-azure-lt">{{ ucwords(str_replace('_', ' ', $record->status)) }}</span></td>
                    <td class="text-secondary text-nowrap">{{ $record->submitted_at?->format('d M Y H:i') ?? '—' }}</td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('loans.applications.show', $record->id) }}" class="btn btn-sm btn-outline-secondary">View</a>
                        @if($canApprove && Route::has('loans.approvals.decide') && $record->eligibility['allowed'])
                            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#decision-{{ $record->id }}">Decide</button>
                        @elseif($canApprove)
                            <div class="small text-secondary">{{ $record->eligibility['reason'] }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-secondary py-5">No applications are awaiting approval.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="card-footer d-flex align-items-center justify-content-between flex-wrap gap-2"><span class="text-secondary small">Showing {{ $records->count() }} of {{ $records->total() }}</span>{{ $records->links() }}</div>
    </div>
    @if($canApprove && Route::has('loans.approvals.decide'))
        @foreach($records as $record)
            @if($record->eligibility['allowed'])
                <div class="modal modal-blur fade" id="decision-{{ $record->id }}" tabindex="-1" aria-labelledby="decision-label-{{ $record->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                        <form method="POST" action="{{ route('loans.approvals.decide', $record->id) }}">
                            @csrf
                            <input type="hidden" name="decision_token" value="{{ $record->decision_token }}">
                            <div class="modal-header"><h3 class="modal-title" id="decision-label-{{ $record->id }}">Decision: {{ $record->application_number }}</h3><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                            <div class="modal-body">
                                <p class="text-secondary">Requested: <strong>{{ $record->loanProduct?->currency_code ?? '' }} {{ \App\Support\Ui\Money::text($record->requested_amount, 2) }}</strong></p>
                                <p class="text-secondary small">Level {{ $record->eligibility['level'] }} of {{ $requiredLevels }}.@if($record->eligibility['can_approve']) Your limit: {{ $record->loanProduct?->currency_code }} {{ \App\Support\Ui\Money::text($record->eligibility['limit'], 2) }}; client exposure {{ \App\Support\Ui\Money::text($record->eligibility['exposure'] ?? 0, 2) }}; you may approve up to {{ \App\Support\Ui\Money::text($record->eligibility['headroom'] ?? 0, 2) }}.@endif</p>
                                @unless($record->eligibility['can_approve'])<div class="alert alert-warning py-2">Approval blocked: {{ $record->eligibility['approve_reason'] }}</div>@endunless
                                <div class="mb-3"><label class="form-label required">Decision</label><select name="decision" class="form-select" required><option value="">Select a decision</option>@if($record->eligibility['can_approve'])<option value="approved">Approve</option>@endif<option value="returned">Return for Correction</option><option value="rejected">Reject</option></select></div>
                                <div class="mb-3"><label class="form-label">Approved Amount (required for approval)</label><input type="number" class="form-control" name="approved_amount" step="0.0001" min="0.0001" max="{{ $record->requested_amount }}" placeholder="{{ $record->requested_amount }}"><div class="form-hint">Subject to your assigned financial approval limit.</div></div>
                                <div><label class="form-label">Notes (required for return or rejection)</label><textarea name="notes" class="form-control" rows="3" maxlength="2000" placeholder="Reason for decision"></textarea></div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Record Decision</button></div>
                        </form>
                    </div></div>
                </div>
            @endif
        @endforeach
    @endif
</div></div>
@endsection
