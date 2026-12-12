@extends('layouts.tenant')
@section('title','Savings Interest')
@section('content')
<div class="container-xl py-3">
    <div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Savings Interest</h2><p class="text-secondary mb-0">Daily interest accrual and posting records</p></div><div class="col-auto d-flex gap-2">@if(app(\App\Services\Savings\SavingsAccess::class)->can('savings.interest.post'))<form method="POST" action="{{ route('savings.interest.accrue') }}" class="d-flex gap-2">@csrf<input type="date" name="through_date" class="form-control" value="{{ now()->subDay()->toDateString() }}" max="{{ now()->toDateString() }}"><button class="btn btn-primary text-nowrap">Accrue all accounts</button></form>@endif</div></div></div>
    @include('savings._alerts')
    <div class="card">
        @include('savings._filters',['withDates'=>true,'withStatus'=>false])
        <div class="table-responsive"><table class="table table-vcenter card-table table-selectable text-nowrap">
            <thead><tr><th>Account</th><th>Accrual date</th><th>Opening balance</th><th>Interest</th><th>Annual rate</th><th>Posted</th><th>Journal</th><th class="w-1"></th></tr></thead>
            <tbody>@forelse($records as $r)<tr><td><a href="{{ route('savings.interest.show',$r->id) }}">{{ $r->savingsAccount?->account_number ?? '—' }}</a></td><td>{{ $r->accrual_date?->format('Y-m-d') }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($r->opening_balance, 4) }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($r->interest_amount, 4) }}</td><td>{{ \App\Support\Ui\Money::text($r->annual_rate, 4) }}%</td><td><span class="badge bg-{{ $r->posted ? 'success' : 'warning' }}-lt">{{ $r->posted ? 'Posted' : 'Unposted' }}</span></td><td>{{ $r->journal_entry_id ?? '—' }}</td><td class="text-end"><a class="btn btn-sm" href="{{ route('savings.interest.show',$r->id) }}">View</a></td></tr>
            @empty<tr><td colspan="8" class="text-center text-secondary py-4">No records found for the selected filters.</td></tr>@endforelse</tbody>
        </table></div>
        @include('savings._pager')
    </div>
</div>
@endsection
