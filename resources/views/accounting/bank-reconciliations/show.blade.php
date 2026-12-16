@extends('layouts.tenant')
@section('title','Bank Reconciliation Details')
@section('content')
@php($h = $header)
@php($ccy = $h->currency_code ?? $h->account_currency)
@php($v1 = $h->workflow === 'v1')
@php($open = $v1 && in_array($h->status, ['draft','returned'], true))
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2"><div><h2 class="page-title">Bank reconciliation #{{ $h->id }} @if($v1)<span class="text-secondary fs-4">v{{ $h->version }}</span>@endif <x-ui.status :status="$h->status" /></h2>
        <div class="text-secondary">{{ $h->bank_name }} — {{ $h->account_name }} · {{ $h->period_start }} to {{ $h->period_end }} · {{ $h->currency_code ?? $h->account_currency }}</div>
        @if(!$v1)<div class="text-secondary">Historical reconciliation recorded before the Phase 5 workflow; shown as stored and read-only.</div>@endif</div>
        <div class="msp-actions d-print-none">
            <a class="btn btn-outline-secondary" href="{{ route('accounting.bank-reconciliations.index') }}">Back</a>
            @if($v1 && $can['export'] && in_array($h->status,['approved','superseded'],true))<a class="btn btn-outline-primary" href="{{ route('accounting.bank-reconciliations.export',$h->id) }}">Download signed-off detail</a>@endif
            @if($open && $can['create'])
                <form method="POST" action="{{ route('accounting.bank-reconciliations.recompute',$h->id) }}">@csrf<button class="btn btn-outline-secondary">Recompute</button></form>
                <form method="POST" action="{{ route('accounting.bank-reconciliations.submit',$h->id) }}">@csrf<input type="hidden" name="lock_version" value="{{ $h->lock_version }}"><button class="btn btn-primary" @disabled($h->exception_count > 0)>Submit for approval</button></form>
            @endif
            @if($v1 && $h->status==='submitted' && $can['approve'] && $independent)
                <form method="POST" action="{{ route('accounting.bank-reconciliations.approve',$h->id) }}">@csrf<input type="hidden" name="lock_version" value="{{ $h->lock_version }}"><button class="btn btn-success" onclick="return confirm('Approve? It is recomputed and locked, and refused if anything changed since submission.')">Approve</button></form>
            @endif
        </div>
    </div>
    @include('accounting.partials.banking-alerts')
    <div class="row row-cards mb-3">
        <div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Bank side</h3></div><div class="card-body"><dl class="row mb-0">
            <dt class="col-8">Statement opening</dt><dd class="col-4 text-end"><x-ui.money :amount="$h->statement_opening" :currency="$ccy" /></dd>
            <dt class="col-8">Statement closing</dt><dd class="col-4 text-end"><x-ui.money :amount="$h->statement_closing" :currency="$ccy" /></dd>
            <dt class="col-8">+ Deposits in transit</dt><dd class="col-4 text-end"><x-ui.money :amount="$h->deposits_in_transit" :currency="$ccy" /></dd>
            <dt class="col-8">− Outstanding payments</dt><dd class="col-4 text-end"><x-ui.money :amount="$h->outstanding_payments" :currency="$ccy" /></dd>
            <dt class="col-8 fw-bold">Adjusted bank closing</dt><dd class="col-4 text-end fw-bold"><x-ui.money :amount="$h->adjusted_bank_closing" :currency="$ccy" /></dd>
        </dl></div></div></div>
        <div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Book side (GL account #{{ $h->gl_account_id }})</h3></div><div class="card-body"><dl class="row mb-0">
            <dt class="col-8">Book opening</dt><dd class="col-4 text-end"><x-ui.money :amount="$h->book_opening" :currency="$ccy" /></dd>
            <dt class="col-8">Book closing</dt><dd class="col-4 text-end"><x-ui.money :amount="$h->book_closing ?? $h->ledger_closing" :currency="$ccy" /></dd>
            <dt class="col-8">− Unrecorded bank debits (fees, other)</dt><dd class="col-4 text-end"><x-ui.money :amount="$h->unrecorded_bank_debits" :currency="$ccy" /></dd>
            <dt class="col-8">+ Unrecorded bank credits (interest, other)</dt><dd class="col-4 text-end"><x-ui.money :amount="$h->unrecorded_bank_credits" :currency="$ccy" /></dd>
            <dt class="col-8 fw-bold">Adjusted book closing</dt><dd class="col-4 text-end fw-bold"><x-ui.money :amount="$h->adjusted_book_closing" :currency="$ccy" /></dd>
        </dl></div></div></div>
    </div>
    <div class="card mb-3"><div class="card-body"><dl class="row mb-0">
        <dt class="col-md-3">Difference (adjusted bank − adjusted book)</dt><dd class="col-md-3 {{ $h->difference != 0 ? 'text-danger fw-bold' : '' }}"><x-ui.money :amount="$h->difference" :currency="$ccy" /></dd>
        <dt class="col-md-3">Open exceptions</dt><dd class="col-md-3 {{ ($h->exception_count ?? 0) > 0 ? 'text-danger fw-bold' : '' }}">{{ $h->exception_count ?? '—' }}</dd>
        <dt class="col-md-3">Prepared / submitted / approved</dt><dd class="col-md-9">{{ $h->prepared_by ?? '—' }} / {{ $h->submitted_by ?? '—' }} / {{ $h->approved_by ?? '—' }} {{ $h->approved_at }}</dd>
        @if($h->previous_reconciliation_id)<dt class="col-md-3">Continues from</dt><dd class="col-md-9"><a href="{{ route('accounting.bank-reconciliations.show',$h->previous_reconciliation_id) }}">#{{ $h->previous_reconciliation_id }}</a></dd>@endif
        @if($h->supersedes_id)<dt class="col-md-3">Supersedes</dt><dd class="col-md-9"><a href="{{ route('accounting.bank-reconciliations.show',$h->supersedes_id) }}">#{{ $h->supersedes_id }}</a></dd>@endif
        @if($h->superseded_by_id)<dt class="col-md-3">Superseded by</dt><dd class="col-md-9"><a href="{{ route('accounting.bank-reconciliations.show',$h->superseded_by_id) }}">#{{ $h->superseded_by_id }}</a></dd>@endif
        @if($h->import_sha256)<dt class="col-md-3">Import</dt><dd class="col-md-9 small">{{ $h->statement_file_name }} · {{ $h->source_evidence }}<br><span class="font-monospace">sha256 {{ $h->import_sha256 }}</span></dd>@endif
        @if($h->return_reason)<dt class="col-md-3">Returned</dt><dd class="col-md-9">{{ $h->return_reason }}</dd>@endif
        @if($h->evidence_sha256)<dt class="col-md-3">Evidence hash</dt><dd class="col-md-9 font-monospace small text-break">{{ $h->evidence_sha256 }}</dd>@endif
    </dl>
    @if($v1 && ($h->exception_count ?? 0) > 0)<div class="alert alert-warning mt-3 mb-0">Approval is blocked while any statement line is unmatched, even if the difference nets to zero. Book fees and interest with an adjustment journal; it must be approved and posted before it matches.</div>@endif
    </div></div>

    @if($v1 && $h->status==='submitted' && $can['approve'] && $independent)
    <div class="card mb-3"><div class="card-body"><form method="POST" action="{{ route('accounting.bank-reconciliations.return',$h->id) }}" class="row g-2 align-items-end">@csrf<input type="hidden" name="lock_version" value="{{ $h->lock_version }}">
        <div class="col"><label class="form-label" for="return_reason">Return for correction</label><input placeholder="e.g. Statement closing balance does not match the PDF" class="form-control" id="return_reason" name="reason" minlength="10" required></div><div class="col-auto"><button class="btn btn-outline-warning">Return</button></div></form></div></div>
    @endif
    @if($open && $can['create'])
    <div class="card mb-3"><div class="card-body"><form method="POST" action="{{ route('accounting.bank-reconciliations.assign',$h->id) }}" class="row g-2 align-items-end">@csrf
        <div class="col"><label class="form-label" for="assigned_to">Assign investigation to</label><x-ui.select name="assigned_to" :options="\App\Support\FormOptions::usersWithPermission((int) $h->tenant_id, 'accounting.bank_reconciliations.investigate', (int) $h->account_branch_id, false, $h->assigned_to)" :value="$h->assigned_to" placeholder="Choose a user who may investigate" required searchable /></div><div class="col-auto"><button class="btn btn-outline-primary">Assign</button></div></form></div></div>
    @endif

    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Bank statement lines</h3></div>
        <div class="table-responsive"><table class="table table-vcenter card-table table-sm msp-stack"><thead><tr><th>#</th><th>Date</th><th>Reference</th><th>Description</th><th>Type</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th>Status</th><th>Book line</th><th>Actions</th></tr></thead>
            <tbody>@forelse($lines as $line)<tr class="{{ $line->exception ? 'table-danger' : '' }}"><td>{{ $line->line_no }}</td><td>{{ $line->transaction_date?->format('Y-m-d') }}</td><td>{{ $line->reference ?? '—' }}</td><td class="text-wrap">{{ $line->description ?? '—' }}</td><td>{{ $line->line_type }}</td>
                <td class="text-end"><x-ui.money :amount="$line->getRawOriginal('debit')" /></td><td class="text-end"><x-ui.money :amount="$line->getRawOriginal('credit')" /></td>
                <td><x-ui.status :status="$line->match_status==='matched' ? 'matched' : 'unmatched'" :label="str_replace('_',' ',(string)$line->match_status)" />@if($line->match_method)<div class="small text-secondary">{{ $line->match_method }}</div>@endif</td><td>{{ $line->matched_journal_line_id ?? '—' }}</td>
                <td class="msp-line-actions">
                    @if($line->investigation_note)<div class="small text-secondary" style="white-space:pre-line">{{ $line->investigation_note }}</div>@endif
                    @if($v1 && in_array($h->status,['draft','returned','submitted'],true) && $can['investigate'])
                        <form method="POST" action="{{ route('accounting.bank-reconciliations.investigate',$h->id) }}" class="d-flex gap-1">@csrf<input type="hidden" name="kind" value="statement"><input type="hidden" name="item_id" value="{{ $line->id }}"><input class="form-control form-control-sm" name="note" placeholder="Note" required><button class="btn btn-sm btn-outline-secondary">Add</button></form>
                    @endif
                    @if($open && $can['create'])
                        <form method="POST" action="{{ route('accounting.bank-reconciliations.lines.match',[$h->id,$line->id]) }}" class="d-flex gap-1 mt-1">@csrf<input type="hidden" name="lock_version" value="{{ $h->lock_version }}"><input type="number" min="1" class="form-control form-control-sm" name="book_item_id" placeholder="Book item (blank = unmatch)"><input class="form-control form-control-sm" name="note" placeholder="Why" required minlength="5"><button class="btn btn-sm btn-outline-primary">Match</button></form>
                        @if($line->exception && in_array($line->line_type,['fee','interest'],true))
                        <form method="POST" action="{{ route('accounting.bank-reconciliations.lines.adjustment',[$h->id,$line->id]) }}" class="d-flex gap-1 mt-1">@csrf<input type="date" class="form-control form-control-sm" name="posting_date" value="{{ $line->transaction_date?->format('Y-m-d') }}" required><button class="btn btn-sm btn-outline-warning">Draft {{ $line->line_type }} journal</button></form>
                        @endif
                    @endif
                </td>
            </tr>@empty<tr><td colspan="10" class="text-center text-secondary py-4">No statement lines.</td></tr>@endforelse</tbody></table></div>
        <div class="card-footer">{{ $lines->links() }}</div>
    </div>
    @if($v1)
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Book items (posted GL lines and carried timing items)</h3></div>
        <div class="table-responsive"><table class="table card-table table-sm msp-stack"><thead><tr><th>Item</th><th>Journal</th><th>Posting date</th><th>Side</th><th class="text-end">Amount</th><th>Status</th><th>Carried</th><th>Statement line</th><th>Investigation</th></tr></thead><tbody>
        @foreach($items as $i)<tr class="{{ $i->status==='outstanding' ? 'table-warning' : '' }}"><td>{{ $i->id }}</td><td>{{ $i->journal_number }}</td><td>{{ $i->posting_date }}</td><td>{{ $i->side==='debit' ? 'debit (deposit)' : 'credit (payment)' }}</td><td class="text-end"><x-ui.money :amount="$i->amount" /></td>
            <td>{{ $i->status==='outstanding' ? ($i->side==='debit' ? 'deposit in transit' : 'outstanding payment') : 'matched' }}</td><td>{{ $i->carried_from_item_id ? 'from #'.$i->carried_from_item_id : '' }}</td><td>{{ $i->matched_statement_line_id }}</td>
            <td>@if($i->investigation_note)<div class="small text-secondary" style="white-space:pre-line">{{ $i->investigation_note }}</div>@endif
            @if(in_array($h->status,['draft','returned','submitted'],true) && $can['investigate'])<form method="POST" action="{{ route('accounting.bank-reconciliations.investigate',$h->id) }}" class="d-flex gap-1">@csrf<input type="hidden" name="kind" value="book"><input type="hidden" name="item_id" value="{{ $i->id }}"><input class="form-control form-control-sm" name="note" required><button class="btn btn-sm btn-outline-secondary">Add</button></form>@endif</td></tr>@endforeach
        </tbody></table></div></div>
    @if($can['create'] && in_array($h->status,['approved','draft','returned'],true) && !$h->superseded_by_id)
    <details class="card mb-3"><summary class="card-header"><h3 class="card-title">Supersede with a corrected statement</h3></summary><div class="card-body">
        <form method="POST" action="{{ route('accounting.bank-reconciliations.supersede',$h->id) }}" enctype="multipart/form-data" class="row g-2">@csrf
            <div class="col-12"><input class="form-control" name="reason" minlength="10" required placeholder="Reason"></div>
            <div class="col-md-3"><input type="number" step="0.0001" class="form-control" name="statement_opening" placeholder="Opening (default {{ $h->statement_opening }})"></div>
            <div class="col-md-3"><input type="number" step="0.0001" class="form-control" name="statement_closing" placeholder="Closing (default {{ $h->statement_closing }})"></div>
            <div class="col-md-6"><input type="file" class="form-control" name="statement_file"></div>
            <div class="col-12"><textarea class="form-control font-monospace" name="statement_lines" rows="3" placeholder="date,description,reference,debit,credit,type"></textarea></div>
            <div class="col-12 text-end"><button class="btn btn-outline-danger">Prepare superseding version</button></div></form></div></details>
    @endif
    <div class="card"><div class="card-header"><h3 class="card-title">Audit history</h3></div><div class="table-responsive"><table class="table card-table table-sm"><thead><tr><th>When</th><th>Event</th><th>Actor</th><th>Line</th><th>Note</th></tr></thead><tbody>
        @foreach($events as $e)<tr><td class="small">{{ $e->created_at }}</td><td>{{ str_replace('_',' ',$e->event) }}</td><td>{{ $e->actor_id }}</td><td>{{ $e->line_id }}</td><td class="small" style="white-space:pre-line">{{ $e->note }}</td></tr>@endforeach
    </tbody></table></div></div>
    @endif
</div>
@endsection
