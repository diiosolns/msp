@extends('layouts.tenant')
@section('title','Accounts details')
@section('content')
@php
    $fmt = fn ($units) => \App\Services\Savings\SavingsMoney::format((int) $units);
    $m = fn ($v) => \App\Support\Ui\Money::html($v, $record->currency_code);
    $settlementTx = $transactions->first(fn ($t) => $t->status === 'approved' && in_array($t->transaction_type, ['deposit','withdrawal'], true));
@endphp
<div class="container-xl py-3">
    <x-ui.page-header title="Accounts details" :pretitle="'Savings account '.$record->account_number" :subtitle="'Record #'.$record->id.' · '.$record->currency_code">
    <x-slot:status><x-ui.status :status="$record->status" /></x-slot:status>
    <x-slot:actions>
        <a href="{{ route('savings.accounts.index') }}" class="btn btn-outline-secondary">Back to register</a>
        @if(in_array($record->status, ['active','approved'], true) && $can['deposit'])<a class="btn btn-primary" href="{{ route('savings.deposits.create', ['account_id' => $record->id]) }}">{{ $record->status === 'approved' ? 'Opening deposit' : 'Deposit' }}</a>@endif
        @if($record->status === 'active' && $can['withdraw'])<a class="btn btn-outline-primary" href="{{ route('savings.withdrawals.create', ['account_id' => $record->id]) }}">Withdraw</a>@endif
        @if($record->status === 'active' && $can['hold'])<a class="btn btn-outline-warning" href="{{ route('savings.holds.create', ['account_id' => $record->id]) }}">Place hold</a>@endif
    </x-slot:actions>
    </x-ui.page-header>
    @include('savings._alerts')
    @include('savings._details',['fields'=>[
            'Account number' => $record->account_number,
            'Client ID' => $record->client_id,
            'Product' => $record->savingsProduct?->name,
            'Branch' => $record->branch?->name,
            'Currency' => $record->currency_code,
            'Ledger balance' => $m($record->ledger_balance),
            'Available balance' => $m($balances ? $fmt($balances['available']) : $record->available_balance),
            'Withdrawable now' => $balances ? new \Illuminate\Support\HtmlString($m($fmt(max(0, $balances['withdrawable'] - $balances['fee']))) . ' <span class="text-secondary">(after minimum balance ' . e($record->savingsProduct?->min_balance) . ', pending withdrawals and fee ' . e($fmt($balances['fee'])) . ')</span>') : '—',
            'Accrued interest' => $m($record->accrued_interest),
            'Status' => $record->status,
            'Opened' => $record->opened_at?->format("Y-m-d H:i"),
            'Approved' => $record->approved_at?->format("Y-m-d H:i"),
            'Activated' => $record->activated_at?->format("Y-m-d H:i"),
            'Closed' => $record->closed_at?->format("Y-m-d H:i")
    ]])
    <div class="row row-cards mt-1">
        @if($record->status === 'pending_approval' && $can['decide'] && (int) $record->opened_by !== (int) auth()->id())
        <div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Approve opening</h3></div><div class="card-body">
            <form method="POST" action="{{ route('savings.accounts.decide', $record->id) }}">@csrf
                <div class="mb-2"><label class="form-label">Note</label><input placeholder="e.g. Client visited branch to request closure" name="note" class="form-control" maxlength="1000"></div>
                <button name="decision" value="approved" class="btn btn-success">Approve</button>
                <button name="decision" value="rejected" class="btn btn-outline-danger">Reject</button>
            </form>
            <p class="text-secondary small mt-2 mb-0">Minimum opening deposit: {{ $record->savingsProduct?->min_opening_balance }}. The account becomes active when it is posted.</p>
        </div></div></div>
        @endif
        @if($record->status === 'active' && $can['interest'])
        <div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Interest</h3></div><div class="card-body">
            <form method="POST" action="{{ route('savings.interest.accrue') }}" class="row g-2 mb-3">@csrf<input type="hidden" name="account_id" value="{{ $record->id }}">
                <div class="col-7"><input type="date" name="through_date" class="form-control" value="{{ now()->subDay()->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-5"><button class="btn btn-outline-primary w-100">Accrue daily interest</button></div></form>
            <form method="POST" action="{{ route('savings.interest.capitalise', $record->id) }}" class="row g-2">@csrf
                <div class="col-7"><input type="date" name="posting_date" class="form-control" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}">
                    <label class="form-check mt-1"><input type="checkbox" name="closing" value="1" class="form-check-input"><span class="form-check-label">Closing: include the current period</span></label></div>
                <div class="col-5"><button class="btn btn-primary w-100">Draft capitalisation journal</button></div></form>
        </div></div></div>
        @endif
        @if(in_array($record->status, ['active','approved'], true) && $can['close'])
        <div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Close account</h3></div><div class="card-body">
            <p class="text-secondary small">Capitalise interest, release holds and pay out the balance with a closing withdrawal first; a posted closing withdrawal closes the account by itself.</p>
            <form method="POST" action="{{ route('savings.accounts.close', $record->id) }}">@csrf<button class="btn btn-outline-danger" onclick="return confirm('Close this account?')">Close zero-balance account</button></form>
        </div></div></div>
        @endif
        <div class="col-lg-12"><div class="card"><div class="card-header"><h3 class="card-title">Reconciliation</h3></div><div class="table-responsive"><table class="table card-table table-vcenter"><thead><tr><th>Check</th><th>Result</th><th>Detail</th></tr></thead><tbody>
            @foreach($reconciliation as $c)<tr><td>{{ $c['check'] }}</td><td>@if($c['ok'])<span class="badge bg-success-lt">Agrees</span>@else<span class="badge bg-danger-lt">Differs</span>@endif</td><td class="text-secondary">{{ $c['detail'] }}</td></tr>@endforeach
        </tbody></table></div></div></div>
