@extends('layouts.tenant')
@section('title','Savings Products')
@section('content')
<div class="container-xl py-3">
    <div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Savings Products</h2><p class="text-secondary mb-0">Product catalog and interest configuration</p></div><div class="col-auto d-flex gap-2">@if(($canCreate ?? $canManage ?? false) && Route::has('savings.products.create'))<a class="btn btn-primary" href="{{ route('savings.products.create') }}">New Product</a>@endif</div></div></div>
    @include('savings._alerts')
    <div class="card">
        @include('savings._filters',['withDates'=>false,'withStatus'=>true,'statusOptions'=>['active'=>'Active','inactive'=>'Inactive']])
        <div class="table-responsive"><table class="table table-vcenter card-table table-selectable text-nowrap">
            <thead><tr><th>Code</th><th>Product</th><th>Type</th><th>Currency</th><th>Interest rate</th><th>Status</th><th>Accounts</th><th class="w-1"></th></tr></thead>
            <tbody>@forelse($records as $r)<tr><td><a href="{{ route('savings.products.show',$r->id) }}">{{ $r->code }}</a></td><td>{{ $r->name }}</td><td>{{ \App\Support\FormOptions::savingsProductTypes()[$r->product_type] ?? $r->product_type }}</td><td>{{ $r->currency_code }}</td><td>{{ \App\Support\Ui\Money::text($r->annual_interest_rate, 4) }}%</td><td><span class="badge bg-{{ $r->status==='active' ? 'success' : 'secondary' }}-lt">{{ ucfirst($r->status) }}</span></td><td>{{ $r->savings_accounts_count }}</td><td class="text-end"><a class="btn btn-sm" href="{{ route('savings.products.show',$r->id) }}">View</a></td></tr>
            @empty<tr><td colspan="8" class="text-center text-secondary py-4">No records found for the selected filters.</td></tr>@endforelse</tbody>
        </table></div>
        @include('savings._pager')
    </div>
</div>
@endsection
