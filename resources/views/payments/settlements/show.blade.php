@extends('layouts.tenant')
@section('title','Settlement '.$record->transaction_number)
@section('content')
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Settlement {{ $record->transaction_number }} <span class="badge bg-secondary-lt">{{ str_replace('_',' ',$record->settlement_status) }}</span></h2>
<p class="text-secondary mb-0">{{ $record->source_type }} #{{ $record->source_id }} · {{ $record->direction }} {{ $record->getRawOriginal('amount') }} {{ $record->currency_code }} · channel {{ $method?->method_type ?? '—' }}</p></div>
<div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route('payments.settlements.index') }}">Back</a></div></div></div>
@if($record->settlement_error)<div class="alert alert-danger">{{ $record->settlement_error }}</div>@endif
<div class="row row-cards mb-3">
<div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Evidence policy</h3></div><div class="card-body">
@if($policy)<p class="mb-1">Accepted evidence: <strong>{{ implode(', ', $policy['evidence']) }}</strong></p><p class="mb-0">Checker: <strong>{{ $policy['checker']==='independent_user' ? 'a second user with payments.settlements.confirm, independent of the initiator and the recorder' : 'the provider adapter, verifying the signed callback against the integration contract' }}</strong></p>@else<p class="text-danger mb-0">No policy for this channel.</p>@endif
<dl class="row mt-3 mb-0"><dt class="col-5">Evidence</dt><dd class="col-7">{{ $record->evidence_type ?? '—' }} {{ $record->evidence_reference }}</dd><dt class="col-5">Recorded by / confirmed by</dt><dd class="col-7">{{ $record->evidence_recorded_by ?? '—' }} / {{ $record->evidence_confirmed_by ?? '—' }} {{ $record->evidence_confirmed_at }}</dd>
<dt class="col-5">Provider reference</dt><dd class="col-7">{{ $record->provider_reference ?? '—' }}</dd><dt class="col-5">Journal</dt><dd class="col-7">@if($journal)<a href="{{ route('accounting.journals.show',$journal->id) }}">{{ $journal->journal_number }}</a> ({{ $journal->status }})@else — @endif</dd></dl>
</div></div></div>
<div class="col-lg-6"><div class="card"><div class="card-header"><h3 class="card-title">Next step</h3></div><div class="card-body">
@if($record->settlement_status==='awaiting_evidence' && ($policy['checker'] ?? '')==='independent_user' && $can['record'])
<form method="POST" action="{{ route('payments.settlements.evidence',$record->id) }}" class="row g-2">@csrf<div class="col-12"><label class="form-label" for="ref">{{ $policy['evidence'][0] === 'cash_receipt' ? 'Cash receipt number' : 'Bank advice / transfer reference' }}</label><input placeholder="e.g. MP2026120100001" class="form-control" id="ref" name="reference" required></div><div class="col-12 text-end"><button class="btn btn-primary">Record evidence</button></div></form>
@elseif($record->settlement_status==='awaiting_evidence')<p class="mb-0">Waiting for verified provider evidence (signed callback). It cannot be confirmed by hand.</p>
@elseif($record->settlement_status==='evidence_recorded' && $can['confirm'])
<form method="POST" action="{{ route('payments.settlements.confirm',$record->id) }}" class="row g-2">@csrf<p class="mb-1">Re-key the reference and amount from the physical receipt or bank advice. You must not be the person who recorded it or initiated the record.</p><div class="col-md-7"><input class="form-control" name="reference" placeholder="Reference" required></div><div class="col-md-5"><input class="form-control" name="amount" placeholder="Amount" required></div><div class="col-12 text-end"><button class="btn btn-success">Confirm evidence</button></div></form>
@elseif($record->settlement_status==='settled' && $can['journal'])
<form method="POST" action="{{ route('payments.settlements.journal',$record->id) }}" class="row g-2">@csrf<div class="col"><label class="form-label" for="pd">Posting date</label><input type="date" class="form-control" id="pd" name="posting_date" value="{{ now()->toDateString() }}" required></div><div class="col-auto align-self-end"><button class="btn btn-primary">Draft settlement journal</button></div></form>
@elseif($record->settlement_status==='journal_pending')<p class="mb-0">The journal follows the maker/checker workflow: submit it, then the assigned checker approves and posts it.</p>
@elseif(in_array($record->settlement_status,['journal_posted','exception'],true) && $record->journal_entry_id)
<form method="POST" action="{{ route('payments.settlements.complete',$record->id) }}">@csrf<button class="btn btn-primary">Complete the business record</button></form>
@elseif(($record->settlement_status==='disputed' || ($record->settlement_status==='exception' && !$record->journal_entry_id)) && $can['confirm'])
<form method="POST" action="{{ route('payments.settlements.resolve',$record->id) }}" class="row g-2">@csrf<p class="mb-1">Record what the investigation found (provider statement, bank call, receipt). Resolving returns the settlement to its last confirmed step; it never changes posted ledger entries.</p><div class="col-12"><textarea placeholder="e.g. Confirmed against the provider statement" class="form-control" name="note" rows="2" minlength="10" required></textarea></div><div class="col-12 text-end"><button class="btn btn-warning">Resolve investigation</button></div></form>
@else<p class="mb-0 text-secondary">No action available for you in this state.</p>@endif
</div></div></div></div>
<div class="card"><div class="card-header"><h3 class="card-title">Reconciliation checks</h3></div><div class="table-responsive"><table class="table card-table table-sm"><tbody>
@foreach($checks as $c)<tr><td>{{ $c['check'] }}</td><td><span class="badge {{ $c['ok'] ? 'bg-success-lt' : 'bg-danger-lt' }}">{{ $c['ok'] ? 'OK' : 'Check' }}</span></td><td class="small text-secondary">{{ $c['detail'] }}</td></tr>@endforeach
</tbody></table></div></div>
</div>
@endsection
