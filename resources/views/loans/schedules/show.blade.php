@extends('layouts.tenant')
@section('title', 'Installment Details')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2"><div class="col">
    <div class="page-pretitle">Loans / Repayment Schedules</div><h2 class="page-title">Installment #{{ $record->installment_number }}</h2>
    <div class="text-secondary mt-1">Loan {{ $loan->loan_number }}</div>
</div><div class="col-auto ms-auto"><a href="{{ route('loans.schedules.index', ['loan_id' => $loan->id]) }}" class="btn btn-outline-secondary">Back to schedule</a>
@if(Route::has('loans.accounts.show'))<a href="{{ route('loans.accounts.show', $loan->id) }}" class="btn btn-primary">Loan account</a>@endif</div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="row row-cards">
    <div class="col-lg-5"><div class="card"><div class="card-header"><h3 class="card-title">Installment details</h3></div><div class="card-body">
        <dl class="row mb-0"><dt class="col-6">Loan</dt><dd class="col-6">{{ $loan->loan_number }}</dd>
        <dt class="col-6">Due date</dt><dd class="col-6">{{ $record->due_date }}</dd>
        <dt class="col-6">Status</dt><dd class="col-6"><span class="badge bg-azure-lt">{{ ucfirst(str_replace('_', ' ', $record->status)) }}</span></dd>
        <dt class="col-6">Paid at</dt><dd class="col-6">{{ $record->paid_at ?? '—' }}</dd>
        <dt class="col-6">Opening principal</dt><dd class="col-6">{{ $loan->currency_code }} {{ \App\Support\Ui\Money::text($record->opening_principal, 2) }}</dd>
        </dl></div></div></div>
    <div class="col-lg-7"><div class="card"><div class="card-header"><h3 class="card-title">Due and paid breakdown</h3></div>
        <div class="table-responsive"><table class="table card-table"><thead><tr><th>Component</th><th class="text-end">Due</th><th class="text-end">Paid</th><th class="text-end">Remaining</th></tr></thead><tbody>
        @foreach(['principal' => 'Principal', 'interest' => 'Interest', 'fees' => 'Fees', 'penalty' => 'Penalty'] as $field => $label)
            @php($due = \App\Support\Money\Decimal::fmt($record->{$field.'_due'})) @php($paid = \App\Support\Money\Decimal::fmt($record->{$field.'_paid'}))
            <tr><td>{{ $label }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($due, 2) }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($paid, 2) }}</td><td class="text-end">{{ \App\Support\Ui\Money::text(\App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::max('0', \App\Support\Money\Decimal::sub($due, $paid))), 2) }}</td></tr>
        @endforeach
        </tbody></table></div><div class="card-footer text-secondary">Amounts in {{ $loan->currency_code }}. Payments are managed through the repayment module.</div>
    </div></div>
    <div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Loan repayment schedule</h3></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>#</th><th>Due date</th><th>Principal due</th><th>Interest due</th><th>Status</th><th></th></tr></thead><tbody>
        @foreach($neighborRows as $row)<tr class="{{ (int)$row->id === (int)$record->id ? 'table-active' : '' }}"><td>{{ $row->installment_number }}</td><td>{{ $row->due_date }}</td><td>{{ \App\Support\Ui\Money::text($row->principal_due, 2) }}</td><td>{{ \App\Support\Ui\Money::text($row->interest_due, 2) }}</td><td>{{ ucfirst(str_replace('_', ' ', $row->status)) }}</td><td class="text-end"><a href="{{ route('loans.schedules.show', $row->id) }}">View</a></td></tr>@endforeach
        </tbody></table></div><div class="card-footer">{{ $neighborRows->links() }}</div></div></div>
</div></div></div>
@endsection
