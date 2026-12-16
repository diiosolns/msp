@extends('layouts.tenant')
@section('title','Place savings hold')
@section('content')
<div class="container-xl py-3"><h2 class="page-title mb-3">Place savings hold</h2>@include('savings._alerts')
<form method="POST" action="{{ route('savings.holds.store') }}" class="card"><div class="card-body"><div class="row g-3">@csrf
<div class="col-md-6"><label class="form-label required">Account</label><select name="savings_account_id" class="form-select" required><option value="">Select account</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(old('savings_account_id',$selected ?? null)==$a->id)>{{ $a->account_number }} — Available {{ $a->available_balance }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label required">Amount</label><input placeholder="e.g. 200000" type="number" step="0.0001" min="0.0001" name="amount" value="{{ old('amount') }}" class="form-control" required></div>
<div class="col-md-3"><label class="form-label">Expires at</label><input type="datetime-local" name="expires_at" value="{{ old('expires_at') }}" class="form-control"><small class="text-secondary">Optional; the hold stops restricting funds at this time.</small></div>
<div class="col-12"><label class="form-label required">Reason</label><textarea placeholder="e.g. Security for loan LN-2026-0012" name="reason" rows="3" class="form-control" required>{{ old('reason') }}</textarea></div>
</div></div><div class="card-footer"><button class="btn btn-primary">Place hold</button><a href="{{ route('savings.holds.index') }}" class="btn btn-outline-secondary">Cancel</a></div></form></div>
@endsection
