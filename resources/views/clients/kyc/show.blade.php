@extends('layouts.tenant')
@section('title', 'KYC Review Details')
@section('content')
@php($client = $record->client)
@php($clientName = $client ? (trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: ($client->business_name ?: 'Unnamed client')) : 'Unavailable')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Clients / KYC Reviews</div><h2 class="page-title">KYC Review #{{ $record->id }}</h2><div class="text-secondary mt-1">{{ $clientName }} · {{ $client?->client_number ?? '—' }}</div></div><div class="col-auto ms-auto d-flex gap-2"><a href="{{ route('clients.kyc.index') }}" class="btn btn-outline-secondary">All Reviews</a></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="row g-3"><div class="col-lg-8">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="card"><div class="card-header"><h3 class="card-title">Review Details</h3></div><div class="card-body"><dl class="row mb-0">
        <dt class="col-sm-4 mb-3">Client</dt><dd class="col-sm-8 mb-3">{{ $clientName }} <span class="text-secondary">({{ $client?->client_number ?? '—' }})</span></dd>
        <dt class="col-sm-4 mb-3">Review Type</dt><dd class="col-sm-8 mb-3">{{ ucwords(str_replace('_', ' ', $record->review_type)) }}</dd>
        <dt class="col-sm-4 mb-3">Decision</dt><dd class="col-sm-8 mb-3"><span class="badge {{ $record->decision === 'approved' ? 'bg-success-lt text-success' : ($record->decision === 'rejected' ? 'bg-danger-lt text-danger' : 'bg-yellow-lt text-yellow') }}">{{ ucwords(str_replace('_', ' ', $record->decision)) }}</span></dd>
        <dt class="col-sm-4 mb-3">Risk Score</dt><dd class="col-sm-8 mb-3">{{ $record->risk_score !== null ? \App\Support\Ui\Money::text($record->risk_score, 2) : 'Not assessed' }}</dd>
        <dt class="col-sm-4 mb-3">Reviewed By (User ID)</dt><dd class="col-sm-8 mb-3">{{ $record->reviewed_by }}</dd>
        <dt class="col-sm-4 mb-3">Reviewed At</dt><dd class="col-sm-8 mb-3">{{ $record->reviewed_at?->format('d M Y, H:i') ?? '—' }}</dd>
        <dt class="col-sm-4 mb-3">Next Review</dt><dd class="col-sm-8 mb-3">{{ $record->next_review_at?->format('d M Y') ?? 'Not scheduled' }}</dd>
        <dt class="col-sm-4 mb-3">Created</dt><dd class="col-sm-8 mb-3">{{ $record->created_at?->format('d M Y, H:i') ?? '—' }}</dd>
        <dt class="col-sm-4 mb-3">Last Updated</dt><dd class="col-sm-8 mb-3">{{ $record->updated_at?->format('d M Y, H:i') ?? '—' }}</dd>
    </dl></div></div>
    <div class="card mt-3"><div class="card-header"><h3 class="card-title">Findings</h3></div><div class="card-body"><div style="white-space: pre-wrap">{{ $record->findings ?: 'No findings recorded.' }}</div></div></div>
</div><div class="col-lg-4"><div class="card"><div class="card-header"><h3 class="card-title">KYC Record</h3></div><div class="card-body"><p class="text-secondary mb-2">KYC decisions are immutable. The current client KYC status is updated atomically with each decision.</p><div class="text-secondary small">Client KYC status: <strong>{{ $client?->kyc_status ?? '—' }}</strong></div></div></div></div></div></div></div>
@endsection