<div class="col-lg-12"><div class="card"><div class="card-header"><h3 class="card-title">Recent transactions</h3></div><div class="table-responsive"><table class="table card-table table-vcenter msp-stack"><thead><tr><th>Number</th><th>Type</th><th class="text-end">Amount</th><th class="text-end">Balance after</th><th>Status</th></tr></thead><tbody>@forelse($transactions as $t)<tr><td><a href="{{ route('savings.transactions.show',$t->id) }}">{{ $t->transaction_number }}</a></td><td>{{ $t->transaction_type }}{{ $t->purpose ? ' (' . $t->purpose . ')' : '' }}</td><td class="text-end"><x-ui.money :amount="$t->amount" :currency="$record->currency_code" /></td><td class="text-end">@if($t->status === 'posted' || $t->status === 'reversed')<x-ui.money :amount="$t->balance_after" />@else — @endif</td><td><x-ui.status :status="$t->status" /></td></tr>@empty<tr><td colspan="5">No transactions.</td></tr>@endforelse</tbody></table></div></div></div>
<div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Recent holds</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Reason</th><th class="text-end">Amount</th><th>Expires</th><th>Status</th></tr></thead><tbody>@forelse($holds as $h)<tr><td><a href="{{ route('savings.holds.show',$h->id) }}">{{ $h->reason }}</a></td><td class="text-end"><x-ui.money :amount="$h->amount" :currency="$record->currency_code" /></td><td>{{ $h->expires_at?->format('Y-m-d H:i') ?? '—' }}</td><td><x-ui.status :status="$h->status === 'active' && $h->expires_at && $h->expires_at->isPast() ? 'expired' : $h->status" /></td></tr>@empty<tr><td colspan="4">No holds.</td></tr>@endforelse</tbody></table></div></div></div>
<div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Recent interest accruals</h3></div><div class="table-responsive"><table class="table card-table"><thead><tr><th>Date</th><th class="text-end">Balance</th><th class="text-end">Amount</th><th>Posted</th></tr></thead><tbody>@forelse($interest as $i)<tr><td><a href="{{ route('savings.interest.show',$i->id) }}">{{ $i->accrual_date?->format('Y-m-d') }}</a></td><td class="text-end"><x-ui.money :amount="$i->opening_balance" /></td><td class="text-end"><x-ui.money :amount="$i->interest_amount" /></td><td>{{ $i->posted ? 'Yes' : 'No' }}</td></tr>@empty<tr><td colspan="4">No accruals.</td></tr>@endforelse</tbody></table></div></div></div>
</div>
</div>
@endsection
