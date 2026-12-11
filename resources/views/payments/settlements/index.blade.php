@extends('layouts.tenant')
@section('title','Settlements')
@section('content')
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Settlements</h2><p class="text-secondary mb-0">Each business record waits here until independent evidence is confirmed, the settlement journal is posted and the record is completed.</p></div>
<div class="col-auto"><a class="btn btn-primary" href="{{ route('payments.settlements.create') }}">Open settlement</a></div></div></div>
<div class="row row-cards mb-3">@foreach(['awaiting_evidence','evidence_recorded','settled','journal_pending','journal_posted','completed','failed','exception'] as $s)<div class="col-6 col-md-3 col-xl"><a class="card card-sm text-reset" href="{{ route('payments.settlements.index',['status'=>$s]) }}"><div class="card-body"><div class="text-secondary small">{{ str_replace('_',' ',$s) }}</div><div class="h3 mb-0 {{ $s==='exception' && ($counts[$s] ?? 0) ? 'text-danger' : '' }}">{{ $counts[$s] ?? 0 }}</div></div></a></div>@endforeach</div>
<div class="card"><div class="table-responsive"><table class="table card-table table-vcenter"><thead><tr><th>Payment</th><th>Source</th><th>Direction</th><th class="text-end">Amount</th><th>Evidence</th><th>State</th><th></th></tr></thead><tbody>
@forelse($records as $r)<tr class="{{ $r->settlement_status==='exception' ? 'table-danger' : '' }}"><td>{{ $r->transaction_number }}</td><td>{{ $r->source_type }} #{{ $r->source_id }}</td><td>{{ $r->direction }}</td><td class="text-end font-monospace">{{ $r->getRawOriginal('amount') }} {{ $r->currency_code }}</td>
<td>{{ $r->evidence_type }} {{ $r->evidence_reference }}</td><td><span class="badge bg-secondary-lt">{{ str_replace('_',' ',$r->settlement_status) }}</span>@if($r->settlement_error)<div class="small text-danger">{{ $r->settlement_error }}</div>@endif</td>
<td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('payments.settlements.show',$r->id) }}">View</a></td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-4">No settlements.</td></tr>@endforelse</tbody></table></div><div class="card-footer">{{ $records->links() }}</div></div>
</div>
@endsection
