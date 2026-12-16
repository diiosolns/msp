@extends('layouts.tenant')
@section('title','New savings '.ucfirst($type))
@section('content')
<div class="container-xl py-3"><h2 class="page-title mb-3">New savings {{ ucfirst($type) }}</h2>@include('savings._alerts')
<div class="alert alert-info">This creates a pending instruction only. No account balance changes until independent approval, verified settlement and accounting posting.</div>
<form method="POST" action="{{ route($type==='deposit' ? 'savings.deposits.store' : 'savings.withdrawals.store') }}" class="card"><div class="card-body"><div class="row g-3">@csrf
<div class="col-md-6"><label class="form-label required">Account</label><select name="savings_account_id" class="form-select" required><option value="">Select account</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(old('savings_account_id',$selected)==$a->id)>{{ $a->account_number }} — {{ $a->currency_code }} — Available {{ $a->available_balance }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label required">Amount</label><input placeholder="e.g. 50000" type="number" min="0.0001" step="0.0001" name="amount" value="{{ old('amount') }}" class="form-control" required></div>
<div class="col-md-3"><label class="form-label required">Value date</label><input type="date" name="value_date" value="{{ old('value_date',today()->toDateString()) }}" class="form-control" required></div>
@if($type==='withdrawal')<div class="col-12"><label class="form-check"><input type="checkbox" name="closing" value="1" class="form-check-input" @checked(old('closing'))><span class="form-check-label">Closing withdrawal: pay out the whole balance less the withdrawal fee; the account closes when it is posted (holds released and interest capitalised first)</span></label></div>@endif
@if($type==='deposit')<div class="col-12 text-secondary small">For an approved account awaiting activation this is the opening deposit; it must reach the product's minimum opening balance.</div>@endif
</div></div><div class="card-footer"><button class="btn btn-primary">Create instruction</button><a href="{{ route('savings.transactions.index') }}" class="btn btn-outline-secondary">Cancel</a></div></form></div>
@endsection
