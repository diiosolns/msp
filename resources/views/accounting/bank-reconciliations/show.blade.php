@extends('layouts.tenant')
@section('title','Bank Reconciliation Details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2"><div><h2 class="page-title">Bank reconciliation #{{ $record->id }}</h2>
        <div class="text-secondary">{{ $record->bankAccount?->bank_name ?? '—' }} · {{ $record->period_start?->format('d M Y') }} to {{ $record->period_end?->format('d M Y') }}</div></div>
        <a class="btn btn-outline-secondary" href="{{ route('accounting.bank-reconciliations.index') }}">Back</a>
    </div>
    @include('accounting.partials.banking-alerts')
    <div class="row row-cards mb-3">
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Statement closing</div><div class="h2 mb-0">{{ number_format((float)$record->statement_closing,4) }}</div></div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Ledger closing</div><div class="h2 mb-0">{{ number_format((float)$record->ledger_closing,4) }}</div></div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-secondary">Difference</div><div class="h2 mb-0 {{ abs((float)$record->difference)>0.00005?'text-danger':'' }}">{{ number_format((float)$record->difference,4) }}</div></div></div></div>
    </div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Reconciliation information</h3></div><div class="card-body"><dl class="row mb-0">
        <dt class="col-md-3">Bank account</dt><dd class="col-md-9"><a href="{{ route('accounting.bank-accounts.show',$record->bank_account_id) }}">{{ $record->bankAccount?->account_name ?? '—' }}</a></dd>
        <dt class="col-md-3">Branch</dt><dd class="col-md-9">{{ $record->bankAccount?->branch?->name ?? '—' }}</dd>
        <dt class="col-md-3">Statement opening</dt><dd class="col-md-9">{{ number_format((float)$record->statement_opening,4) }}</dd>
        <dt class="col-md-3">Status</dt><dd class="col-md-9">{{ ucfirst(str_replace('_',' ',$record->status)) }}</dd>
        <dt class="col-md-3">Prepared by</dt><dd class="col-md-9">{{ $record->preparedBy?->name ?? '—' }}</dd>
        <dt class="col-md-3">Approved by</dt><dd class="col-md-9">{{ $record->approvedBy?->name ?? 'Not approved' }}</dd>
        <dt class="col-md-3">Approved at</dt><dd class="col-md-9">{{ $record->approved_at?->format('d M Y H:i') ?? '—' }}</dd>
    </dl></div></div>
    <div class="card"><div class="card-header"><h3 class="card-title">Bank statement lines</h3></div>
        <div class="card-body border-bottom py-3"><form method="GET" action="{{ url()->current() }}" class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label">Reference or description</label><input name="line_q" class="form-control" value="{{ request('line_q') }}" placeholder="e.g. BANK-REF-2026"></div>
            <div class="col-md-2"><label class="form-label">Match status</label><select class="form-select" name="line_status"><option value="">All statuses</option>
                @foreach(['matched'=>'Matched','unmatched'=>'Unmatched','partial'=>'Partial','exception'=>'Exception'] as $value=>$label)<option value="{{ $value }}" @selected(request('line_status')===$value)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">From</label><input type="date" class="form-control" name="from" value="{{ request('from') }}"></div>
            <div class="col-md-2"><label class="form-label">To</label><input type="date" class="form-control" name="to" value="{{ request('to') }}"></div>
            <input type="hidden" name="period" value="custom">
            <div class="col-auto"><button class="btn btn-primary">Filter lines</button></div><div class="col-auto"><a class="btn btn-outline-secondary" href="{{ url()->current() }}">Clear</a></div>
        </form></div>
        <div class="table-responsive"><table class="table table-vcenter card-table table-hover text-nowrap"><thead><tr><th>Transaction date</th><th>Reference</th><th>Description</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th>Match status</th><th>Journal line</th></tr></thead>
            <tbody>@forelse($lines as $line)<tr><td>{{ $line->transaction_date?->format('d M Y') }}</td><td>{{ $line->reference ?? '—' }}</td><td class="text-wrap">{{ $line->description ?? '—' }}</td>
                <td class="text-end">{{ number_format((float)$line->debit,4) }}</td><td class="text-end">{{ number_format((float)$line->credit,4) }}</td>
                <td><span class="badge bg-{{ $line->match_status==='matched'?'green':'secondary' }}-lt">{{ ucfirst($line->match_status) }}</span></td><td>{{ $line->matched_journal_line_id ?? '—' }}</td>
            </tr>@empty<tr><td colspan="7" class="text-center text-secondary py-4">No statement lines match your filters.</td></tr>@endforelse</tbody></table></div>
        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center"><span class="text-secondary small">{{ $lines->total() }} statement lines</span>{{ $lines->links() }}</div>
    </div>
</div>
@endsection
