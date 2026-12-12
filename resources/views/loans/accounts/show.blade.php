@extends('layouts.tenant')
@section('title', 'Loan Account ' . $record->loan_number)
@section('content')
@php
    $clientName = $record->client?->business_name ?: trim(($record->client?->first_name ?? '') . ' ' . ($record->client?->last_name ?? ''));
    $totalOutstanding = (string) \App\Support\Money\Decimal::add($record->principal_outstanding, $record->interest_outstanding,
        $record->fees_outstanding, $record->penalty_outstanding);
@endphp
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Loan account</div>
                <h2 class="page-title">{{ $record->loan_number }}</h2>
                <div class="mt-2"><x-ui.status :status="$record->status" :label="ucwords(str_replace('_', ' ', $record->status))" />
                    <span class="text-secondary ms-2">{{ $clientName ?: 'Unknown client' }}</span>
                </div>
            </div>
            <div class="col-12 col-md-auto ms-md-auto d-print-none msp-actions">
                @if(Route::has('loans.applications.show'))
                    <a class="btn btn-outline-secondary" href="{{ route('loans.applications.show', $record->application_id) }}"><i class="ti ti-file-text me-1"></i>Application</a>
                @endif
                <a class="btn btn-outline-secondary" href="{{ route('loans.accounts.index') }}"><i class="ti ti-arrow-left me-1"></i>Back to Accounts</a>
            </div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="row row-cards mb-3">
        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body">
            <div class="text-secondary mb-1">Original Principal</div>
            <div class="h3 mb-0"><x-ui.money :amount="$record->principal_amount" :currency="$record->currency_code" :decimals="2" /></div>
        </div></div></div>
        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body">
            <div class="text-secondary mb-1">Principal Outstanding</div>
            <div class="h3 mb-0"><x-ui.money :amount="$record->principal_outstanding" :currency="$record->currency_code" :decimals="2" /></div>
        </div></div></div>
        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body">
            <div class="text-secondary mb-1">Total Outstanding</div>
            <div class="h3 mb-0"><x-ui.money :amount="$totalOutstanding" :currency="$record->currency_code" :decimals="2" /></div>
        </div></div></div>
        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body">
            <div class="text-secondary mb-1">Days Past Due</div>
            <div class="h3 mb-0 {{ $record->days_past_due > 0 ? 'text-danger' : '' }}">{{ $record->days_past_due }}</div>
        </div></div></div>
    </div>

    <div class="row row-cards mb-3">
        <div class="col-lg-7"><div class="card h-100">
            <div class="card-header"><h3 class="card-title">Loan Details</h3></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5 text-secondary">Loan Number</dt><dd class="col-sm-7">{{ $record->loan_number }}</dd>
                    <dt class="col-sm-5 text-secondary">Application</dt><dd class="col-sm-7">{{ $record->application?->application_number ?? '—' }}</dd>
                    <dt class="col-sm-5 text-secondary">Client</dt><dd class="col-sm-7">{{ $clientName ?: '—' }} <span class="text-secondary">({{ $record->client?->client_number ?? '—' }})</span></dd>
                    <dt class="col-sm-5 text-secondary">Branch</dt><dd class="col-sm-7">{{ $record->branch?->name ?? '—' }}</dd>
                    <dt class="col-sm-5 text-secondary">Product</dt><dd class="col-sm-7">{{ $record->loanProduct?->name ?? '—' }}</dd>
                    <dt class="col-sm-5 text-secondary">Currency</dt><dd class="col-sm-7">{{ $record->currency_code }}</dd>
                    <dt class="col-sm-5 text-secondary">Interest Method</dt><dd class="col-sm-7">{{ ucwords(str_replace('_', ' ', $record->interest_method)) }}</dd>
                    <dt class="col-sm-5 text-secondary">Annual Interest Rate</dt><dd class="col-sm-7">{{ \App\Support\Ui\Money::text($record->annual_interest_rate, 2) }}%</dd>
                    <dt class="col-sm-5 text-secondary">Term</dt><dd class="col-sm-7">{{ $record->term }} {{ $record->term_unit }}</dd>
                    <dt class="col-sm-5 text-secondary">Repayment Frequency</dt><dd class="col-sm-7">{{ ucwords(str_replace('_', ' ', $record->repayment_frequency)) }}</dd>
                    <dt class="col-sm-5 text-secondary">Disbursed</dt><dd class="col-sm-7">{{ $record->disbursed_at?->format('d M Y') ?? 'Not disbursed' }}</dd>
                    <dt class="col-sm-5 text-secondary">First Due Date</dt><dd class="col-sm-7">{{ $record->first_due_date?->format('d M Y') ?? '—' }}</dd>
                    <dt class="col-sm-5 text-secondary">Maturity Date</dt><dd class="col-sm-7">{{ $record->maturity_date?->format('d M Y') ?? '—' }}</dd>
                    <dt class="col-sm-5 text-secondary">Closed At</dt><dd class="col-sm-7">{{ $record->closed_at?->format('d M Y H:i') ?? '—' }}</dd>
                    <dt class="col-sm-5 text-secondary">Written Off At</dt><dd class="col-sm-7">{{ $record->written_off_at?->format('d M Y H:i') ?? '—' }}</dd>
                    <dt class="col-sm-5 text-secondary">Version</dt><dd class="col-sm-7">{{ $record->version }}</dd>
                </dl>
            </div>
        </div></div>
        <div class="col-lg-5"><div class="card h-100">
            <div class="card-header"><h3 class="card-title">Balance Breakdown</h3></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-7 text-secondary">Principal Outstanding</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->principal_outstanding" :currency="$record->currency_code" :decimals="2" /></dd>
                    <dt class="col-7 text-secondary">Interest Outstanding</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->interest_outstanding" :currency="$record->currency_code" :decimals="2" /></dd>
                    <dt class="col-7 text-secondary">Fees Outstanding</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->fees_outstanding" :currency="$record->currency_code" :decimals="2" /></dd>
                    <dt class="col-7 text-secondary">Penalty Outstanding</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->penalty_outstanding" :currency="$record->currency_code" :decimals="2" /></dd>
                    <dt class="col-7 border-top pt-2">Total Outstanding</dt><dd class="col-5 text-end border-top pt-2 fw-bold"><x-ui.money :amount="$totalOutstanding" :currency="$record->currency_code" :decimals="2" /></dd>
                    <dt class="col-7 text-secondary">Total Paid</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->total_paid" :currency="$record->currency_code" :decimals="2" /></dd>
                </dl>
                <div class="alert alert-info mt-3 mb-0" role="note">
                    Balances are maintained by the loan posting and repayment workflows, not edited on this page.
                </div>
            </div>
        </div></div>
    </div>

    <div class="card mb-3" id="schedule">
        <div class="card-header"><h3 class="card-title">Repayment Schedule</h3><div class="card-actions text-secondary">{{ $schedules->total() }} installment(s)</div></div>
        <div class="table-responsive"><table class="table table-vcenter card-table table-hover msp-stack">
            <thead><tr><th>#</th><th>Due Date</th><th class="text-end">Principal Due</th><th class="text-end">Interest Due</th><th class="text-end">Fees / Penalties</th><th class="text-end">Principal Paid</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($schedules as $schedule)
                    <tr>
                        <td>{{ $schedule->installment_number }}</td>
                        <td>{{ $schedule->due_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end"><x-ui.money :amount="$schedule->principal_due" :currency="$record->currency_code" :decimals="2" /></td>
                        <td class="text-end"><x-ui.money :amount="$schedule->interest_due" :currency="$record->currency_code" :decimals="2" /></td>
                        <td class="text-end"><x-ui.money :amount="(string) \App\Support\Money\Decimal::add($schedule->fees_due, $schedule->penalty_due)" :currency="$record->currency_code" :decimals="2" /></td>
                        <td class="text-end"><x-ui.money :amount="$schedule->principal_paid" :currency="$record->currency_code" :decimals="2" /></td>
                        <td><x-ui.status :status="$schedule->status" :label="ucwords(str_replace('_', ' ', $schedule->status))" /></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">No repayment schedule has been generated.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($schedules->hasPages())<div class="card-footer">{{ $schedules->fragment('schedule')->links() }}</div>@endif
    </div>

    <div class="card mb-3" id="disbursements">
        <div class="card-header"><h3 class="card-title">Disbursement History</h3><div class="card-actions text-secondary">{{ $disbursements->total() }} record(s)</div></div>
        <div class="table-responsive"><table class="table table-vcenter card-table table-hover msp-stack">
            <thead><tr><th>Reference</th><th>Date</th><th>Payment Method</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($disbursements as $disbursement)
                    <tr>
                        <td>{{ $disbursement->disbursement_number }}</td>
                        <td>{{ $disbursement->disbursed_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td>{{ ucwords(str_replace('_', ' ', $disbursement->payment_method)) }}</td>
                        <td class="text-end"><x-ui.money :amount="$disbursement->amount" :currency="$disbursement->currency_code" :decimals="2" /></td>
                        <td><x-ui.status :status="$disbursement->status" :label="ucwords(str_replace('_', ' ', $disbursement->status))" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">No disbursements recorded.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($disbursements->hasPages())<div class="card-footer">{{ $disbursements->fragment('disbursements')->links() }}</div>@endif
    </div>

    <div class="card" id="repayments">
        <div class="card-header"><h3 class="card-title">Repayment History</h3><div class="card-actions text-secondary">{{ $repayments->total() }} record(s)</div></div>
        <div class="table-responsive"><table class="table table-vcenter card-table table-hover msp-stack">
            <thead><tr><th>Receipt Number</th><th>Received</th><th>Value Date</th><th>Method</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($repayments as $repayment)
                    <tr>
                        <td>{{ $repayment->receipt_number }}</td>
                        <td>{{ $repayment->received_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td>{{ $repayment->value_date?->format('d M Y') ?? '—' }}</td>
                        <td>{{ ucwords(str_replace('_', ' ', $repayment->payment_method)) }}</td>
                        <td class="text-end"><x-ui.money :amount="$repayment->amount" :currency="$repayment->currency_code" :decimals="2" /></td>
                        <td><x-ui.status :status="$repayment->status" :label="ucwords(str_replace('_', ' ', $repayment->status))" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">No repayments recorded.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($repayments->hasPages())<div class="card-footer">{{ $repayments->fragment('repayments')->links() }}</div>@endif
    </div>
    <div class="card mt-3" id="reconciliation"><div class="card-header"><h3 class="card-title">Schedule, balances and ledger</h3></div>
        <div class="table-responsive"><table class="table card-table"><thead><tr><th>Check</th><th>Result</th><th>Detail</th></tr></thead><tbody>
        @foreach($reconciliation as $c)<tr><td>{{ $c['check'] }}</td><td><span class="badge {{ $c['ok'] ? 'bg-green-lt' : 'bg-danger-lt' }}">{{ $c['ok'] ? 'Agrees' : 'Differs' }}</span></td><td class="text-secondary">{{ $c['detail'] }}</td></tr>@endforeach
        </tbody></table></div>
    </div>
</div></div>
@endsection
