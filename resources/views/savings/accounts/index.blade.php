@extends('layouts.tenant')
@section('title','Savings Accounts')
@section('content')
<div class="container-xl py-3">
    <div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Savings Accounts</h2><p class="text-secondary mb-0">Account balances and account opening history</p></div><div class="col-auto d-flex gap-2">@if(($canCreate ?? $canManage ?? false) && Route::has('savings.accounts.create'))<a class="btn btn-primary" href="{{ route('savings.accounts.create') }}">New Account</a>@endif</div></div></div>
    @include('savings._alerts')
    <div class="card">
        @include('savings._filters',['withDates'=>true,'withStatus'=>true,'statusOptions'=>['pending_approval'=>'Pending approval','approved'=>'Approved (awaiting opening deposit)','active'=>'Active','rejected'=>'Rejected','closed'=>'Closed']])
        <div class="table-responsive"><table class="table table-vcenter card-table table-selectable text-nowrap">
            <thead><tr><th>Account</th><th>Client</th><th>Product</th><th>Currency</th><th>Ledger balance</th><th>Available</th><th>Status</th><th>Opened</th><th class="w-1"></th></tr></thead>
            <tbody>@forelse($records as $r)<tr><td><a href="{{ route('savings.accounts.show',$r->id) }}">{{ $r->account_number }}</a></td><td>#{{ $r->client_id }}</td><td>{{ $r->savingsProduct?->name ?? '—' }}</td><td>{{ $r->currency_code }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($r->ledger_balance, 4) }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($r->available_balance, 4) }}</td><td><span class="badge bg-{{ $r->status==='active' ? 'success' : 'secondary' }}-lt">{{ ucfirst($r->status) }}</span></td><td>{{ $r->opened_at?->format('Y-m-d') }}</td><td class="text-end"><a class="btn btn-sm" href="{{ route('savings.accounts.show',$r->id) }}">View</a></td></tr>
            @empty<tr><td colspan="9" class="text-center text-secondary py-4">No records found for the selected filters.</td></tr>@endforelse</tbody>
        </table></div>
        @include('savings._pager')
    </div>
</div>
@endsection
