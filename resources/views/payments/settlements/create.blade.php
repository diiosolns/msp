@extends('layouts.tenant')
@section('title','Open settlement')
@section('content')
<div class="container-xl py-3"><div class="page-header mb-3"><h2 class="page-title">Open settlement</h2></div>@include('payments.partials.alerts')
<form method="POST" action="{{ route('payments.settlements.store') }}">@csrf<div class="card"><div class="card-body">
<div class="alert alert-info">Amount, currency, direction, branch and client are read from the business record; they cannot be typed here. The record must already be approved (or pending, for loan repayments).</div>
<div class="row g-3">
<div class="col-md-4"><label class="form-label required" for="source_type">Record type</label><select class="form-select" name="source_type" id="source_type" required>@foreach($types as $t)<option value="{{ $t }}" @selected(old('source_type',$source_type)===$t)>{{ str_replace('_',' ',$t) }}</option>@endforeach</select></div>
<div class="col-md-2"><label class="form-label required" for="source_id">Record id</label><input type="number" min="1" class="form-control" name="source_id" id="source_id" value="{{ old('source_id',$source_id) }}" required></div>
<div class="col-md-6"><label class="form-label required" for="method_id">Payment channel</label><select class="form-select" name="method_id" id="method_id" required><option value="">Choose…</option>@foreach($methods as $m)<option value="{{ $m->id }}" @selected(old('method_id')==$m->id)>{{ $m->name }} ({{ $m->method_type }}: {{ implode(', ', config('settlement.channels.'.$m->method_type.'.evidence', ['no policy'])) }})</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="cashbox_id">Cashbox (cash)</label><select class="form-select" name="cashbox_id" id="cashbox_id"><option value="">—</option>@foreach($cashboxes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="bank_account_id">Bank account (bank transfer, cheque)</label><select class="form-select" name="bank_account_id" id="bank_account_id"><option value="">—</option>@foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->account_name }} ({{ $b->currency_code }})</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="integration_id">Provider account (mobile money, card)</label><select class="form-select" name="integration_id" id="integration_id"><option value="">—</option>@foreach($integrations as $i)<option value="{{ $i->id }}">{{ $i->display_name ?: $i->provider }}</option>@endforeach</select></div>
</div></div><div class="card-footer text-end"><a class="btn btn-outline-secondary me-2" href="{{ route('payments.settlements.index') }}">Cancel</a><button class="btn btn-primary">Open settlement</button></div></div></form></div>
@endsection
