@extends('layouts.tenant')
@section('title','Cash Movements')
@section('content')
<div class="container-xl py-3">
    <div class="mb-3"><h2 class="page-title">Cash Movements</h2><div class="text-secondary">Track cash inflows, outflows, approvals and journal postings.</div></div>
    @include('accounting.partials.banking-alerts')
    <div class="card"><div class="card-header"><h3 class="card-title">Cash movement register</h3></div>
        @php($filterStatuses=['pending'=>'Pending','approved'=>'Approved','posted'=>'Posted','rejected'=>'Rejected','reversed'=>'Reversed','cancelled'=>'Cancelled'])
        @php($showMovementType=true)
        @include('accounting.partials.banking-filters')
        <div class="table-responsive"><table class="table table-vcenter table-hover card-table text-nowrap">
            <thead><tr><th>Recorded</th><th>Reference</th><th>Cashbox</th><th>Branch</th><th>Movement</th><th class="text-end">Amount</th><th>Posted</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody>@forelse($records as $record)<tr>
                <td>{{ $record->created_at?->format('d M Y H:i') ?? '—' }}</td><td class="fw-semibold">{{ $record->reference }}</td><td>{{ $record->cashbox?->name ?? '—' }}</td>
                <td>{{ $record->branch?->name ?? '—' }}</td><td>{{ ucfirst(str_replace('_',' ',$record->movement_type)) }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($record->amount, 4) }}</td>
                <td>{{ $record->posted_at?->format('d M Y H:i') ?? 'Not posted' }}</td><td><span class="badge bg-{{ $record->status==='posted'?'green':'secondary' }}-lt">{{ ucfirst($record->status) }}</span></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('accounting.cash-movements.show',$record->id) }}">View</a></td>
            </tr>@empty<tr><td colspan="9" class="text-center text-secondary py-4">No cash movements match your filters.</td></tr>@endforelse</tbody>
        </table></div>
        @include('accounting.partials.banking-pagination')
    </div>
</div>
@endsection
