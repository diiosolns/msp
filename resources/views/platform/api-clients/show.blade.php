@extends('layouts.platform')
@section('title', 'API Client Details')
@section('content')
    @include('platform.audit-security.partials.header', ['title' => 'API Client Details', 'description' => 'Review access settings without exposing stored secret hashes.'])
    <div class="page-body"><div class="container-xl">
        @include('platform.audit-security.partials.navigation')
        @include('platform.audit-security.partials.alerts')
        @if(session('new_client_secret'))
            <div class="alert alert-warning"><strong>Copy this API secret now.</strong> It will not be displayed again.
                <div class="mt-2"><code class="user-select-all text-break">{{ session('new_client_secret') }}</code></div>
            </div>
        @endif
        @include('platform.audit-security.partials.record-detail', ['heading' => $record->name, 'fields' => [
            'Institution' => '#'.$record->tenant_id, 'Client Key' => $record->client_key, 'Secret' => 'Stored as a one-way hash; never displayed',
            'Expires At' => $record->expires_at ?? 'Never', 'Revoked At' => $record->revoked_at ?? 'Not revoked',
            'Created At' => $record->created_at,
        ]])
        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Access Restrictions</h3></div><div class="card-body row g-3">
            <div class="col-md-6"><h4>Abilities</h4><pre class="text-wrap mb-0">{{ implode("\n", $abilities) ?: 'None configured' }}</pre></div>
            <div class="col-md-6"><h4>Allowed IP Addresses</h4><pre class="text-wrap mb-0">{{ implode("\n", $allowedIps) ?: 'No restriction configured' }}</pre></div>
        </div></div>
        <div class="btn-list"><a href="{{ route('platform.api-clients.index') }}" class="btn">Back</a>
            @if(!$record->revoked_at)
                <a href="{{ route('platform.api-clients.edit', $record->id) }}" class="btn btn-outline-primary">Edit</a>
                <form method="POST" action="{{ route('platform.api-clients.revoke', $record->id) }}" onsubmit="return confirm('Permanently revoke this API client?')">@csrf<button type="submit" class="btn btn-danger">Revoke Client</button></form>
            @endif
        </div>
    </div></div>
@endsection
