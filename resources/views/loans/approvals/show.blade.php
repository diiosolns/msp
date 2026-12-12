@extends('layouts.tenant')
@section('title', 'Loan Approval Decision')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Loans / Approval Management</div><h2 class="page-title">Approval Decision #{{ $record->id }}</h2><div class="text-secondary mt-1">{{ $record->application?->application_number ?? '—' }}</div></div>
    <div class="col-auto ms-auto d-flex gap-2"><a href="{{ route('loans.approvals.index') }}" class="btn btn-outline-secondary">Approval Queue</a>@if(Route::has('loans.approvals.history'))<a href="{{ route('loans.approvals.history') }}" class="btn btn-outline-primary">History</a>@endif</div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="row row-cards">
        <div class="col-lg-7"><div class="card"><div class="card-header"><h3 class="card-title">Decision Details</h3><div class="card-actions"><span class="badge {{ $record->decision === 'approved' ? 'bg-green-lt' : ($record->decision === 'rejected' ? 'bg-red-lt' : 'bg-yellow-lt') }}">{{ ucfirst($record->decision) }}</span></div></div>
            <div class="card-body"><dl class="row mb-0">
                <dt class="col-sm-5 text-secondary mb-3">Approval Level</dt><dd class="col-sm-7 mb-3">{{ $record->approval_level }}</dd>
                <dt class="col-sm-5 text-secondary mb-3">Approver</dt><dd class="col-sm-7 mb-3">{{ $record->approverUser?->name ?? '—' }}</dd>
                <dt class="col-sm-5 text-secondary mb-3">Approved Amount</dt><dd class="col-sm-7 mb-3">{{ $record->approved_amount === null ? '—' : (($record->application?->loanProduct?->currency_code ?? '') . ' ' . \App\Support\Ui\Money::text($record->approved_amount, 2)) }}</dd>
                <dt class="col-sm-5 text-secondary mb-3">Decided At</dt><dd class="col-sm-7 mb-3">{{ $record->decided_at?->format('d M Y H:i') ?? '—' }}</dd>
                <dt class="col-sm-5 text-secondary mb-3">Notes</dt><dd class="col-sm-7 mb-3">{!! nl2br(e($record->notes ?: '—')) !!}</dd>
            </dl></div>
        </div></div>
        <div class="col-lg-5"><div class="card"><div class="card-header"><h3 class="card-title">Loan Application</h3></div><div class="card-body"><dl class="row mb-0">
            <dt class="col-sm-5 text-secondary mb-3">Application</dt><dd class="col-sm-7 mb-3"><a href="{{ route('loans.applications.show', $record->application_id) }}">{{ $record->application?->application_number }}</a></dd>
            <dt class="col-sm-5 text-secondary mb-3">Client</dt><dd class="col-sm-7 mb-3">{{ $record->application?->client?->business_name ?: trim(($record->application?->client?->first_name ?? '') . ' ' . ($record->application?->client?->last_name ?? '')) }}</dd>
            <dt class="col-sm-5 text-secondary mb-3">Branch</dt><dd class="col-sm-7 mb-3">{{ $record->application?->branch?->name ?? '—' }}</dd>
            <dt class="col-sm-5 text-secondary mb-3">Product</dt><dd class="col-sm-7 mb-3">{{ $record->application?->loanProduct?->name ?? '—' }}</dd>
            <dt class="col-sm-5 text-secondary mb-3">Requested</dt><dd class="col-sm-7 mb-3">{{ $record->application?->loanProduct?->currency_code ?? '' }} {{ \App\Support\Ui\Money::text($record->application?->requested_amount ?? 0, 2) }}</dd>
            <dt class="col-sm-5 text-secondary mb-3">Current Status</dt><dd class="col-sm-7 mb-3"><span class="badge bg-azure-lt">{{ ucwords(str_replace('_', ' ', $record->application?->status ?? 'unknown')) }}</span></dd>
        </dl></div></div></div>
        <div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Application Decision Timeline</h3></div>
            <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Level</th><th>Decision</th><th>Approver</th><th>Amount</th><th>Decided At</th></tr></thead><tbody>
                @forelse($timeline as $item)<tr class="{{ $item->id === $record->id ? 'table-active' : '' }}"><td>{{ $item->approval_level }}</td><td>{{ ucfirst($item->decision) }}</td><td>{{ $item->approverUser?->name ?? '—' }}</td><td>{{ $item->approved_amount === null ? '—' : \App\Support\Ui\Money::text($item->approved_amount, 2) }}</td><td>{{ $item->decided_at?->format('d M Y H:i') ?? '—' }}</td></tr>
                @empty<tr><td colspan="5" class="text-secondary text-center py-4">No decisions recorded.</td></tr>@endforelse
            </tbody></table></div></div></div>
    </div>
</div></div>
@endsection
