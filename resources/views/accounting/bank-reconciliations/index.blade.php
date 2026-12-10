@extends('layouts.tenant')
@section('title','Bank Reconciliations')
@section('content')
<div class="container-xl py-3">
    <div class="mb-3"><h2 class="page-title">Bank Reconciliations</h2><div class="text-secondary">Review bank statement periods, ledger balances and unmatched differences.</div></div>
    @include('accounting.partials.banking-alerts')
    <div class="card"><div class="card-header"><h3 class="card-title">Reconciliation register</h3></div>
        @php($filterStatuses=['draft'=>'Draft','pending'=>'Pending','in_review'=>'In review','approved'=>'Approved','completed'=>'Completed','rejected'=>'Rejected'])
        @include('accounting.partials.banking-filters')
        <div class="table-responsive"><table class="table table-vcenter table-hover card-table text-nowrap">
            <thead><tr><th>Bank account</th><th>Period start</th><th>Period end</th><th class="text-end">Statement closing</th><th class="text-end">Ledger closing</th><th class="text-end">Difference</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody>@forelse($records as $record)<tr>
                <td class="fw-semibold">{{ $record->bankAccount?->bank_name ?? '—' }} — {{ $record->bankAccount?->account_name ?? '—' }}</td>
                <td>{{ $record->period_start?->format('d M Y') }}</td><td>{{ $record->period_end?->format('d M Y') }}</td>
                <td class="text-end">{{ number_format((float)$record->statement_closing,4) }}</td><td class="text-end">{{ number_format((float)$record->ledger_closing,4) }}</td>
                <td class="text-end {{ abs((float)$record->difference)>0.00005?'text-danger fw-semibold':'' }}">{{ number_format((float)$record->difference,4) }}</td>
                <td><span class="badge bg-{{ in_array($record->status,['approved','completed'],true)?'green':'secondary' }}-lt">{{ ucfirst(str_replace('_',' ',$record->status)) }}</span></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('accounting.bank-reconciliations.show',$record->id) }}">View</a></td>
            </tr>@empty<tr><td colspan="8" class="text-center text-secondary py-4">No reconciliations found.</td></tr>@endforelse</tbody>
        </table></div>
        @include('accounting.partials.banking-pagination')
    </div>
</div>
@endsection
