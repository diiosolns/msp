@extends('layouts.tenant')
@section('title','Cashboxes')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><div><h2 class="page-title">Cashboxes</h2><div class="text-secondary">Manage branch cashboxes and their custodians.</div></div>
        @if(app(\App\Support\TenantAccess::class)->canManage('accounting.cashboxes.create'))<a class="btn btn-primary" href="{{ route('accounting.cashboxes.create') }}"><i class="ti ti-plus me-1"></i> New cashbox</a>@endif
    </div>
    @include('accounting.partials.banking-alerts')
    <div class="card"><div class="card-header"><h3 class="card-title">Cashbox register</h3></div>
        @php($filterStatuses=['active'=>'Active','inactive'=>'Inactive'])
        @include('accounting.partials.banking-filters')
        <div class="table-responsive"><table class="table table-vcenter table-hover card-table text-nowrap">
            <thead><tr><th>Code</th><th>Cashbox</th><th>Branch</th><th>GL account</th><th>Custodian</th><th class="text-end">Opening balance</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody>@forelse($records as $record)<tr>
                <td class="fw-semibold">{{ $record->code }}</td><td>{{ $record->name }}</td><td>{{ $record->branch?->name ?? '—' }}</td>
                <td>{{ $record->glAccount?->account_code ?? '—' }}</td><td>{{ $record->custodianUser?->name ?? 'Not assigned' }}</td>
                <td class="text-end">{{ \App\Support\Ui\Money::text($record->opening_balance, 4) }}</td>
                <td><span class="badge bg-{{ $record->status==='active'?'green':'secondary' }}-lt">{{ ucfirst($record->status) }}</span></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('accounting.cashboxes.show',$record->id) }}">View</a></td>
            </tr>@empty<tr><td colspan="8" class="text-center text-secondary py-4">No cashboxes found.</td></tr>@endforelse</tbody>
        </table></div>
        @include('accounting.partials.banking-pagination')
    </div>
</div>
@endsection
