@extends('layouts.tenant')
@section('title', 'Record Recovery')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center"><div class="col"><div class="page-pretitle">Loans / Collections &amp; Recovery</div><h2 class="page-title">Record Recovery</h2></div><div class="col-auto ms-auto"><a href="{{ route('loans.recoveries.index') }}" class="btn btn-outline-secondary">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="card"><form method="POST" action="{{ route('loans.recoveries.store') }}">@csrf<div class="card-body">
        <p class="text-secondary">A recovery is recorded as pending. The receipt is then settled through Payments &gt; Settlements (evidence and an independent checker), and the recovery journal is posted through Accounting. The loan stays written off.</p>
        <div class="row g-3">
            <div class="col-md-8"><label class="form-label required" for="write_off_id">Posted write-off</label>
                <select class="form-select" id="write_off_id" name="write_off_id" required><option value="">Select</option>
                    @foreach($writeOffs as [$w, $left])<option value="{{ $w->id }}" @selected((int) old('write_off_id') === $w->id)>#{{ $w->id }} · {{ $w->loan?->loan_number }} · recoverable {{ $w->loan?->currency_code }} {{ \App\Support\Ui\Money::text($left, 2) }}</option>@endforeach
                </select></div>
            <div class="col-md-4"><label class="form-label required" for="amount">Amount</label><input placeholder="e.g. 200000" type="number" step="0.0001" min="0" class="form-control" id="amount" name="amount" required value="{{ old('amount') }}"></div>
        </div>
    </div><div class="card-footer text-end"><button class="btn btn-primary">Record recovery</button></div></form></div>
</div></div>
@endsection
