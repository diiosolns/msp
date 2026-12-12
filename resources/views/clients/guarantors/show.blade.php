@extends('layouts.tenant')
@section('title', 'Guarantor Details')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Guarantors</div>
                <h2 class="page-title">Guarantor Details</h2>
                <div class="text-secondary mt-1">View guarantor information and the associated client.</div>
            </div>
            <div class="col-auto ms-auto d-print-none"><a href="{{ route('clients.guarantors.index') }}" class="btn btn-outline-secondary me-2">All Guarantors</a>@if(app(\App\Support\TenantAccess::class)->canManage('clients.guarantors.update', ($record->client?->branch_id) === null ? null : (int) $record->client->branch_id))<a href="{{ route('clients.guarantors.edit', $record->id) }}" class="btn btn-primary">Edit Guarantor</a>@endif</div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger"><strong>Please correct the following errors.</strong>
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><h3 class="card-title">{{ $record->full_name }}</h3><div class="card-actions"><span class="badge {{ $record->status === 'active' ? 'bg-success-lt text-success' : 'bg-secondary-lt text-secondary' }}">{{ ucfirst($record->status) }}</span></div></div>
            <div class="card-body">
                <div class="row g-4">
                    <div class="col-sm-6"><div class="text-secondary small">Phone</div><div class="fw-medium">{{ $record->phone }}</div></div>
                    <div class="col-sm-6"><div class="text-secondary small">Relationship</div><div>{{ $record->relationship ?: '—' }}</div></div>
                    <div class="col-sm-6"><div class="text-secondary small">Occupation</div><div>{{ $record->occupation ?: '—' }}</div></div>
                    <div class="col-sm-6"><div class="text-secondary small">Monthly Income</div><div>{{ $record->monthly_income !== null ? 'TZS '.\App\Support\Ui\Money::text($record->monthly_income, 2) : '—' }}</div></div>
                    <div class="col-sm-6"><div class="text-secondary small">Identity Reference</div><div>{{ $record->identity_hash ? 'On file (hashed)' : 'Not provided' }}</div></div>
                    <div class="col-sm-6"><div class="text-secondary small">Guarantor ID</div><div>#{{ $record->id }}</div></div>
                    <div class="col-12"><div class="text-secondary small">Address</div><div class="text-break">{{ $record->address ?: '—' }}</div></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">Associated Client</h3></div>
            <div class="card-body">
                @if($record->client)
                    @php($clientName = trim(implode(' ', array_filter([$record->client->first_name, $record->client->middle_name, $record->client->last_name]))) ?: $record->client->business_name ?: 'Unnamed client')
                    <div class="fw-semibold">{{ $clientName }}</div>
                    <div class="text-secondary">{{ $record->client->client_number }}</div>
                    @if(Route::has('clients.show'))
                        <a class="btn btn-outline-primary mt-3" href="{{ route('clients.show', $record->client_id) }}">View Client</a>
                    @endif
                @else
                    <span class="text-secondary">This guarantor is not assigned to a client.</span>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3 class="card-title">Record Information</h3></div>
            <div class="card-body">
                <div class="mb-3"><div class="text-secondary small">Created</div><div>{{ $record->created_at?->format('d M Y, H:i') ?? '—' }}</div></div>
                <div><div class="text-secondary small">Last Updated</div><div>{{ $record->updated_at?->format('d M Y, H:i') ?? '—' }}</div></div>
            </div>
        </div>
    </div>
</div>
</div></div>
@endsection
