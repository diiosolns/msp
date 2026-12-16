@extends('layouts.tenant')
@section('title','Payment reconciliation')
@section('content')
@php($v1 = $record->workflow === 'v1')
@php($open = $v1 && in_array($record->status, ['draft','returned'], true))
@php($ccy = $record->currency_code)
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center g-2">
  <div class="col"><h2 class="page-title">Provider reconciliation #{{ $record->id }} @if($v1)<span class="text-secondary fs-4">v{{ $record->version }}</span>@endif <x-ui.status :status="$record->status" /></h2>
  @if(!$v1)<p class="text-secondary mb-0">Historical reconciliation recorded before the Phase 5 workflow. It is shown as stored and cannot be approved or changed.</p>@endif</div>
  <div class="col-12 col-md-auto ms-md-auto d-print-none msp-actions">
    <a class="btn btn-outline-secondary" href="{{ route('payments.reconciliations.index') }}">Back to register</a>
    @if($v1 && $can['export'] && in_array($record->status,['approved','superseded'],true))<a class="btn btn-outline-primary" href="{{ route('payments.reconciliations.export',$record->id) }}">Download signed-off detail</a>@endif
    @if($open && $can['create'])
      <form method="POST" action="{{ route('payments.reconciliations.recompute',$record->id) }}">@csrf<button class="btn btn-outline-secondary">Recompute</button></form>
      <form method="POST" action="{{ route('payments.reconciliations.submit',$record->id) }}">@csrf<input type="hidden" name="lock_version" value="{{ $record->lock_version }}"><button class="btn btn-primary" @disabled($record->exception_count > 0)>Submit for approval</button></form>
    @endif
    @if($v1 && $record->status==='submitted' && $can['approve'] && $independent)
      <form method="POST" action="{{ route('payments.reconciliations.approve',$record->id) }}">@csrf<input type="hidden" name="lock_version" value="{{ $record->lock_version }}"><button class="btn btn-success" onclick="return confirm('Approve? The reconciliation is recomputed and locked; it is refused if anything changed since submission.')">Approve reconciliation</button></form>
    @endif
  </div>
</div></div>

<div class="row row-cards mb-3">
  <div class="col-lg-7"><div class="card"><div class="card-header"><h3 class="card-title">Scope and evidence</h3></div><div class="card-body"><dl class="row mb-0">
    <dt class="col-5">Provider account</dt><dd class="col-7">{{ $integration ? (($integration->display_name ?: $integration->provider).' #'.$integration->id) : $record->provider }}</dd>
    <dt class="col-5">Scope</dt><dd class="col-7">{{ $v1 ? ($record->branch_id ? 'Branch #'.$record->branch_id : 'Institution-wide') : '—' }}</dd>
    <dt class="col-5">Currency / direction</dt><dd class="col-7">{{ $record->currency_code ?? '—' }} / {{ $record->direction ?? '—' }}</dd>
    <dt class="col-5">Window (UTC, end exclusive)</dt><dd class="col-7">{{ $record->window_start ?? $record->reconciliation_date }} → {{ $record->window_end ?? '—' }}</dd>
    <dt class="col-5">Statement time zone / cut-off grace</dt><dd class="col-7">{{ $record->statement_timezone ?? '—' }} / {{ $record->cutoff_grace_minutes ?? '—' }} min</dd>
    <dt class="col-5">Import</dt><dd class="col-7">@if($import)#{{ $import->id }} {{ $import->file_name }} · {{ $import->row_count }} lines<br><span class="text-secondary small font-monospace">sha256 {{ $import->content_sha256 }}</span><br><span class="small">{{ $import->source_evidence }}</span>@else — @endif</dd>
    <dt class="col-5">Prepared / submitted / approved</dt><dd class="col-7">{{ $users[$record->prepared_by] ?? $record->prepared_by ?? '—' }} / {{ $users[$record->submitted_by] ?? '—' }} / {{ $users[$record->approved_by] ?? $record->approved_by ?? '—' }}</dd>
    @if($record->return_reason)<dt class="col-5">Returned</dt><dd class="col-7">{{ $users[$record->returned_by] ?? '' }}: {{ $record->return_reason }}</dd>@endif
    @if($record->supersedes_id)<dt class="col-5">Supersedes</dt><dd class="col-7"><a href="{{ route('payments.reconciliations.show',$record->supersedes_id) }}">#{{ $record->supersedes_id }}</a></dd>@endif
    @if($record->superseded_by_id)<dt class="col-5">Superseded by</dt><dd class="col-7"><a href="{{ route('payments.reconciliations.show',$record->superseded_by_id) }}">#{{ $record->superseded_by_id }}</a></dd>@endif
    @if($record->evidence_sha256)<dt class="col-5">Evidence hash</dt><dd class="col-7 font-monospace small text-break">{{ $record->evidence_sha256 }}</dd>@endif
  </dl></div></div></div>
  <div class="col-lg-5"><div class="card"><div class="card-header"><h3 class="card-title">Totals (exact)</h3></div><div class="card-body"><dl class="row mb-0">
    <dt class="col-7">Statement gross</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->statement_gross ?? $record->settled_amount" :currency="$ccy" /></dd>
    <dt class="col-7">Statement fees</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->statement_fees" :currency="$ccy" /></dd>
    <dt class="col-7">Statement net</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->statement_net" :currency="$ccy" /></dd>
    <dt class="col-7">Internal population</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->internal_total ?? $record->expected_amount" :currency="$ccy" /></dd>
    <dt class="col-7">Less timing items carried forward</dt><dd class="col-5 text-end"><x-ui.money :amount="$record->timing_total" :currency="$ccy" /></dd>
    <dt class="col-7 fw-bold">Unexplained difference</dt><dd class="col-5 text-end fw-bold {{ ($record->unexplained_difference ?? $record->difference) != 0 ? 'text-danger' : '' }}"><x-ui.money :amount="$record->unexplained_difference ?? $record->difference" :currency="$ccy" /></dd>
    <dt class="col-7 fw-bold">Open exceptions</dt><dd class="col-5 text-end fw-bold {{ ($record->exception_count ?? 0) > 0 ? 'text-danger' : '' }}">{{ $record->exception_count ?? '—' }}</dd>
  </dl>
  @if($v1 && ($record->exception_count ?? 0) > 0)<div class="alert alert-warning mt-3 mb-0">Approval is blocked while any exception is open, even if the totals net to zero.</div>@endif
  </div></div></div>
