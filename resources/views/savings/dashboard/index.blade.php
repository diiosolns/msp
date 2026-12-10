@extends('layouts.tenant')
@section('title','Savings dashboard')
@section('content')
<div class="container-xl py-3"><h2 class="page-title mb-3">Savings dashboard</h2>
<form method="GET" class="card card-body mb-3"><div class="row g-2 align-items-end"><div class="col-md-3"><label class="form-label">Transactions from</label><input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control"></div><div class="col-md-3"><label class="form-label">Transactions to</label><input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control"></div><div class="col-auto"><button class="btn btn-primary">Apply</button></div><div class="col-auto"><a href="{{ url()->current() }}" class="btn btn-outline-secondary">Reset</a></div></div></form>
<div class="row row-cards mb-3">@foreach(['Accounts'=>$accountCount,'Ledger balance'=>$ledgerTotal,'Available balance'=>$availableTotal,'Accrued interest'=>$interestTotal] as $label=>$value)<div class="col-sm-6 col-lg-3"><div class="card card-body"><div class="text-secondary">{{ $label }}</div><div class="h2 mb-0">{{ $label==='Accounts' ? number_format($value) : number_format((float)$value,4) }}</div></div></div>@endforeach</div>
<div class="card"><div class="card-header"><h3 class="card-title">Posted transactions in selected period</h3></div><div class="table-responsive"><table class="table card-table table-vcenter"><thead><tr><th>Transaction type</th><th>Count</th><th>Total amount</th></tr></thead><tbody>@forelse($flow as $row)<tr><td>{{ ucfirst(str_replace('_',' ',$row->transaction_type)) }}</td><td>{{ number_format($row->transaction_count) }}</td><td>{{ number_format((float)$row->total_amount,4) }}</td></tr>@empty<tr><td colspan="3" class="text-secondary">No posted transactions for this period.</td></tr>@endforelse</tbody></table></div></div>
<p class="text-secondary mt-3">Balance totals are current snapshots; the date range applies only to the transaction flow table.</p>
</div>
@endsection
