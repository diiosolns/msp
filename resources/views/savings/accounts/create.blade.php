@extends('layouts.tenant')
@section('title','Open savings account')
@section('content')
<div class="container-xl py-3"><h2 class="page-title mb-3">Open savings account</h2>@include('savings._alerts')
<div class="alert alert-info">New accounts start with zero ledger and available balances. Opening deposits must be posted through the separate payment workflow.</div>
<form method="POST" action="{{ route('savings.accounts.store') }}" class="card"><div class="card-body"><div class="row g-3">@csrf
<div class="col-md-4"><label class="form-label required">Branch</label><select name="branch_id" class="form-select" required><option value="">Select branch</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id')==$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label required">Client</label><select name="client_id" class="form-select" required><option value="">Select client</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected(old('client_id')==$c->id)>{{ $c->client_number ?? ('Client #'.$c->id) }} — Branch #{{ $c->branch_id }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label required">Savings product</label><select name="savings_product_id" class="form-select" required><option value="">Select product</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected(old('savings_product_id')==$p->id)>{{ $p->name }} ({{ $p->currency_code }})</option>@endforeach</select></div>
</div></div><div class="card-footer"><button class="btn btn-primary">Open account</button><a href="{{ route('savings.accounts.index') }}" class="btn btn-outline-secondary">Cancel</a></div></form></div>
@endsection
