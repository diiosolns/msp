@extends('layouts.tenant')
@section('title','Savings Holds')
@section('content')
<div class="container-xl py-3">
    <div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Savings Holds</h2><p class="text-secondary mb-0">Held funds and release history</p></div><div class="col-auto d-flex gap-2">@if(($canCreate ?? $canManage ?? false) && Route::has('savings.holds.create'))<a class="btn btn-primary" href="{{ route('savings.holds.create') }}">New Hold</a>@endif</div></div></div>
    @include('savings._alerts')
    <div class="card">
        @include('savings._filters',['withDates'=>true,'withStatus'=>true,'statusOptions'=>['active'=>'Active','released'=>'Released','expired'=>'Expired']])
        <div class="table-responsive"><table class="table table-vcenter card-table table-selectable text-nowrap">
            <thead><tr><th>Account</th><th>Reason</th><th>Amount</th><th>Placed at</th><th>Released at</th><th>Status</th><th class="w-1"></th></tr></thead>
            <tbody>@forelse($records as $r)<tr><td><a href="{{ route('savings.holds.show',$r->id) }}">{{ $r->savingsAccount?->account_number ?? '—' }}</a></td><td>{{ \Illuminate\Support\Str::limit($r->reason,65) }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($r->amount, 4) }}</td><td>{{ $r->placed_at?->format('Y-m-d H:i') }}</td><td>{{ $r->released_at?->format('Y-m-d H:i') ?? '—' }}</td><td><span class="badge bg-{{ $r->status==='active' ? 'warning' : 'success' }}-lt">{{ ucfirst($r->status) }}</span></td><td class="text-end"><a class="btn btn-sm" href="{{ route('savings.holds.show',$r->id) }}">View</a></td></tr>
            @empty<tr><td colspan="7" class="text-center text-secondary py-4">No records found for the selected filters.</td></tr>@endforelse</tbody>
        </table></div>
        @include('savings._pager')
    </div>
</div>
@endsection
