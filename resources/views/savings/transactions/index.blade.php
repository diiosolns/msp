@extends('layouts.tenant')
@section('title','Savings Transactions')
@section('content')
<div class="container-xl py-3">
    <div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Savings Transactions</h2><p class="text-secondary mb-0">Deposits, withdrawals and accounting posting history</p></div><div class="col-auto d-flex gap-2">@if(Route::has('savings.deposits.create'))<a class="btn btn-outline-primary" href="{{ route('savings.deposits.create') }}">New deposit</a>@endif
@if(Route::has('savings.withdrawals.create'))<a class="btn btn-outline-primary" href="{{ route('savings.withdrawals.create') }}">New withdrawal</a>@endif</div></div></div>
    @include('savings._alerts')
    <div class="card">
        @include('savings._filters',['withDates'=>true,'withStatus'=>true,'statusOptions'=>['pending'=>'Pending','approved'=>'Approved','posted'=>'Posted','reversed'=>'Reversed','cancelled'=>'Cancelled']])
        <div class="table-responsive"><table class="table table-vcenter card-table table-selectable text-nowrap">
            <thead><tr><th>Transaction</th><th>Account</th><th>Type</th><th>Amount</th><th>Value date</th><th>Posted at</th><th>Status</th><th class="w-1"></th></tr></thead>
            <tbody>@forelse($records as $r)<tr><td><a href="{{ route('savings.transactions.show',$r->id) }}">{{ $r->transaction_number }}</a></td><td>{{ $r->savingsAccount?->account_number ?? '—' }}</td><td>{{ ucfirst(str_replace('_',' ',$r->transaction_type)) }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($r->amount, 4) }}</td><td>{{ $r->value_date?->format('Y-m-d') }}</td><td>{{ $r->posted_at?->format('Y-m-d H:i') ?? '—' }}</td><td><span class="badge bg-{{ $r->status==='posted' ? 'success' : ($r->status==='pending' ? 'warning' : 'secondary') }}-lt">{{ ucfirst($r->status) }}</span></td><td class="text-end"><a class="btn btn-sm" href="{{ route('savings.transactions.show',$r->id) }}">View</a></td></tr>
            @empty<tr><td colspan="8" class="text-center text-secondary py-4">No records found for the selected filters.</td></tr>@endforelse</tbody>
        </table></div>
        @include('savings._pager')
    </div>
</div>
@endsection
