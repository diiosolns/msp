@extends('layouts.tenant')
@section('title','Transactions details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><div><h2 class="page-title">Transactions details</h2><p class="text-secondary mb-0">Record #{{ $record->id }}</p></div><div class="d-flex gap-2"><a href="{{ route('savings.transactions.index') }}" class="btn btn-outline-secondary">Back to register</a>@if($record->status==='pending' && $canApprove && (int)$record->initiated_by !== (int)auth()->id() && Route::has('savings.transactions.approve'))
<form method="POST" action="{{ route('savings.transactions.approve',$record->id) }}">@csrf<button class="btn btn-primary">Approve</button></form>@endif
@if(in_array($record->status,['pending','approved']) && $canCancel && Route::has('savings.transactions.cancel'))
<form method="POST" action="{{ route('savings.transactions.cancel',$record->id) }}">@csrf<button class="btn btn-outline-danger" onclick="return confirm('Cancel this instruction?')">Cancel</button></form>@endif</div></div>
    @include('savings._alerts')
    @include('savings._details',['fields'=>[
            'Transaction' => $record->transaction_number,
            'Account' => $record->savingsAccount?->account_number,
            'Type' => $record->transaction_type,
            'Amount' => $record->amount,
            'Balance after' => $record->balance_after,
            'Value date' => $record->value_date?->format("Y-m-d"),
            'Posted at' => $record->posted_at?->format("Y-m-d H:i"),
            'Status' => $record->status,
            'Payment transaction' => $record->payment_transaction_id,
            'Journal entry' => $record->journal_entry_id,
            'Initiated by' => $record->initiated_by,
            'Approved by' => $record->approved_by,
            'Reversed by' => $record->reversed_by_id
    ]])

</div>
@endsection
