@extends('layouts.tenant')
@section('title','New Collection Case')
@section('content')
<div class="page-header"><div class="container-xl"><h2 class="page-title">New Collection Case</h2></div></div>
<div class="page-body"><div class="container-xl"><div class="card">
<form method="POST" action="{{ route('loans.collections.store') }}">@csrf
<div class="card-header"><h3 class="card-title">Case Information</h3></div><div class="card-body"><div class="row g-3">
@if($errors->any())<div class="col-12"><div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>@endif
<div class="col-md-6"><label class="form-label required">Loan</label><select class="form-select" name="loan_id" required><option value="">Select loan</option>@foreach($loans as $loan)<option value="{{ $loan->id }}" @selected(old('loan_id',request('loan_id'))==$loan->id)>{{ $loan->loan_number }} — DPD {{ $loan->days_past_due }} ({{ $loan->currency_code }})</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label">Assigned Officer</label><select class="form-select" name="assigned_to"><option value="">Current user</option>@foreach($officers as $officer)<option value="{{ $officer->id }}" @selected(old('assigned_to')==$officer->id)>{{ $officer->email }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label required">Priority</label><select class="form-select" name="priority" required>@foreach(['low','medium','high','critical'] as $priority)<option value="{{ $priority }}" @selected(old('priority','medium')===$priority)>{{ ucfirst($priority) }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label">Next Action At</label><input class="form-control" type="datetime-local" name="next_action_at" value="{{ old('next_action_at') }}"></div>
</div></div><div class="card-footer d-flex gap-2"><button class="btn btn-primary">Open Case</button><a class="btn" href="{{ route('loans.collections.index') }}">Cancel</a></div></form>
</div></div></div>
@endsection
