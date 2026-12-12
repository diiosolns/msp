@extends('layouts.app')
@section('title', $mode === 'platform' ? 'Institution Setup' : 'Setup Guide')
@section('content')
<div class="page-body"><div class="container-xl">
<div class="page-header mb-3"><div class="row align-items-center"><div class="col">
    <h2 class="page-title">{{ $mode === 'platform' ? 'Institution setup: '.$tenant->legal_name : 'Setup guide' }}</h2>
    <div class="text-secondary">
        @if($mode === 'platform')
            Follow these steps to bring {{ $tenant->legal_name }} from registration to its first client. Steps marked "Done by the platform" open the platform screen; the rest are done by the institution's owner.
        @else
            Follow these steps to get {{ $tenant->legal_name }} ready for its first client. Each step is ticked automatically once its records exist.
        @endif
    </div>
</div>
@if($mode === 'platform')<div class="col-auto"><a class="btn" href="{{ route('platform.tenants.show', $tenant->id) }}">Institution details</a></div>@endif
</div></div>
@include('setup.partials.checklist')
</div></div>
@endsection
