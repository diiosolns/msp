@extends('layouts.tenant')
@section('title','Cash Movement Details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex align-items-center justify-content-between mb-3"><h2 class="page-title">Cash movement: {{ $record->reference }}</h2><a class="btn btn-outline-secondary" href="{{ route('accounting.cash-movements.index') }}">Back</a></div>
    <div class="card"><div class="card-header"><h3 class="card-title">Movement details</h3></div><div class="card-body"><dl class="row mb-0">
        <dt class="col-sm-4">Cashbox</dt><dd class="col-sm-8"><a href="{{ route('accounting.cashboxes.show',$record->cashbox_id) }}">{{ $record->cashbox?->name ?? 'Cashbox' }}</a></dd>
        <dt class="col-sm-4">Branch</dt><dd class="col-sm-8">{{ $record->branch?->name ?? '—' }}</dd>
        <dt class="col-sm-4">Movement type</dt><dd class="col-sm-8">{{ ucfirst(str_replace('_',' ',$record->movement_type)) }}</dd>
        <dt class="col-sm-4">Amount</dt><dd class="col-sm-8 fw-semibold">{{ \App\Support\Ui\Money::text($record->amount, 4) }}</dd>
        <dt class="col-sm-4">Status</dt><dd class="col-sm-8">{{ ucfirst($record->status) }}</dd>
        <dt class="col-sm-4">Initiated by</dt><dd class="col-sm-8">{{ $record->initiatedBy?->name ?? '—' }}</dd>
        <dt class="col-sm-4">Approved by</dt><dd class="col-sm-8">{{ $record->approvedBy?->name ?? 'Not approved' }}</dd>
        <dt class="col-sm-4">Journal</dt><dd class="col-sm-8">{{ $record->journalEntry?->journal_number ?? 'Not linked' }} ({{ $record->journalEntry?->status ?? '—' }})</dd>
        <dt class="col-sm-4">Posted at</dt><dd class="col-sm-8">{{ $record->posted_at?->format('d M Y H:i') ?? 'Not posted' }}</dd>
        <dt class="col-sm-4">Created at</dt><dd class="col-sm-8">{{ $record->created_at?->format('d M Y H:i') ?? '—' }}</dd>
    </dl></div></div>
</div>
@endsection
