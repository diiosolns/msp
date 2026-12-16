@extends('layouts.tenant')
@section('title','Bank Accounts')
@section('content')
<div class="container-xl py-3">
    <div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Bank Accounts</h2><div class="text-secondary mt-1">Authorized bank accounts and linked general-ledger accounts.</div></div>
        @if(app(\App\Support\TenantAccess::class)->canManage('accounting.bank_accounts.create'))<div class="col-auto"><a class="btn btn-primary" href="{{ route('accounting.bank-accounts.create') }}"><i class="ti ti-plus me-1"></i> Register bank account</a></div>@endif
    </div></div>
    @include('accounting.partials.banking-alerts')
    <div class="card">
        <div class="card-header"><h3 class="card-title">Bank account register</h3></div>
        @php($filterStatuses=['active'=>'Active','inactive'=>'Inactive','closed'=>'Closed','suspended'=>'Suspended'])
        @include('accounting.partials.banking-filters')
        <div class="table-responsive"><table class="table table-vcenter table-hover card-table text-nowrap">
            <thead><tr><th>Account name</th><th>Bank</th><th>Account number</th><th>Branch</th><th>Currency</th><th>GL account</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody>@forelse($records as $record)<tr>
                <td class="fw-semibold">{{ $record->account_name }}</td><td>{{ $record->bank_name }}</td><td>{{ $record->masked_account_number }}</td>
                <td>{{ $record->branch?->name ?? '—' }}</td><td>{{ $record->currency_code }}</td>
                <td>{{ $record->glAccount?->account_code ?? '—' }}</td><td><span class="badge bg-{{ $record->status==='active'?'green':'secondary' }}-lt">{{ ucfirst($record->status) }}</span></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('accounting.bank-accounts.show',$record->id) }}">View</a></td>
            </tr>@empty<tr><td colspan="8" class="text-center text-secondary py-4">No bank accounts match your filters.</td></tr>@endforelse</tbody>
        </table></div>
        @include('accounting.partials.banking-pagination')
    </div>
</div>
@endsection
