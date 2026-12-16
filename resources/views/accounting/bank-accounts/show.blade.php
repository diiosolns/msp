@extends('layouts.tenant')
@section('title','Bank Account Details')
@section('content')
<div class="container-xl py-3">
    <div class="d-flex align-items-center justify-content-between mb-3"><div><h2 class="page-title">{{ $record->account_name }}</h2><div class="text-secondary">{{ $record->bank_name }}</div></div><div class="d-flex gap-2">@if(app(\App\Support\TenantAccess::class)->canManage('accounting.bank_accounts.update'))<a class="btn btn-primary" href="{{ route('accounting.bank-accounts.edit',$record->id) }}"><i class="ti ti-edit me-1"></i> Edit</a>@endif<a class="btn btn-outline-secondary" href="{{ route('accounting.bank-accounts.index') }}">Back to accounts</a></div></div>
    @include('accounting.partials.banking-alerts')
    <div class="row row-cards">
        <div class="col-lg-8"><div class="card"><div class="card-header"><h3 class="card-title">Bank account information</h3></div>
            <div class="card-body"><dl class="row mb-0">
                <dt class="col-sm-4">Account number</dt><dd class="col-sm-8">{{ $record->masked_account_number }}</dd>
                <dt class="col-sm-4">Bank</dt><dd class="col-sm-8">{{ $record->bank_name }}</dd>
                <dt class="col-sm-4">Branch</dt><dd class="col-sm-8">{{ $record->branch?->name ?? '—' }}</dd>
                <dt class="col-sm-4">Currency</dt><dd class="col-sm-8">{{ $record->currency_code }}</dd>
                <dt class="col-sm-4">GL account</dt><dd class="col-sm-8">{{ $record->glAccount?->account_code }} — {{ $record->glAccount?->account_name }}</dd>
                <dt class="col-sm-4">Status</dt><dd class="col-sm-8">{{ ucfirst($record->status) }}</dd>
                <dt class="col-sm-4">Registered</dt><dd class="col-sm-8">{{ $record->created_at?->format('d M Y H:i') ?? '—' }}</dd>
            </dl></div>
        </div></div>
        <div class="col-lg-4"><div class="alert alert-info">Full bank account numbers are intentionally hidden. Only masked details are displayed.</div></div>
        <div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Recent reconciliations</h3></div>
            <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Period</th><th>Difference</th><th>Status</th><th></th></tr></thead><tbody>
                @forelse($reconciliations as $recon)<tr><td>{{ $recon->period_start?->format('d M Y') }} – {{ $recon->period_end?->format('d M Y') }}</td><td class="text-end">{{ \App\Support\Ui\Money::text($recon->difference, 4) }}</td><td>{{ ucfirst($recon->status) }}</td><td class="text-end"><a href="{{ route('accounting.bank-reconciliations.show',$recon->id) }}" class="btn btn-sm btn-outline-primary">View</a></td></tr>
                @empty<tr><td colspan="4" class="text-center text-secondary">No reconciliations recorded.</td></tr>@endforelse
            </tbody></table></div></div></div>
    </div>
</div>
@endsection
