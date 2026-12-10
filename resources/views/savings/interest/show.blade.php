@extends('layouts.tenant')
@section('title','Interest details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><div><h2 class="page-title">Interest details</h2><p class="text-secondary mb-0">Record #{{ $record->id }}</p></div><div class="d-flex gap-2"><a href="{{ route('savings.interest.index') }}" class="btn btn-outline-secondary">Back to register</a></div></div>
    @include('savings._alerts')
    @include('savings._details',['fields'=>[
            'Account' => $record->savingsAccount?->account_number,
            'Accrual date' => $record->accrual_date?->format("Y-m-d"),
            'Opening balance' => $record->opening_balance,
            'Interest amount' => $record->interest_amount,
            'Annual rate' => $record->annual_rate,
            'Posted' => $record->posted ? "Yes" : "No",
            'Journal entry' => $record->journal_entry_id
    ]])

</div>
@endsection
