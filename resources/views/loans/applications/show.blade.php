@extends('layouts.tenant')
@section('title', 'Loan Application ' . $record->application_number)
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2">
    <div class="col"><div class="page-pretitle">Loans / Applications</div><h2 class="page-title">{{ $record->application_number }}</h2><div class="text-secondary mt-1">Application details, security and supporting documents</div></div>
    <div class="col-auto ms-auto d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('loans.applications.index') }}">Back to List</a>
        @if(in_array($record->status, ['draft', 'returned'], true))<a class="btn btn-primary" href="{{ route('loans.applications.edit', $record->id) }}">Edit Application</a>@endif
    </div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <div class="row row-cards mb-3">
        <div class="col-md-3"><div class="card"><div class="card-body"><div class="text-secondary">Requested Amount</div><div class="h2 mb-0">{{ $record->loanProduct?->currency_code }} {{ \App\Support\Ui\Money::text($record->requested_amount, 2) }}</div></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><div class="text-secondary">Status</div><div class="h2 mb-0">{{ ucwords(str_replace('_', ' ', $record->status)) }}</div></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><div class="text-secondary">Term</div><div class="h2 mb-0">{{ $record->term }} {{ $record->term_unit }}</div></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><div class="text-secondary">Annual Interest Rate</div><div class="h2 mb-0">{{ \App\Support\Ui\Money::text($record->interest_rate, 2) }}%</div></div></div></div>
    </div>
    <div class="row row-cards mb-3"><div class="col-lg-8"><div class="card h-100"><div class="card-header"><h3 class="card-title">Application Information</h3></div><div class="card-body"><dl class="row mb-0">
        <dt class="col-sm-4 mb-2">Application Number</dt><dd class="col-sm-8">{{ $record->application_number }}</dd>
        <dt class="col-sm-4 mb-2">Client</dt><dd class="col-sm-8">{{ $record->client?->business_name ?: trim(($record->client?->first_name ?? '') . ' ' . ($record->client?->last_name ?? '')) }} <span class="text-secondary">({{ $record->client?->client_number }})</span></dd>
        <dt class="col-sm-4 mb-2">Branch</dt><dd class="col-sm-8">{{ $record->branch?->name ?? '—' }}</dd>
        <dt class="col-sm-4 mb-2">Group</dt><dd class="col-sm-8">{{ $record->group?->name ?? 'Individual application' }}</dd>
        <dt class="col-sm-4 mb-2">Loan Product</dt><dd class="col-sm-8">{{ $record->loanProduct?->name ?? '—' }} <span class="text-secondary">{{ $record->loanProduct?->code }}</span></dd>
        <dt class="col-sm-4 mb-2">Approved Amount</dt><dd class="col-sm-8">{{ $record->approved_amount === null ? 'Not yet approved' : \App\Support\Ui\Money::text($record->approved_amount, 2) }}</dd>
        <dt class="col-sm-4 mb-2">Assigned Officer</dt><dd class="col-sm-8">{{ $record->assignedOfficer?->name ?? '—' }}</dd>
        <dt class="col-sm-4 mb-2">Purpose</dt><dd class="col-sm-8" style="white-space:pre-wrap">{{ $record->purpose ?: '—' }}</dd>
        <dt class="col-sm-4 mb-2">Created</dt><dd class="col-sm-8">{{ $record->created_at?->format('d M Y, H:i') }}</dd>
        <dt class="col-sm-4 mb-2">Submitted</dt><dd class="col-sm-8">{{ $record->submitted_at?->format('d M Y, H:i') ?? 'Not submitted' }}</dd>
        @if($record->rejection_reason)<dt class="col-sm-4 mb-2">Rejection Reason</dt><dd class="col-sm-8">{{ $record->rejection_reason }}</dd>@endif
        @if($record->risk_score !== null)<dt class="col-sm-4 mb-2">Risk Score</dt><dd class="col-sm-8">{{ $record->risk_score }}</dd>@endif
    </dl></div></div></div>
    <div class="col-lg-4"><div class="card h-100"><div class="card-header"><h3 class="card-title">Workflow</h3></div><div class="card-body"><p class="text-secondary">New applications start as drafts. Only draft or returned applications can be edited.</p>
        @if(in_array($record->status, ['draft', 'returned'], true) && Route::has('loans.applications.submit'))
            <form method="POST" action="{{ route('loans.applications.submit', $record->id) }}" onsubmit="return confirm('Submit this application for review? You will no longer be able to edit it.');">@csrf<button type="submit" class="btn btn-success w-100">Submit for Review</button></form>
        @elseif($record->status === 'approved')
            @php($account = \App\Models\Loans\LoanAccount::query()->where('tenant_id', $record->tenant_id)->where('application_id', $record->id)->first())
            @if($account)
                <div class="alert alert-success mb-2">Loan account {{ $account->loan_number }} ({{ str_replace('_', ' ', $account->status) }}).</div>
                @if(Route::has('loans.accounts.show'))<a class="btn btn-outline-primary w-100" href="{{ route('loans.accounts.show', $account->id) }}">Open loan account</a>@endif
            @elseif(app(\App\Support\TenantAccess::class)->canManage('loans.applications.disburse', (int) $record->branch_id))
                <p class="text-secondary">Approved before account opening was tied to the final decision. Open the account from the sanctioned terms to start disbursement.</p>
                <form method="POST" action="{{ route('loans.accounts.open', $record->id) }}" onsubmit="return confirm('Open the loan account from the approved terms?');">@csrf<button type="submit" class="btn btn-primary w-100">Open loan account</button></form>
            @else <div class="alert alert-info mb-0">Approved; a user who may disburse loans opens the account.</div> @endif
        @else <div class="alert alert-info mb-0">{{ in_array($record->status, ['draft', 'returned'], true) ? 'Submission action has not been enabled in routes.' : 'Application is in the review/decision workflow.' }}</div> @endif
    </div></div></div></div>
    <div class="row row-cards mb-3"><div class="col-lg-6"><div class="card h-100"><div class="card-header"><h3 class="card-title">Pledged Collateral</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Collateral</th><th class="text-end">Pledged Value</th><th>Status</th></tr></thead><tbody>
        @forelse($record->loanApplicationCollaterals as $pledge)<tr><td>{{ $pledge->collateral?->collateral_type ?? 'Collateral #' . $pledge->collateral_id }}<div class="text-secondary small">#{{ $pledge->collateral_id }}</div></td><td class="text-end">{{ \App\Support\Ui\Money::text($pledge->pledged_value, 2) }}</td><td>{{ ucfirst($pledge->status) }}</td></tr>@empty<tr><td colspan="3" class="text-secondary text-center py-4">No collateral pledged.</td></tr>@endforelse
    </tbody></table></div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><h3 class="card-title">Guarantors</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Guarantor</th><th class="text-end">Guaranteed Amount</th><th>Status</th></tr></thead><tbody>
        @forelse($record->loanApplicationGuarantors as $guarantee)<tr><td>{{ $guarantee->guarantor?->full_name ?? 'Guarantor #' . $guarantee->guarantor_id }}<div class="text-secondary small">{{ $guarantee->guarantor?->phone }}</div></td><td class="text-end">{{ \App\Support\Ui\Money::text($guarantee->guaranteed_amount, 2) }}</td><td>{{ ucfirst($guarantee->status) }}</td></tr>@empty<tr><td colspan="3" class="text-secondary text-center py-4">No guarantors assigned.</td></tr>@endforelse
    </tbody></table></div></div></div></div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Supporting Documents</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Type</th><th>Uploaded By</th><th>Uploaded On</th><th>Verified</th><th class="text-end">File</th></tr></thead><tbody>
        @forelse($record->loanApplicationDocuments as $document)<tr><td>{{ $document->document_type }}</td><td>{{ $document->uploadedBy?->name ?? '—' }}</td><td>{{ $document->created_at?->format('d M Y') }}</td><td>{{ $document->verified_at ? $document->verified_at->format('d M Y') : 'Pending' }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.applications.show', ['application' => $record->id, 'download_document' => $document->id]) }}">Download</a></td></tr>
        @empty<tr><td colspan="5" class="text-secondary text-center py-4">No supporting documents uploaded.</td></tr>@endforelse
    </tbody></table></div></div>
    @if($record->metadata)<div class="card"><div class="card-header"><h3 class="card-title">Additional Metadata</h3></div><div class="card-body"><pre class="mb-0" style="white-space:pre-wrap">{{ json_encode($record->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div></div>@endif
</div></div>
@endsection
