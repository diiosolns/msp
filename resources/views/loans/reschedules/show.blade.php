@extends('layouts.tenant')
@section('title', 'Loan Rescheduling Request')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2"><div class="col"><div class="page-pretitle">Loans / Rescheduling</div><h2 class="page-title">Rescheduling Request #{{ $record->id }}</h2><div class="text-secondary mt-1">Loan {{ $loan->loan_number }}</div></div>
<div class="col-auto ms-auto"><a href="{{ route('loans.reschedules.index') }}" class="btn btn-outline-secondary">Back to register</a>@if(Route::has('loans.accounts.show'))<a href="{{ route('loans.accounts.show', $loan->id) }}" class="btn btn-primary">Loan account</a>@endif</div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="row row-cards">
        <div class="col-lg-5"><div class="card"><div class="card-header"><h3 class="card-title">Request details</h3><div class="card-actions"><span class="badge {{ $record->status === 'effective' ? 'bg-green-lt' : 'bg-yellow-lt' }}">{{ ucfirst($record->status) }}</span></div></div><div class="card-body">
            <dl class="row mb-0"><dt class="col-5">Loan</dt><dd class="col-7">{{ $loan->loan_number }}</dd><dt class="col-5">Requested by</dt><dd class="col-7">User #{{ $record->requested_by }}</dd>
            <dt class="col-5">Approved by</dt><dd class="col-7">{{ $record->approved_by ? 'User #'.$record->approved_by : '—' }}</dd>
            <dt class="col-5">Approved at</dt><dd class="col-7">{{ $record->approved_at ?? '—' }}</dd>
            <dt class="col-5">Effective at</dt><dd class="col-7">{{ $record->effective_at ?? 'Not yet effective' }}</dd>
            <dt class="col-5">Requested at</dt><dd class="col-7">{{ $record->created_at }}</dd></dl>
            <hr><div class="text-secondary small mb-1">Reason</div><div style="white-space:pre-wrap">{{ $record->reason }}</div>
        </div></div>
        @if($record->status === 'pending' && Route::has('loans.reschedules.decide') && (int)$record->requested_by !== (int)auth()->id())
            <div class="card mt-3"><div class="card-header"><h3 class="card-title">Decision</h3></div><div class="card-body">
                <p class="text-secondary">Only authorized approvers may record a decision. Approval does not immediately change the repayment schedule.</p>
                <form method="POST" action="{{ route('loans.reschedules.decide', $record->id) }}" class="d-flex gap-2">@csrf
                    <button class="btn btn-success" type="submit" name="decision" value="approved" onclick="return confirm('Approve this rescheduling request?')">Approve</button>
                    <button class="btn btn-outline-danger" type="submit" name="decision" value="rejected" onclick="return confirm('Reject this rescheduling request?')">Reject</button>
                </form>
            </div></div>
        @endif
        @if($record->status === 'approved' && !$record->effective_at && app(\App\Support\TenantAccess::class)->canManage('loans.reschedules.decide', (int) $loan->branch_id))
            <div class="card mt-3"><div class="card-header"><h3 class="card-title">Make effective</h3></div><div class="card-body">
                <p class="text-secondary">Replaces the unpaid installments with a schedule generated from the approved terms and maturity. Installments with payments are kept; overdue interest, unpaid fees and penalties are carried forward.</p>
                <form method="POST" action="{{ route('loans.reschedules.apply', $record->id) }}" onsubmit="return confirm('Generate and apply the new schedule?');">@csrf<button class="btn btn-primary" type="submit">Apply rescheduling</button></form>
            </div></div>
        @endif
        </div>
        <div class="col-lg-7"><div class="card"><div class="card-header"><h3 class="card-title">Old vs proposed terms</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Field</th><th>Previous</th><th>Proposed</th></tr></thead><tbody>
            @foreach(['term'=>'Term','term_unit'=>'Term unit','repayment_frequency'=>'Repayment frequency','annual_interest_rate'=>'Annual interest rate','maturity_date'=>'Maturity date'] as $key=>$label)
                <tr><td>{{ $label }}</td><td>{{ $oldTerms[$key] ?? '—' }}</td><td>{{ $newTerms[$key] ?? '—' }}</td></tr>
            @endforeach
        </tbody></table></div><div class="card-footer text-secondary">Terms are proposed until the reschedule status becomes Effective.</div></div></div>
        <div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Current repayment schedule</h3></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Installment</th><th>Due date</th><th>Principal due</th><th>Interest due</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse($schedule as $row)<tr><td>#{{ $row->installment_number }}</td><td>{{ $row->due_date }}</td><td>{{ $loan->currency_code }} {{ \App\Support\Ui\Money::text($row->principal_due, 2) }}</td><td>{{ \App\Support\Ui\Money::text($row->interest_due, 2) }}</td><td>{{ ucfirst(str_replace('_', ' ', $row->status)) }}</td><td class="text-end">@if(Route::has('loans.schedules.show'))<a href="{{ route('loans.schedules.show', $row->id) }}">View</a>@endif</td></tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-4">No installments found.</td></tr>@endforelse
        </tbody></table></div><div class="card-footer">{{ $schedule->links() }}</div></div></div>
    </div>
</div></div>
@endsection
