@extends('layouts.tenant')
@section('title',$record ? 'Edit Cashbox' : 'Create Cashbox')
@section('content')
@php($editing = $record !== null)
<div class="container-xl py-3">
    <div class="mb-3"><h2 class="page-title">{{ $editing ? 'Edit cashbox' : 'Create a cashbox' }}</h2>
        <div class="text-secondary">Set up the cashbox, its branch, ledger account and responsible custodian.</div></div>
    @include('accounting.partials.banking-alerts')
    <form method="POST" action="{{ $editing ? route('accounting.cashboxes.update',$record->id) : route('accounting.cashboxes.store') }}">
        @csrf
        @if($editing) @method('PUT') @endif
        <div class="row row-cards">
            <div class="col-lg-8">
                <div class="card mb-3"><div class="card-header"><h3 class="card-title">1. Cashbox identification</h3></div><div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="code">Cashbox code</label>
                        <input class="form-control @error('code') is-invalid @enderror" name="code" id="code" required maxlength="60" pattern="[A-Za-z0-9_-]+" value="{{ old('code',$record?->code) }}" placeholder="e.g. DAR-HQ-CASH-01">
                        <div class="form-hint">Unique identifier. Use letters, numbers, hyphens or underscores.</div>@error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="name">Cashbox name</label>
                        <input class="form-control @error('name') is-invalid @enderror" name="name" id="name" required maxlength="255" value="{{ old('name',$record?->name) }}" placeholder="e.g. Main Cash Desk">
                        <div class="form-hint">A descriptive name staff will recognize.</div>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="branch_id">Branch</label>
                        <select class="form-select @error('branch_id') is-invalid @enderror" id="branch_id" name="branch_id" required><option value="">Select branch...</option>
                            @foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)old('branch_id',$record?->branch_id)===(string)$branch->id)>{{ $branch->name }}</option>@endforeach
                        </select><div class="form-hint">Only branches you are authorized to manage are listed.</div>@error('branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="status">Status</label>
                        <select class="form-select @error('status') is-invalid @enderror" id="status" name="status" required>
                            <option value="active" @selected(old('status',$record?->status ?? 'active')==='active')>Active — available for operations</option>
                            <option value="inactive" @selected(old('status',$record?->status)==='inactive')>Inactive — not available</option>
                        </select>@error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div></div></div>
                <div class="card mb-3"><div class="card-header"><h3 class="card-title">2. Accounting and custody</h3></div><div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="gl_account_id">General ledger account</label>
                        <select class="form-select @error('gl_account_id') is-invalid @enderror" id="gl_account_id" name="gl_account_id" required><option value="">Select active GL account...</option>
                            @foreach($glAccounts as $gl)<option value="{{ $gl->id }}" @selected((string)old('gl_account_id',$record?->gl_account_id)===(string)$gl->id)>{{ $gl->account_code }} — {{ $gl->account_name }}</option>@endforeach
                        </select><div class="form-hint">Choose the approved cash-on-hand GL account for this cashbox.</div>@error('gl_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="custodian_user_id">Cashbox custodian</label>
                        <select class="form-select @error('custodian_user_id') is-invalid @enderror" id="custodian_user_id" name="custodian_user_id"><option value="">Unassigned</option>
                            @foreach($custodians as $person)<option value="{{ $person->id }}" @selected((string)old('custodian_user_id',$record?->custodian_user_id)===(string)$person->id)>{{ $person->name }}</option>@endforeach
                        </select><div class="form-hint">Person responsible for cash custody. Can be assigned later.</div>@error('custodian_user_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label required" for="opening_balance">Opening balance</label>
                        <div class="input-group"><span class="input-group-text">Amount</span><input class="form-control @error('opening_balance') is-invalid @enderror" type="number" id="opening_balance" name="opening_balance" min="0" step="0.0001" required value="{{ old('opening_balance',$record?->opening_balance ?? '0.0000') }}" placeholder="e.g. 250000.0000"></div>
                        <div class="form-hint">Initial reference amount in the GL account currency. This does not post a journal entry.</div>@error('opening_balance')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                </div></div></div>
                <div class="d-flex justify-content-end gap-2"><a class="btn btn-outline-secondary" href="{{ $editing ? route('accounting.cashboxes.show',$record->id) : route('accounting.cashboxes.index') }}">Cancel</a><button class="btn btn-primary" type="submit">{{ $editing ? 'Save changes' : 'Create cashbox' }}</button></div>
            </div>
            <div class="col-lg-4"><div class="card"><div class="card-header"><h3 class="card-title">Before you continue</h3></div><div class="card-body text-secondary">
                <p>Make sure the cashbox belongs to the correct branch and is linked to the approved cash GL account.</p>
                <p>Opening balance is not a cash receipt or an accounting posting.</p>
                @if($editing)<p class="mb-0"><strong>Note:</strong> Once movements exist, the branch, code, GL account and opening balance cannot be changed.</p>@endif
            </div></div></div>
        </div>
    </form>
</div>
@endsection
