@extends('layouts.tenant')
@section('title', 'Loan Penalty')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Loan Penalty #{{ $record->id }}</h2></div><div class="col-auto ms-auto"><a href="{{ route('loans.penalties.index') }}" class="btn btn-outline-secondary">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Record Details</h3></div><div class="card-body"><div class="row g-4"><div class="col-md-6"><div class="text-secondary small">Loan Number</div><div class="fw-semibold">{{ $record->loan->loan_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Rule Code</div><div class="fw-semibold">{{ $record->rule_code }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Installment ID</div><div class="fw-semibold">{{ $record->schedule_id ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Assessed Amount</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->assessed_amount, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Waived Amount</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->waived_amount, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Paid Amount</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text($record->paid_amount, 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Outstanding</div><div class="fw-semibold">{{ \App\Support\Ui\Money::text(\App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::max('0', \App\Support\Money\Decimal::sub($record->assessed_amount, $record->waived_amount, $record->paid_amount))), 2) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Status</div><div class="fw-semibold">{{ ucfirst($record->status) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Assessed At</div><div class="fw-semibold">{{ $record->assessed_at?->format("d M Y H:i") ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Waived By</div><div class="fw-semibold">{{ $record->waivedBy->email ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Waiver Reason</div><div class="fw-semibold">{{ $record->waiver_reason ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Journal Entry ID</div><div class="fw-semibold">{{ $record->journal_entry_id ?? "— (penalties are recognised when received)" }}</div></div></div></div></div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Waivers</h3></div>
        <div class="table-responsive"><table class="table card-table"><thead><tr><th>#</th><th class="text-end">Amount</th><th>Reason</th><th>Status</th><th>Requested</th><th class="text-end">Decision</th></tr></thead><tbody>
        @forelse($waivers as $w)<tr><td>{{ $w->id }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($w->amount, 2) }}</td><td>{{ $w->reason }}</td><td>{{ ucfirst($w->status) }}</td><td>{{ $w->created_at }}</td>
            <td class="text-end">@if($w->status === 'pending' && app(\App\Support\TenantAccess::class)->canManage('loans.penalties.waive', (int) ($record->loan->branch_id ?? 0)) && (int) $w->requested_by !== (int) auth()->id())
                <form method="POST" action="{{ route('loans.penalties.waivers.decide', $w->id) }}" class="d-inline-flex gap-1">@csrf<select name="decision" class="form-select form-select-sm" required><option value="approved">Approve</option><option value="rejected">Reject</option></select><button class="btn btn-sm btn-primary">Decide</button></form>
            @else {{ $w->decided_at ? 'Decided ' . $w->decided_at : '—' }} @endif</td></tr>
        @empty<tr><td colspan="6" class="text-center text-secondary py-3">No waiver requests.</td></tr>@endforelse
        </tbody></table></div>
        @if(in_array($record->status, ['assessed', 'partially_paid', 'partially_waived'], true) && app(\App\Support\TenantAccess::class)->canManage('loans.penalties.assess', (int) ($record->loan->branch_id ?? 0)))
        <form method="POST" action="{{ route('loans.penalties.waivers.store', $record->id) }}">@csrf<div class="card-body row g-2">
            <div class="col-md-3"><label class="form-label required" for="waiver-amount">Amount</label><input placeholder="e.g. 5000" type="number" step="0.0001" min="0" id="waiver-amount" class="form-control" name="amount" required value="{{ old('amount') }}"></div>
            <div class="col-md-7"><label class="form-label required" for="waiver-reason">Reason</label><input placeholder="e.g. Waived after branch manager review" id="waiver-reason" class="form-control" name="reason" minlength="10" maxlength="2000" required value="{{ old('reason') }}"></div>
            <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-primary w-100">Request waiver</button></div>
        </div></form>@endif
    </div>

</div></div>
@endsection