</div>

@if($v1 && $record->status==='submitted' && $can['approve'] && $independent)
<div class="card mb-3"><div class="card-body"><form method="POST" action="{{ route('payments.reconciliations.return',$record->id) }}" class="row g-2 align-items-end">@csrf<input type="hidden" name="lock_version" value="{{ $record->lock_version }}">
  <div class="col"><label class="form-label" for="return_reason">Return for correction</label><input class="form-control" id="return_reason" name="reason" minlength="10" required placeholder="What must the preparer correct?"></div>
  <div class="col-auto"><button class="btn btn-outline-warning">Return</button></div></form></div></div>
@endif

@if($open && $can['create'])
<div class="row row-cards mb-3">
  <div class="col-md-6"><div class="card"><div class="card-body"><form method="POST" action="{{ route('payments.reconciliations.assign',$record->id) }}" class="row g-2 align-items-end">@csrf
    <div class="col"><label class="form-label" for="assigned_to">Assign investigation to</label><x-ui.select name="assigned_to" :options="\App\Support\FormOptions::usersWithPermission((int) $record->tenant_id, 'payments.reconciliations.investigate', $record->branch_id === null ? null : (int) $record->branch_id, $record->branch_id === null, $record->assigned_to)" :value="$record->assigned_to" placeholder="Choose a user who may investigate" required searchable /></div>
    <div class="col-auto"><button class="btn btn-outline-primary">Assign</button></div></form></div></div></div>
  @if(($record->statement_fees ?? 0) > 0)
  <div class="col-md-6"><div class="card"><div class="card-body"><form method="POST" action="{{ route('payments.reconciliations.fee-journal',$record->id) }}" class="row g-2 align-items-end">@csrf
    <div class="col"><label class="form-label" for="fee_date">Draft fee journal ({{ $record->statement_fees }}) for posting date</label><input type="date" class="form-control" id="fee_date" name="posting_date" value="{{ now()->toDateString() }}" required></div>
    <div class="col-auto"><button class="btn btn-outline-primary">Draft journal</button></div></form></div></div></div>
  @endif
</div>
@endif
@if($v1 && $can['create'] && in_array($record->status,['approved','draft','returned'],true) && !$record->superseded_by_id)
<details class="card mb-3"><summary class="card-header"><h3 class="card-title">Supersede with a new version</h3></summary><div class="card-body">
  <form method="POST" action="{{ route('payments.reconciliations.supersede',$record->id) }}" enctype="multipart/form-data" class="row g-2">@csrf
    <div class="col-12"><label class="form-label" for="sup_reason">Reason</label><input placeholder="e.g. Two provider lines missing from the file" class="form-control" id="sup_reason" name="reason" minlength="10" required></div>
    <div class="col-md-6"><label class="form-label" for="sup_file">Corrected statement file (optional; omit to reuse the same import)</label><input type="file" class="form-control" id="sup_file" name="statement_file"></div>
    <div class="col-md-6"><label class="form-label" for="sup_lines">…or corrected statement lines</label><textarea class="form-control font-monospace" id="sup_lines" name="statement_lines" rows="3"></textarea></div>
    <div class="col-12 text-end"><button class="btn btn-outline-danger">Prepare superseding version</button></div>
  </form><div class="form-hint mt-2">The current version stays readable. An approved version is only replaced when the new version is approved.</div></div></details>
@endif

