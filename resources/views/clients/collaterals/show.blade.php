@extends('layouts.tenant')
@section('title', 'Collateral Details')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Collaterals</div>
                <h2 class="page-title">Collateral #{{ $record->id }}</h2>
                <div class="text-secondary mt-1">{{ $record->collateral_type }}</div>
            </div>
            <div class="col-auto ms-auto d-flex gap-2">
                <a href="{{ route('clients.collaterals.index') }}" class="btn btn-outline-secondary">Back</a>
                @if(app(\App\Support\TenantAccess::class)->canManage('clients.collaterals.update', ($record->client?->branch_id) === null ? null : (int) $record->client->branch_id))<a href="{{ route('clients.collaterals.edit', $record->id) }}" class="btn btn-primary">Edit Collateral</a>@endif
            </div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Collateral Details</h3></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4 text-secondary mb-3">Collateral Type</dt><dd class="col-sm-8 mb-3">{{ $record->collateral_type }}</dd>
                        <dt class="col-sm-4 text-secondary mb-3">Description</dt><dd class="col-sm-8 mb-3" style="white-space:pre-wrap">{{ $record->description }}</dd>
                        <dt class="col-sm-4 text-secondary mb-3">Estimated Value</dt><dd class="col-sm-8 mb-3 fw-semibold">{{ $record->currency_code }} {{ \App\Support\Ui\Money::text($record->estimated_value, 2) }}</dd>
                        <dt class="col-sm-4 text-secondary mb-3">Valuation Date</dt><dd class="col-sm-8 mb-3">{{ $record->valuation_date?->format('d M Y') ?? '—' }}</dd>
                        <dt class="col-sm-4 text-secondary mb-3">Status</dt><dd class="col-sm-8 mb-3"><span class="badge {{ $record->status === 'active' ? 'bg-success-lt text-success' : ($record->status === 'released' ? 'bg-blue-lt text-blue' : 'bg-secondary-lt text-secondary') }}">{{ ucfirst($record->status) }}</span></dd>
                        <dt class="col-sm-4 text-secondary mb-3">Registered On</dt><dd class="col-sm-8 mb-3">{{ $record->created_at?->format('d M Y, H:i') ?? '—' }}</dd>
                        <dt class="col-sm-4 text-secondary mb-0">Last Updated</dt><dd class="col-sm-8 mb-0">{{ $record->updated_at?->format('d M Y, H:i') ?? '—' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Associated Client</h3></div>
                <div class="card-body">
                    @if($record->client)
                        @php($clientName = trim(implode(' ', array_filter([$record->client->first_name, $record->client->middle_name, $record->client->last_name]))) ?: ($record->client->business_name ?: 'Unnamed client'))
                        <div class="fw-semibold">{{ $clientName }}</div>
                        <div class="text-secondary">{{ $record->client->client_number }}</div>
                    @else
                        <div class="text-secondary">Client information is unavailable.</div>
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h3 class="card-title">Ownership Document</h3></div>
                <div class="card-body">
                    @if($record->ownership_document_path)
                        <div class="mb-3 text-secondary">Document uploaded. Access is restricted to authorized users.</div>
                        <a href="{{ route('clients.collaterals.show', ['collateral' => $record->id, 'download' => 'ownership']) }}" class="btn btn-outline-primary w-100">Download Document</a>
                    @else
                        <div class="text-secondary">No ownership document uploaded.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div></div>
@endsection
