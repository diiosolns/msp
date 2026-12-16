@extends('layouts.tenant')
@section('title', 'Collection Case')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Collection Case #{{ $record->id }}</h2></div><div class="col-auto ms-auto"><a href="{{ route('loans.collections.index') }}" class="btn btn-outline-secondary">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Record Details</h3></div><div class="card-body"><div class="row g-4"><div class="col-md-6"><div class="text-secondary small">Loan Number</div><div class="fw-semibold">{{ $record->loan->loan_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Client</div><div class="fw-semibold">{{ $record->loan->client->client_number ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Status</div><div class="fw-semibold">{{ ucfirst(str_replace("_"," ",$record->case_status)) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Priority</div><div class="fw-semibold">{{ ucfirst($record->priority) }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Assigned Officer</div><div class="fw-semibold">{{ $record->assignedTo->email ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Opened At</div><div class="fw-semibold">{{ $record->opened_at?->format("d M Y H:i") ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Next Action</div><div class="fw-semibold">{{ $record->next_action_at?->format("d M Y H:i") ?? "—" }}</div></div>
<div class="col-md-6"><div class="text-secondary small">Closed At</div><div class="fw-semibold">{{ $record->closed_at?->format("d M Y H:i") ?? "—" }}</div></div></div></div></div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Action History</h3></div><div class="table-responsive"><table class="table card-table table-vcenter"><thead><tr><th>When</th><th>Type</th><th>Notes</th><th>Promise Amount</th><th>Promise Date</th><th>Follow-up</th></tr></thead><tbody>
@forelse($record->loanCollectionActions as $action)
<tr><td>{{ $action->performed_at?->format('d M Y H:i') }}</td><td>{{ ucfirst(str_replace('_',' ',$action->action_type)) }}</td><td class="text-wrap">{{ $action->notes ?? '—' }}</td><td>{{ $action->promise_to_pay_amount ?? '—' }}</td><td>{{ $action->promise_to_pay_date?->format('d M Y') ?? '—' }}</td><td>{{ $action->next_follow_up_at?->format('d M Y H:i') ?? '—' }}</td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary">No actions recorded.</td></tr>@endforelse
</tbody></table></div></div>
@if(in_array($record->case_status,['open','in_progress']) && Route::has('loans.collections.actions.store'))
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Record Collection Action</h3></div><form method="POST" action="{{ route('loans.collections.actions.store',$record->id) }}">@csrf<div class="card-body"><div class="row g-3">
<div class="col-md-4"><label class="form-label required">Action Type</label><select class="form-select" name="action_type" required>@foreach(['call','sms','email','visit','letter','promise_to_pay','other'] as $type)<option value="{{ $type }}" @selected(old('action_type')===$type)>{{ ucfirst(str_replace('_',' ',$type)) }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label">Promise Amount</label><input placeholder="e.g. 50000" class="form-control" name="promise_to_pay_amount" type="number" min="0" step="0.0001" value="{{ old('promise_to_pay_amount') }}"></div>
<div class="col-md-4"><label class="form-label">Promise Date</label><input class="form-control" name="promise_to_pay_date" type="date" value="{{ old('promise_to_pay_date') }}"></div>
<div class="col-md-4"><label class="form-label">Next Follow-up</label><input class="form-control" name="next_follow_up_at" type="datetime-local" value="{{ old('next_follow_up_at') }}"></div>
<div class="col-md-8"><label class="form-label">Notes</label><textarea placeholder="e.g. Client promised to pay after harvest sale" class="form-control" rows="2" name="notes">{{ old('notes') }}</textarea></div>
</div></div><div class="card-footer"><button class="btn btn-primary">Save Action</button></div></form></div>
@endif
@if(in_array($record->case_status,['open','in_progress']) && Route::has('loans.collections.close'))
<form method="POST" action="{{ route('loans.collections.close',$record->id) }}" onsubmit="return confirm('Close this collection case?')">@csrf<button class="btn btn-outline-danger">Close Collection Case</button></form>
@endif
</div></div>
@endsection