<div class="card"><div class="card-header"><h3 class="card-title">Lines</h3><div class="card-actions"><a href="{{ request()->fullUrlWithQuery(['only'=>'exceptions']) }}" class="btn btn-sm {{ $filter==='exceptions'?'btn-primary':'btn-outline-primary' }}">Exceptions only</a> <a href="{{ request()->fullUrlWithQuery(['only'=>'all']) }}" class="btn btn-sm {{ $filter==='all'?'btn-primary':'btn-outline-primary' }}">All</a></div></div>
<div class="table-responsive"><table class="table card-table table-vcenter table-sm msp-stack"><thead><tr><th>Side</th><th>#</th><th>Reference</th><th>Type</th><th>Time (UTC)</th><th class="text-end">Gross</th><th class="text-end">Fee</th><th class="text-end">Net</th><th>Internal payment</th><th class="text-end">Internal</th><th class="text-end">Difference</th><th>Status</th><th>Investigation</th></tr></thead><tbody>
@forelse($lines as $line)
<tr class="{{ $line->exception ? 'table-danger' : '' }}">
  <td>{{ $line->side ?? 'statement' }}</td><td>{{ $line->line_no }}</td><td class="text-break">{{ $line->provider_reference }}</td><td>{{ $line->entry_type }}</td>
  <td class="small">{{ $line->transaction_at }}</td>
  <td class="text-end"><x-ui.money :amount="$line->gross_amount ?? $line->provider_amount" /></td><td class="text-end"><x-ui.money :amount="$line->fee_amount" /></td><td class="text-end"><x-ui.money :amount="$line->net_amount" /></td>
  <td>{{ $line->transaction_number ?? ($line->payment_transaction_id ? '#'.$line->payment_transaction_id : '—') }}</td>
  <td class="text-end"><x-ui.money :amount="$line->internal_amount" /></td><td class="text-end"><x-ui.money :amount="$line->difference" /></td>
  <td><x-ui.status :status="$line->exception ? 'exception' : 'matched'" :label="str_replace('_',' ',(string)$line->match_status)" />@if($line->resolution)<div class="small text-secondary">{{ $line->resolution }}: {{ $line->resolution_note }}</div>@endif</td>
  <td class="msp-line-actions">
    @if($line->investigation_note)<div class="small text-secondary" style="white-space:pre-line">{{ $line->investigation_note }}</div>@endif
    @if($v1 && in_array($record->status,['draft','returned','submitted'],true) && $can['investigate'])
      <form method="POST" action="{{ route('payments.reconciliations.lines.investigate',[$record->id,$line->id]) }}" class="d-flex gap-1 mt-1">@csrf<input class="form-control form-control-sm" name="note" placeholder="Note / evidence ref" required><button class="btn btn-sm btn-outline-secondary">Add</button></form>
    @endif
    @if($open && $can['create'] && ($line->side ?? 'statement')==='statement' && $line->entry_type!=='fee' && $line->exception)
      <form method="POST" action="{{ route('payments.reconciliations.lines.rematch',[$record->id,$line->id]) }}" class="d-flex gap-1 mt-1">@csrf<input type="hidden" name="lock_version" value="{{ $record->lock_version }}"><input type="number" min="1" class="form-control form-control-sm" name="payment_transaction_id" placeholder="Payment id" required><input class="form-control form-control-sm" name="note" placeholder="Why" required minlength="5"><button class="btn btn-sm btn-outline-primary">Rematch</button></form>
    @endif
    @if($open && $can['create'] && ($line->side ?? '')==='internal')
      <form method="POST" action="{{ route('payments.reconciliations.lines.timing',[$record->id,$line->id]) }}" class="d-flex gap-1 mt-1">@csrf<input type="hidden" name="lock_version" value="{{ $record->lock_version }}"><input type="hidden" name="timing" value="{{ $line->resolution==='timing' ? 0 : 1 }}"><input class="form-control form-control-sm" name="note" placeholder="Why" required minlength="5"><button class="btn btn-sm btn-outline-primary">{{ $line->resolution==='timing' ? 'Remove timing' : 'Carry as timing' }}</button></form>
    @endif
  </td>
</tr>
@empty<tr><td colspan="13" class="text-secondary text-center">No lines.</td></tr>@endforelse
</tbody></table></div><div class="card-footer">{{ $lines->links() }}</div></div>

@if($v1)
<div class="card mt-3"><div class="card-header"><h3 class="card-title">Audit history</h3></div><div class="table-responsive"><table class="table card-table table-sm"><thead><tr><th>When</th><th>Event</th><th>Actor</th><th>Line</th><th>Note</th></tr></thead><tbody>
@foreach($events as $e)<tr><td class="small">{{ $e->created_at }}</td><td>{{ str_replace('_',' ',$e->event) }}</td><td>{{ $e->actor_id }}</td><td>{{ $e->line_id }}</td><td class="small" style="white-space:pre-line">{{ $e->note }}</td></tr>@endforeach
</tbody></table></div></div>
@endif
</div>
@endsection
