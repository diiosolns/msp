@extends('layouts.tenant')
@section('title','Products details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><div><h2 class="page-title">Products details</h2><p class="text-secondary mb-0">Record #{{ $record->id }}</p></div><div class="d-flex gap-2"><a href="{{ route('savings.products.index') }}" class="btn btn-outline-secondary">Back to register</a>@if(Route::has('savings.products.edit'))<a href="{{ route('savings.products.edit',$record->id) }}" class="btn btn-primary">Edit product</a>@endif</div></div>
    @include('savings._alerts')
    @include('savings._details',['fields'=>[
            'Code' => $record->code,
            'Name' => $record->name,
            'Type' => \App\Support\FormOptions::savingsProductTypes()[$record->product_type] ?? $record->product_type,
            'Currency' => $record->currency_code,
            'Minimum opening balance' => $record->min_opening_balance,
            'Minimum balance' => $record->min_balance,
            'Annual interest rate' => $record->annual_interest_rate,
            'Interest calculation' => \App\Support\FormOptions::savingsInterestCalculations()[$record->interest_calculation] ?? $record->interest_calculation,
            'Posting frequency' => \App\Support\FormOptions::savingsPostingFrequencies()[$record->interest_posting_frequency] ?? $record->interest_posting_frequency,
            'Withdrawal limit' => $record->withdrawal_limit,
            'Withdrawal fee' => $record->withdrawal_fee,
            'Accounts opened' => $record->savings_accounts_count,
            'Status' => $record->status
    ]])

</div>
@endsection
