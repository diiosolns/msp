@extends('layouts.tenant')
@section('title','Cashbox Details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><div><h2 class="page-title">{{ $record->name }}</h2><div class="text-secondary">{{ $record->code }} · {{ $record->branch?->name ?? 'Branch unavailable' }}</div></div>
        <div class="btn-list"><a class="btn btn-outline-secondary" href="{{ route('accounting.cashboxes.index') }}">Back</a>
            @if(app(\App\Support\TenantAccess::class)->canManage('accounting.cashboxes.update'))<a class="btn btn-primary" href="{{ route('accounting.cashboxes.edit',$record->id) }}">Edit cashbox</a>@endif
        </div>
    </div>
    @include('accounting.partials.banking-alerts')
    <div class="row row-cards">
        <div class="col-lg-7"><div class="card"><div class="card-header"><h3 class="card-title">Cashbox details</h3></div><div class="card-body">
            <dl class="row mb-0"><dt class="col-sm-4">Code</dt><dd class="col-sm-8">{{ $record->code }}</dd>
                <dt class="col-sm-4">Branch</dt><dd class="col-sm-8">{{ $record->branch?->name ?? '—' }}</dd>
                <dt class="col-sm-4">GL account</dt><dd class="col-sm-8">{{ $record->glAccount?->account_code }} — {{ $record->glAccount?->account_name }}</dd>
                <dt class="col-sm-4">Custodian</dt><dd class="col-sm-8">{{ $record->custodianUser?->name ?? 'Not assigned' }}</dd>
                <dt class="col-sm-4">Opening balance</dt><dd class="col-sm-8">{{ \App\Support\Ui\Money::text($record->opening_balance, 4) }}</dd>
                <dt class="col-sm-4">Status</dt><dd class="col-sm-8">{{ ucfirst($record->status) }}</dd></dl>
        </div></div></div>
        <div class="col-lg-5"><div class="alert alert-info"><strong>Balance clarification:</strong> Opening balance is a starting reference, not a live cash balance. Actual cash balances must be calculated from posted, approved journal entries and verified movements.</div></div>
        <div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Recent cash movements</h3><div class="card-actions"><a href="{{ route('accounting.cash-movements.index',['cashbox_id'=>$record->id]) }}" class="btn btn-outline-primary btn-sm">All movements</a></div></div>
            <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Date</th><th>Reference</th><th>Type</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead><tbody>
                @forelse($movements as $movement)<tr><td>{{ $movement->created_at?->format('d M Y') }}</td><td>{{ $movement->reference }}</td><td>{{ str_replace('_',' ',ucfirst($movement->movement_type)) }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($movement->amount, 4) }}</td><td>{{ ucfirst($movement->status) }}</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('accounting.cash-movements.show',$movement->id) }}">View</a></td></tr>
                @empty<tr><td colspan="6" class="text-center text-secondary py-4">No movements recorded.</td></tr>@endforelse
            </tbody></table></div><div class="card-footer">{{ $movements->links() }}</div></div></div>
    </div>
</div>
@endsection
