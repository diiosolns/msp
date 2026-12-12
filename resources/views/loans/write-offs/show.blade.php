@extends('layouts.tenant')
@section('title', 'Loan Write-Off')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Loan Write-Off #{{ $record->id }}</h2></div><div class="col-auto ms-auto"><a href="{{ route('loans.write-offs.index') }}" class="btn btn-outline-secondary">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Record Details</h3></div><div class="card-body"><div class="row g-4"><div class="col-md-6"><div class="text-secondary small">Loan Number</div><div class="fw-semibold">{{ $record->loan->loan_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Client</div><div class="fw-semibold">{{ $record->loan->client->client_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Principal</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->principal_amount, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Interest</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->interest_amount, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Fees</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->fees_amount, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Penalties</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->penalty_amount, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Reason</div><div class="fw-semibold">{{ $record->reason }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Status</div><div class="fw-semibold">{{ ucfirst($record->status) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Requested By</div><div class="fw-semibold">{{ $record->requestedBy->email ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Decided By</div><div class="fw-semibold">{{ $record->approvedBy->email ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Journal Entry</div><div class="fw-semibold">{{ $record->journal_entry_id ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Posted At</div><div class="fw-semibold">{{ $record->posted_at?->format("d M Y H:i") ?? "—" }}</div></div></div></div></div>
    @if($record->status === 'pending' && Route::has('loans.write-offs.decide'))
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Decision</h3></div><form method="POST" action="{{ route('loans.write-offs.decide',$record->id) }}">@csrf<div class="card-body"><p class="text-secondary">Approval does not change loan balances. Accounting then drafts the write-off journal (principal only) and an independent checker posts it; posting applies the write-off.</p><select class="form-select" name="decision" required><option value="">Select decision</option><option value="approved">Approve</option><option value="rejected">Reject</option></select></div><div class="card-footer"><button class="btn btn-primary" onclick="return confirm('Record this decision?')">Submit Decision</button></div></form></div>
@endif
@if($record->status === 'approved')
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Accounting</h3></div><div class="card-body">
    @php($wJournal = \Illuminate\Support\Facades\DB::table('acc_journal_entries')->where('tenant_id', $record->tenant_id)->where('source_module', 'loans')->where('source_type', 'loan_write_off')->where('source_id', $record->id)->whereNull('reversed_by_id')->orderByDesc('id')->first())
    @if(!$wJournal && app(\App\Support\TenantAccess::class)->canManage('accounting.journals.create', (int) ($record->loan->branch_id ?? 0)))
        <form method="POST" action="{{ route('loans.write-offs.journal', $record->id) }}" class="d-flex gap-2">@csrf<input type="date" class="form-control" name="posting_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required><button class="btn btn-primary">Draft write-off journal</button></form>
    @elseif($wJournal)
        <p>Journal {{ $wJournal->journal_number }} ({{ $wJournal->status }}).</p>
        @if($wJournal->status === 'posted' && app(\App\Support\TenantAccess::class)->canManage('loans.write_offs.decide', (int) ($record->loan->branch_id ?? 0)))
            <form method="POST" action="{{ route('loans.write-offs.finalize', $record->id) }}">@csrf<button class="btn btn-danger">Apply write-off</button></form>
        @endif
    @else <p class="text-secondary mb-0">An accountant drafts the write-off journal.</p> @endif
</div></div>
@endif
<div class="card"><div class="card-header"><h3 class="card-title">Recoveries Against This Write-Off</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Recovery</th><th>Amount</th><th>Recovered At</th></tr></thead><tbody>@forelse($record->loanRecoveries as $item)<tr><td><a href="{{ route('loans.recoveries.show',$item->id) }}">#{{ $item->id }}</a></td><td>{{ \App\Support\Ui\Money::text($item->amount, 2) }}</td><td>{{ $item->recovered_at?->format('d M Y H:i') }}</td></tr>@empty<tr><td colspan="3" class="text-secondary text-center">No recoveries recorded.</td></tr>@endforelse</tbody></table></div></div>
</div></div>
@endsection
