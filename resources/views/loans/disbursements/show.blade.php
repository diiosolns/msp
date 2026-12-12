@extends('layouts.tenant')
@section('title', 'Disbursement Details')
@section('content')
<div class="page-body"><div class="container-xl">
    <div class="row align-items-center mb-3 g-2">
        <div class="col"><div class="page-pretitle">Loans / Disbursements</div><h2 class="page-title">{{ $record->disbursement_number }}</h2></div>
        <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route('loans.disbursements.index') }}">Back to register</a></div>
    </div>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @php $color = match($record->status) {'completed'=>'success','approved'=>'azure','pending_approval'=>'warning','failed'=>'danger','cancelled'=>'secondary',default=>'secondary'}; @endphp
    <div class="alert alert-info">An approved instruction is <strong>not</strong> proof of payment. The loan is activated only after confirmed settlement, a posted journal, and a repayment schedule.</div>
    <div class="row row-cards">
        <div class="col-lg-8"><div class="card">
            <div class="card-header"><h3 class="card-title">Disbursement information</h3><div class="card-actions"><span class="badge bg-{{ $color }}-lt">{{ ucwords(str_replace('_', ' ', $record->status)) }}</span></div></div>
            <div class="card-body"><div class="row g-4">
                <div class="col-md-6"><div class="subheader">Loan account</div><a href="{{ route('loans.accounts.show', $record->loan_id) }}">{{ $record->loan?->loan_number ?? '—' }}</a></div>
                <div class="col-md-6"><div class="subheader">Client</div><div>{{ $record->loan?->client?->business_name ?: trim(($record->loan?->client?->first_name ?? '').' '.($record->loan?->client?->last_name ?? '')) ?: '—' }}</div></div>
                <div class="col-md-6"><div class="subheader">Branch</div><div>{{ $record->branch?->name ?? '—' }}</div></div>
                <div class="col-md-6"><div class="subheader">Loan product</div><div>{{ $record->loan?->loanProduct?->name ?? '—' }}</div></div>
                <div class="col-md-6"><div class="subheader">Amount</div><div class="h3">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->amount, 2) }}</div></div>
                <div class="col-md-6"><div class="subheader">Upfront fees withheld</div><div>{{ $record->fee_amount === null ? '—' : $record->currency_code . ' ' . \App\Support\Ui\Money::text($record->fee_amount, 2) }}</div></div>
                <div class="col-md-6"><div class="subheader">Net payout</div><div class="fw-semibold">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text(($record->net_amount ?? $record->amount), 2) }}</div></div>
                <div class="col-md-6"><div class="subheader">Payment method</div><div>{{ ucwords(str_replace('_',' ', $record->payment_method)) }}</div></div>
                <div class="col-md-6"><div class="subheader">Destination reference</div><div class="text-break">{{ $record->destination_reference ?: '—' }}</div></div>
                <div class="col-md-6"><div class="subheader">External reference</div><div class="text-break">{{ $record->external_reference ?: '—' }}</div></div>
                <div class="col-md-6"><div class="subheader">Initiated by</div><div>{{ $record->initiatedBy?->name ?? ('User #'.$record->initiated_by) }}</div></div>
                <div class="col-md-6"><div class="subheader">Approved by</div><div>{{ $record->approvedBy?->name ?? ($record->approved_by ? 'User #'.$record->approved_by : '—') }}</div></div>
                <div class="col-md-6"><div class="subheader">Created</div><div>{{ $record->created_at?->format('d M Y, H:i') ?? '—' }}</div></div>
                <div class="col-md-6"><div class="subheader">Disbursed at</div><div>{{ $record->disbursed_at?->format('d M Y, H:i') ?? 'Not confirmed' }}</div></div>
            </div></div>
        </div></div>
        <div class="col-lg-4"><div class="card mb-3"><div class="card-header"><h3 class="card-title">Settlement evidence</h3></div><div class="card-body">
            <div class="mb-3"><div class="subheader">Payment transaction</div><div>{{ $record->paymentTransaction?->transaction_number ?? 'Not linked' }}</div></div>
            <div class="mb-3"><div class="subheader">Payment status</div><div>{{ $record->paymentTransaction?->status ?? '—' }}</div></div>
            <div class="mb-3"><div class="subheader">Accounting journal</div><div>{{ $record->journalEntry?->journal_number ?? 'Not linked' }}</div></div>
            <div><div class="subheader">Journal status</div><div>{{ $record->journalEntry?->status ?? '—' }}</div></div>
            @if($record->status === 'approved' && Route::has('payments.settlements.create'))
                <a class="btn btn-outline-primary w-100 mt-3" href="{{ route('payments.settlements.create', ['source_type' => 'loan_disbursement', 'source_id' => $record->id]) }}">Open settlement</a>
                <p class="text-secondary small mt-2 mb-0">The loan becomes active only when the payout is confirmed and its journal is posted; the schedule is generated then from the sanctioned terms.</p>
            @endif
        </div></div>
        @if($record->status === 'pending_approval' && Route::has('loans.disbursements.approve') && app(\App\Support\TenantAccess::class)->canManage('loans.applications.disburse', (int) $record->branch_id))
        <div class="card"><div class="card-header"><h3 class="card-title">Maker-checker approval</h3></div><div class="card-body">
            <p class="text-secondary">Approval authorizes the instruction but does not transfer funds.</p>
            @if((int)$record->initiated_by === (int)auth()->id())
                <div class="alert alert-warning mb-0">The initiating officer cannot approve this instruction.</div>
            @else
                <form action="{{ route('loans.disbursements.approve', $record->id) }}" method="POST" onsubmit="return confirm('Approve this disbursement instruction? No funds will be transferred by this action.');">
                    @csrf <button type="submit" class="btn btn-primary w-100">Approve instruction</button>
                </form>
            @endif
        </div></div>
        @endif
        </div>
    </div>
</div></div>
@endsection
