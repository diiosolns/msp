@extends('layouts.tenant')
@section('title', 'Loan Product Details')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Microfinance Management / Loans / Products</div><h2 class="page-title">{{ $record->name }}</h2><div class="text-secondary mt-1">{{ $record->code }} · {{ $record->currency_code }}</div></div>
    <div class="col-auto ms-auto d-flex gap-2"><a href="{{ route('loans.products.index') }}" class="btn btn-outline-secondary">All Products</a><a href="{{ route('loans.products.edit', $record->id) }}" class="btn btn-primary">Edit Product</a></div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="row row-cards">
        <div class="col-lg-8"><div class="card h-100"><div class="card-header"><h3 class="card-title">Product Overview</h3></div><div class="card-body"><dl class="row mb-0">
            <dt class="col-sm-4 mb-2">Code</dt><dd class="col-sm-8">{{ $record->code }}</dd>
            <dt class="col-sm-4 mb-2">Name</dt><dd class="col-sm-8">{{ $record->name }}</dd>
            <dt class="col-sm-4 mb-2">Description</dt><dd class="col-sm-8">{{ $record->description ?: '—' }}</dd>
            <dt class="col-sm-4 mb-2">Currency</dt><dd class="col-sm-8">{{ $record->currency_code }}</dd>
            <dt class="col-sm-4 mb-2">Status</dt><dd class="col-sm-8"><span class="badge {{ $record->status === 'active' ? 'bg-green-lt text-green' : 'bg-secondary-lt' }}">{{ ucfirst($record->status) }}</span></dd>
            <dt class="col-sm-4 mb-2">Effective From</dt><dd class="col-sm-8">{{ $record->effective_from?->format('d M Y') ?? '—' }}</dd>
            <dt class="col-sm-4 mb-2">Effective To</dt><dd class="col-sm-8">{{ $record->effective_to?->format('d M Y') ?? '—' }}</dd>
            <dt class="col-sm-4 mb-2">Created</dt><dd class="col-sm-8">{{ $record->created_at?->format('d M Y, H:i') ?? '—' }}</dd>
            <dt class="col-sm-4">Last Updated</dt><dd class="col-sm-8">{{ $record->updated_at?->format('d M Y, H:i') ?? '—' }}</dd>
        </dl></div></div></div>
        <div class="col-lg-4"><div class="card h-100"><div class="card-header"><h3 class="card-title">Lending Terms</h3></div><div class="card-body"><dl class="mb-0">
            <dt class="text-secondary">Principal Range ({{ $record->currency_code }})</dt><dd class="fw-semibold mb-3">{{ \App\Support\Ui\Money::text($record->min_principal, 2) }} – {{ \App\Support\Ui\Money::text($record->max_principal, 2) }}</dd>
            <dt class="text-secondary">Term Range</dt><dd class="fw-semibold mb-3">{{ $record->min_term }} – {{ $record->max_term }} {{ $record->term_unit }}</dd>
            <dt class="text-secondary">Annual Interest Rate</dt><dd class="fw-semibold mb-3">{{ \App\Support\Ui\Money::text($record->annual_interest_rate, 2) }}%</dd>
            <dt class="text-secondary">Interest Method</dt><dd class="mb-3">{{ ucwords(str_replace('_', ' ', $record->interest_method)) }}</dd>
            <dt class="text-secondary">Repayment Frequency</dt><dd class="mb-3">{{ ucfirst($record->repayment_frequency) }}</dd>
            <dt class="text-secondary">Grace Period</dt><dd class="mb-3">{{ $record->grace_period_days }} days</dd>
            <dt class="text-secondary">Penalty</dt><dd>{{ ucfirst($record->penalty_method ?: 'none') }} @if($record->penalty_method && $record->penalty_method !== 'none' && $record->penalty_rate !== null) · {{ $record->penalty_rate }}{{ $record->penalty_method === 'percentage' ? '%' : ' ' . $record->currency_code }}@endif</dd>
        </dl></div></div></div>
        <div class="col-lg-6"><div class="card h-100"><div class="card-header"><h3 class="card-title">Product Rules</h3></div><div class="card-body"><dl class="row mb-0">
            @foreach(['allow_early_repayment'=>'Early Repayment','allow_rescheduling'=>'Rescheduling','requires_guarantor'=>'Guarantor Required','requires_collateral'=>'Collateral Required'] as $field => $label)
                <dt class="col-sm-7 mb-3">{{ $label }}</dt><dd class="col-sm-5 mb-3"><span class="badge {{ $record->{$field} ? 'bg-green-lt text-green' : 'bg-secondary-lt' }}">{{ $record->{$field} ? 'Yes' : 'No' }}</span></dd>
            @endforeach
        </dl></div></div></div>
        <div class="col-lg-6"><div class="card h-100"><div class="card-header"><h3 class="card-title">GL Mapping</h3></div><div class="card-body">
            @if($record->gl_mapping)<pre class="bg-light rounded p-3 mb-0" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode($record->gl_mapping, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>@else<p class="text-secondary mb-0">No GL mapping configured.</p>@endif
        </div></div></div>
        <div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Product Fees ({{ $record->loanProductFees->count() }})</h3></div><div class="table-responsive"><table class="table table-vcenter card-table">
            <thead><tr><th>Fee Code / Name</th><th>Calculation</th><th>Charge Event</th><th>GL Account</th><th>Refundable</th><th>Status</th></tr></thead><tbody>
            @forelse($record->loanProductFees as $fee)
                <tr><td><div class="fw-semibold">{{ $fee->name }}</div><div class="text-secondary small">{{ $fee->fee_code }}</div></td>
                    <td>@if($fee->calculation_method === 'percentage'){{ \App\Support\Ui\Money::text($fee->percentage, 2) }}% @else {{ \App\Support\Ui\Money::text($fee->amount, 2) }} {{ $record->currency_code }} @endif</td>
                    <td>{{ ucfirst($fee->charge_event) }}</td>
                    <td>@if($fee->gl_account_id && $accountsById->has($fee->gl_account_id)){{ $accountsById->get($fee->gl_account_id)->account_code }} — {{ $accountsById->get($fee->gl_account_id)->account_name }}@else — @endif</td>
                    <td>{{ $fee->is_refundable ? 'Yes' : 'No' }}</td>
                    <td><span class="badge {{ $fee->active ? 'bg-green-lt text-green' : 'bg-secondary-lt' }}">{{ $fee->active ? 'Active' : 'Inactive' }}</span></td>
                </tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-4">No fees configured for this product.</td></tr>@endforelse
            </tbody>
        </table></div></div></div>
    </div>
</div></div>
@endsection
