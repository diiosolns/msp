@extends('layouts.tenant')
@section('title',$record ? 'Edit Bank Account' : 'Register Bank Account')
@section('content')
@php($editing = $record !== null)
<div class="container-xl py-3">
    <div class="mb-3"><h2 class="page-title">{{ $editing ? 'Edit bank account' : 'Register a bank account' }}</h2>
        <div class="text-secondary">Record the institution's bank account, the branch that operates it and the ledger account it posts to.</div></div>
    @include('accounting.partials.banking-alerts')
    <form method="POST" action="{{ $editing ? route('accounting.bank-accounts.update',$record->id) : route('accounting.bank-accounts.store') }}" autocomplete="off">
        @csrf
        @if($editing) @method('PUT') @endif
        <div class="row row-cards">
            <div class="col-lg-8">
                <div class="card mb-3"><div class="card-header"><h3 class="card-title">1. Bank account details</h3></div><div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="account_name">Account name</label>
                        <input class="form-control @error('account_name') is-invalid @enderror" name="account_name" id="account_name" required maxlength="255" value="{{ old('account_name',$record?->account_name) }}" placeholder="e.g. Main Operating Account">
                        <div class="form-hint">The name on the account, as the bank shows it.</div>@error('account_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="bank_name">Bank</label>
                        <input class="form-control @error('bank_name') is-invalid @enderror" name="bank_name" id="bank_name" required maxlength="255" value="{{ old('bank_name',$record?->bank_name) }}" placeholder="e.g. CRDB Bank">
                        <div class="form-hint">The bank that holds the account.</div>@error('bank_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label {{ $editing ? '' : 'required' }}" for="account_number">Account number</label>
                        <input class="form-control @error('account_number') is-invalid @enderror" name="account_number" id="account_number" {{ $editing ? '' : 'required' }} maxlength="34" @disabled($editing && $locked) placeholder="{{ $editing ? 'Current: '.$record->masked_account_number : 'e.g. 0150 1234 5678 00' }}">
                        <div class="form-hint">{{ $editing ? ($locked ? 'Locked: reconciliations or settlements reference this account.' : 'Leave blank to keep the current number.') : 'Stored encrypted. Only the last four digits are ever displayed.' }}</div>@error('account_number')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="status">Status</label>
                        <select class="form-select @error('status') is-invalid @enderror" id="status" name="status" required>
                            @foreach($statuses as $value=>$label)<option value="{{ $value }}" @selected(old('status',$record?->status ?? 'active')===$value)>{{ $label }}</option>@endforeach
                        </select><div class="form-hint">Only active accounts can be chosen for settlements.</div>@error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div></div></div>
                <div class="card mb-3"><div class="card-header"><h3 class="card-title">2. Branch and accounting</h3></div><div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="branch_id">Branch</label>
                        <select class="form-select @error('branch_id') is-invalid @enderror" id="branch_id" name="branch_id" required><option value="">Select branch...</option>
                            @foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)old('branch_id',$record?->branch_id)===(string)$branch->id)>{{ $branch->name }}</option>@endforeach
                        </select><div class="form-hint">Only branches you are authorized to manage are listed.</div>@error('branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="currency_code">Currency</label>
                        <select class="form-select @error('currency_code') is-invalid @enderror" id="currency_code" name="currency_code" required>
                            @foreach($currencies as $currency)<option value="{{ $currency->code }}" @selected(old('currency_code',$record?->currency_code ?? $defaultCurrency)===$currency->code)>{{ $currency->code }} — {{ $currency->name }}</option>@endforeach
                        </select><div class="form-hint">Settlements can use this account only for records in the same currency.</div>@error('currency_code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><label class="form-label required" for="gl_account_id">General ledger account</label>
                        <select class="form-select @error('gl_account_id') is-invalid @enderror" id="gl_account_id" name="gl_account_id" required><option value="">Select GL account...</option>
                            @foreach($glAccounts as $gl)<option value="{{ $gl->id }}" @selected((string)old('gl_account_id',$record?->gl_account_id)===(string)$gl->id)>{{ $gl->account_code }} — {{ $gl->account_name }}{{ $gl->currency_code ? ' ('.$gl->currency_code.')' : '' }}</option>@endforeach
                        </select>
                        <div class="form-hint">Active asset accounts not already linked to another bank account or cashbox. @if(app(\App\Support\TenantAccess::class)->canManage('accounting.chart_of_accounts.create'))Need a new one? <a href="{{ route('accounting.chart-of-accounts.create') }}">Add a GL account</a>.@endif</div>
                        @error('gl_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div></div></div>
                <div class="d-flex justify-content-end gap-2"><a class="btn btn-outline-secondary" href="{{ $editing ? route('accounting.bank-accounts.show',$record->id) : route('accounting.bank-accounts.index') }}">Cancel</a><button class="btn btn-primary" type="submit">{{ $editing ? 'Save changes' : 'Register bank account' }}</button></div>
            </div>
            <div class="col-lg-4"><div class="card"><div class="card-header"><h3 class="card-title">Before you continue</h3></div><div class="card-body text-secondary">
                <p>Give each bank account its own GL account so its balance can be reconciled against bank statements.</p>
                <p>Registering an account does not post a journal entry. Record the opening balance through a journal.</p>
                @if($editing && $locked)<p class="mb-0"><strong>Note:</strong> Reconciliations or settlements reference this account, so its branch, currency, GL account and number cannot change.</p>@endif
            </div></div></div>
        </div>
    </form>
</div>
@endsection
