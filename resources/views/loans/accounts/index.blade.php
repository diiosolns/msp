@extends('layouts.tenant')
@section('title', 'Loan Accounts')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Loans / Portfolio Management</div>
                <h2 class="page-title">Loan Accounts</h2>
                <div class="text-secondary mt-1">Monitor disbursement status, balances, repayments and arrears.</div>
            </div>
            <div class="col-auto ms-auto d-print-none">
                @if(Route::has('loans.applications.index'))
                    <a class="btn btn-outline-primary" href="{{ route('loans.applications.index') }}">
                        <i class="ti ti-file-description me-1"></i> Loan Applications
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        @if(session('success'))<div class="alert alert-success" role="alert">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif

        <div class="row row-cards mb-3">
            <div class="col-sm-6 col-lg-4">
                <div class="card"><div class="card-body">
                    <div class="text-secondary mb-1">Accounts matching filters</div>
                    <div class="h1 mb-0">{{ number_format($summary['count']) }}</div>
                </div></div>
            </div>
            <div class="col-sm-6 col-lg-4">
                <div class="card"><div class="card-body">
                    <div class="text-secondary mb-1">Accounts in arrears</div>
                    <div class="h1 mb-0 text-danger">{{ number_format($summary['overdue_count']) }}</div>
                </div></div>
            </div>
            <div class="col-sm-12 col-lg-4">
                <div class="card"><div class="card-body">
                    <div class="text-secondary mb-1">Principal outstanding (by currency)</div>
                    @forelse($summary['outstanding_by_currency'] as $balance)
                        <div class="h3 mb-1">{{ $balance->currency_code }} {{ \App\Support\Ui\Money::text($balance->outstanding, 2) }}</div>
                    @empty
                        <div class="h3 mb-0">—</div>
                    @endforelse
                </div></div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('loans.accounts.index') }}" class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="loan-search">Search</label>
                        <input id="loan-search" type="search" name="search" class="form-control"
                               value="{{ request('search') }}" maxlength="150"
                               placeholder="Loan no., application no., client">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="loan-status">Status</label>
                        <select id="loan-status" name="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach($statuses as $status)
                                <option value="{{ $status }}" @selected(request('status') === $status)>
                                    {{ ucwords(str_replace('_', ' ', $status)) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="loan-branch">Branch</label>
                        <select id="loan-branch" name="branch_id" class="form-select">
                            <option value="">All branches</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string)request('branch_id') === (string)$branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="loan-product">Product</label>
                        <select id="loan-product" name="loan_product_id" class="form-select">
                            <option value="">All products</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" @selected((string)request('loan_product_id') === (string)$product->id)>{{ $product->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button class="btn btn-primary flex-fill" type="submit"><i class="ti ti-filter me-1"></i>Filter</button>
                        <a href="{{ route('loans.accounts.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                    <div class="col-12">
                        <label class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="overdue_only" value="1" @checked(request('overdue_only') === '1')>
                            <span class="form-check-label">Show accounts with days past due only</span>
                        </label>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Loan Account Register</h3>
                <div class="card-actions text-secondary">{{ number_format($records->total()) }} record(s)</div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter table-hover card-table">
                    <thead><tr>
                        <th>Loan Number</th><th>Client</th><th>Product / Branch</th>
                        <th class="text-end">Principal</th><th class="text-end">Outstanding</th>
                        <th class="text-center">DPD</th><th>Status</th><th>Disbursed</th><th class="text-end">Action</th>
                    </tr></thead>
                    <tbody>
                        @forelse($records as $record)
                            @php
                                $clientName = $record->client?->business_name ?: trim(($record->client?->first_name ?? '') . ' ' . ($record->client?->last_name ?? ''));
                                $statusClass = match($record->status) {
                                    'active' => 'bg-green-lt', 'closed' => 'bg-blue-lt',
                                    'in_arrears', 'overdue' => 'bg-orange-lt',
                                    'written_off', 'cancelled' => 'bg-red-lt',
                                    default => 'bg-secondary-lt'
                                };
                            @endphp
                            <tr>
                                <td><a class="fw-semibold" href="{{ route('loans.accounts.show', $record->id) }}">{{ $record->loan_number }}</a></td>
                                <td>{{ $clientName ?: '—' }}<div class="text-secondary small">{{ $record->client?->client_number ?? '—' }}</div></td>
                                <td>{{ $record->loanProduct?->name ?? '—' }}<div class="text-secondary small">{{ $record->branch?->name ?? '—' }}</div></td>
                                <td class="text-end text-nowrap">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->principal_amount, 2) }}</td>
                                <td class="text-end text-nowrap">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->principal_outstanding, 2) }}</td>
                                <td class="text-center"><span class="{{ $record->days_past_due > 0 ? 'text-danger fw-bold' : 'text-secondary' }}">{{ $record->days_past_due }}</span></td>
                                <td><span class="badge {{ $statusClass }}">{{ ucwords(str_replace('_', ' ', $record->status)) }}</span></td>
                                <td class="text-nowrap text-secondary">{{ $record->disbursed_at?->format('d M Y') ?? '—' }}</td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('loans.accounts.show', $record->id) }}">View</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-secondary py-5">
                                <i class="ti ti-building-bank fs-1 d-block mb-2"></i>
                                No loan accounts match your filters.
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="text-secondary small">Showing {{ $records->count() }} of {{ $records->total() }}</span>
                {{ $records->links() }}
            </div>
        </div>
    </div>
</div>
@endsection
