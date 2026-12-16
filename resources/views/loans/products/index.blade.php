@extends('layouts.tenant')
@section('title', 'Loan Products')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Microfinance Management / Loans</div><h2 class="page-title">Loan Products</h2><div class="text-secondary mt-1">Configure lending terms, rates, requirements and product fees.</div></div>
    <div class="col-auto ms-auto"><a href="{{ route('loans.products.create') }}" class="btn btn-primary">+ New Loan Product</a></div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('loans.products.index') }}" class="row g-2 align-items-end">
        <div class="col-md-5"><label class="form-label" for="search">Search</label><input id="search" type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Product code, name or description"></div>
        <div class="col-md-2"><label class="form-label" for="status">Status</label><select id="status" name="status" class="form-select"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" for="currency_code">Currency</label><x-ui.select name="currency_code" id="currency_code" :options="\App\Support\FormOptions::currencyOptions(request('currency_code'), app(\App\Support\TenantAccess::class)->id())" :value="request('currency_code')" searchable placeholder="Any currency" /></div>
        <div class="col-md-2"><button type="submit" class="btn btn-primary w-100">Filter</button></div>
        <div class="col-md-1"><a href="{{ route('loans.products.index') }}" class="btn btn-outline-secondary w-100">Reset</a></div>
    </form></div></div>
    <div class="card"><div class="table-responsive"><table class="table table-vcenter card-table table-hover">
        <thead><tr><th>Code / Product</th><th>Currency</th><th>Principal Range</th><th>Term Range</th><th>Interest</th><th>Fees</th><th>Status</th><th class="w-1">Actions</th></tr></thead>
        <tbody>
        @forelse($records as $record)
            <tr>
                <td><div class="fw-semibold"><a href="{{ route('loans.products.show', $record->id) }}">{{ $record->name }}</a></div><div class="text-secondary small">{{ $record->code }}</div></td>
                <td>{{ $record->currency_code }}</td>
                <td class="text-nowrap">{{ \App\Support\Ui\Money::text($record->min_principal, 2) }} – {{ \App\Support\Ui\Money::text($record->max_principal, 2) }}</td>
                <td>{{ $record->min_term }}–{{ $record->max_term }} {{ $record->term_unit }}</td>
                <td>{{ \App\Support\Ui\Money::text($record->annual_interest_rate, 2) }}% <span class="text-secondary small">({{ str_replace('_', ' ', $record->interest_method) }})</span></td>
                <td>{{ $record->loan_product_fees_count }}</td>
                <td><span class="badge {{ $record->status === 'active' ? 'bg-green-lt text-green' : ($record->status === 'draft' ? 'bg-yellow-lt text-yellow' : 'bg-secondary-lt') }}">{{ ucfirst($record->status) }}</span></td>
                <td class="text-nowrap"><a href="{{ route('loans.products.show', $record->id) }}" class="btn btn-sm btn-outline-primary">View</a> <a href="{{ route('loans.products.edit', $record->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-secondary py-5">No loan products found. <a href="{{ route('loans.products.create') }}">Create your first product</a>.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($records->hasPages())<div class="card-footer d-flex align-items-center justify-content-between flex-wrap gap-2"><span class="text-secondary">Showing {{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }}</span>{{ $records->links() }}</div>@endif
    </div>
</div></div>
@endsection
