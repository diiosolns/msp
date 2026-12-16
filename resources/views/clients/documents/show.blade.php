@extends('layouts.tenant')
@section('title', 'Client Document Details')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Clients / Documents</div><h2 class="page-title">Document #{{ $record->id }}</h2><div class="text-secondary mt-1">{{ \App\Support\FormOptions::documentTypeLabel($record->document_type) }}</div></div>
    <div class="col-auto ms-auto d-flex gap-2">
        <a class="btn btn-outline-secondary" href="{{ route('clients.documents.index') }}">Back</a>
        @if(app(\App\Support\TenantAccess::class)->canManage('clients.documents.update', ($record->client?->branch_id) === null ? null : (int) $record->client->branch_id))<a class="btn btn-primary" href="{{ route('clients.documents.edit', $record->id) }}">Edit Document</a>@endif
    </div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <div class="row row-cards">
        <div class="col-lg-8"><div class="card">
            <div class="card-header"><h3 class="card-title">Document Details</h3></div>
            <div class="card-body"><dl class="row mb-0">
                <dt class="col-sm-4 text-secondary mb-3">Document Type</dt><dd class="col-sm-8 mb-3">{{ \App\Support\FormOptions::documentTypeLabel($record->document_type) }}</dd>
                <dt class="col-sm-4 text-secondary mb-3">Document Number</dt><dd class="col-sm-8 mb-3">{{ $record->document_number_encrypted ? 'Stored securely (encrypted)' : 'Not provided' }}</dd>
                <dt class="col-sm-4 text-secondary mb-3">Issue Date</dt><dd class="col-sm-8 mb-3">{{ $record->issued_at?->format('d M Y') ?? '—' }}</dd>
                <dt class="col-sm-4 text-secondary mb-3">Expiry Date</dt><dd class="col-sm-8 mb-3">{{ $record->expires_at?->format('d M Y') ?? '—' }}</dd>
                <dt class="col-sm-4 text-secondary mb-3">Status</dt><dd class="col-sm-8 mb-3"><span class="badge {{ $record->status === 'verified' ? 'bg-success-lt text-success' : ($record->status === 'pending' ? 'bg-yellow-lt text-yellow' : ($record->status === 'rejected' ? 'bg-danger-lt text-danger' : 'bg-secondary-lt text-secondary')) }}">{{ ucfirst($record->status) }}</span></dd>
                <dt class="col-sm-4 text-secondary mb-3">Verified By</dt><dd class="col-sm-8 mb-3">{{ $record->verified_by ? ('User #' . $record->verified_by) : 'Not verified' }}</dd>
                <dt class="col-sm-4 text-secondary mb-3">Verified At</dt><dd class="col-sm-8 mb-3">{{ $record->verified_at?->format('d M Y, H:i') ?? '—' }}</dd>
                <dt class="col-sm-4 text-secondary mb-3">Uploaded On</dt><dd class="col-sm-8 mb-3">{{ $record->created_at?->format('d M Y, H:i') ?? '—' }}</dd>
                <dt class="col-sm-4 text-secondary mb-0">Last Updated</dt><dd class="col-sm-8 mb-0">{{ $record->updated_at?->format('d M Y, H:i') ?? '—' }}</dd>
            </dl></div>
        </div></div>
        <div class="col-lg-4">
            <div class="card mb-3"><div class="card-header"><h3 class="card-title">Associated Client</h3></div><div class="card-body">
                @if($record->client)
                    @php($client = $record->client)
                    @php($clientName = trim(implode(' ', array_filter([$client->first_name, $client->middle_name, $client->last_name]))) ?: ($client->business_name ?: 'Unnamed client'))
                    <div class="fw-semibold">{{ $clientName }}</div>
                    <div class="text-secondary">{{ $client->client_number }}</div>
                @else
                    <div class="text-secondary">Client details are unavailable.</div>
                @endif
            </div></div>
            <div class="card"><div class="card-header"><h3 class="card-title">Secure File</h3></div><div class="card-body">
                <dl class="row mb-3">
                    <dt class="col-5 text-secondary">MIME Type</dt><dd class="col-7">{{ $record->mime_type ?? '—' }}</dd>
                    <dt class="col-5 text-secondary">File Size</dt><dd class="col-7">{{ $record->file_size !== null ? number_format($record->file_size / 1024, 1) . ' KB' : '—' }}</dd>
                </dl>
                @if($record->storage_path)
                    <a class="btn btn-outline-primary w-100" href="{{ route('clients.documents.show', ['document' => $record->id, 'download' => '1']) }}">Download Document</a>
                    <small class="form-hint mt-2">File is delivered through an authorized controller action.</small>
                @else
                    <div class="text-secondary">No document file recorded.</div>
                @endif
            </div></div>
        </div>
    </div>
</div></div>
@endsection
