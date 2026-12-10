@extends('layouts.tenant')
@section('title','Accounts details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><div><h2 class="page-title">Accounts details</h2><p class="text-secondary mb-0">Record #{{ $record->id }}</p></div><div class="d-flex gap-2"><a href="{{ route('savings.accounts.index') }}" class="btn btn-outline-secondary">Back to register</a></div></div>
    @include('savings._alerts')
    @include('savings._details',['fields'=>[
            'Account number' => $record->account_number,
            'Client ID' => $record->client_id,
            'Product' => $record->savingsProduct?->name,
            'Branch' => $record->branch?->name,
            'Currency' => $record->currency_code,
            'Ledger balance' => $record->ledger_balance,
            'Available balance' => $record->available_balance,
            'Accrued interest' => $record->accrued_interest,
            'Status' => $record->status,
            'Opened' => $record->opened_at?->format("Y-m-d H:i"),
            'Closed' => $record->closed_at?->format("Y-m-d H:i")
    ]])
    <div class="row row-cards mt-1">
<div class="col-lg-12"><div class="card"><div class="card-header"><h3 class="card-title">Recent transactions</h3></div><div class="table-responsive"><table class="table card-table table-vcenter"><thead><tr><th>Number</th><th>Type</th><th>Amount</th><th>Status</th></tr></thead><tbody>@forelse($transactions as $t)<tr><td><a href="{{ route('savings.transactions.show',$t->id) }}">{{ $t->transaction_number }}</a></td><td>{{ $t->transaction_type }}</td><td>{{ number_format((float)$t->amount,4) }}</td><td>{{ $t->status }}</td></tr>@empty<tr><td colspan="4">No transactions.</td></tr>@endforelse</tbody></table></div></div></div>
<div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Recent holds</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Reason</th><th>Amount</th><th>Status</th></tr></thead><tbody>@forelse($holds as $h)<tr><td><a href="{{ route('savings.holds.show',$h->id) }}">{{ $h->reason }}</a></td><td>{{ $h->amount }}</td><td>{{ $h->status }}</td></tr>@empty<tr><td colspan="3">No holds.</td></tr>@endforelse</tbody></table></div></div></div>
<div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Recent interest accruals</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Date</th><th>Amount</th><th>Posted</th></tr></thead><tbody>@forelse($interest as $i)<tr><td><a href="{{ route('savings.interest.show',$i->id) }}">{{ $i->accrual_date?->format('Y-m-d') }}</a></td><td>{{ $i->interest_amount }}</td><td>{{ $i->posted ? 'Yes' : 'No' }}</td></tr>@empty<tr><td colspan="3">No accruals.</td></tr>@endforelse</tbody></table></div></div></div>
</div>
</div>
@endsection
