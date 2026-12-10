@extends('layouts.tenant')
@section('title','Savings Deposit') @section('content')<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Microfinance Management</div><h2 class="page-title">Savings Deposit</h2></div><div class="col-auto ms-auto"><div class="btn-list"></div></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-xl-9">
<form method="POST" action="{{ $formAction ?? '#' }}" enctype="multipart/form-data">@csrf
@if(!empty($formMethod) && strtoupper($formMethod)!=='POST') @method($formMethod) @endif
<div class="card"><div class="card-header"><h3 class="card-title">Savings Deposit</h3></div><div class="card-body"><div class="row g-3"><div class="col-md-6"><x-forms.select name="savings_account_id" label="Savings Account" :options="$savings_account_idOptions ?? []" :selected="$record->savings_account_id ?? null" /></div><div class="col-md-6"><x-forms.money name="amount" label="Amount" :value="$record->amount ?? null" /></div><div class="col-md-6"><x-forms.input name="transaction_date" label="Transaction Date" type="date" :value="$record->transaction_date ?? null" /></div><div class="col-md-6"><x-forms.input name="reference" label="Reference" type="text" :value="$record->reference ?? null" /></div></div></div>
<div class="card-footer text-end"><a href="#" class="btn btn-link">Cancel</a><button class="btn btn-primary" type="submit">Save</button></div></div>
</form></div></div></div></div>@endsection
