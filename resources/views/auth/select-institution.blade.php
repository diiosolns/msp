@extends('layouts.auth')
@section('title', 'Select institution')
@section('content')
<main class="page page-center" id="content">
  <div class="container container-tight py-4">
    <div class="text-center mb-4">
      <a href="{{ route('marketing.home') }}" class="navbar-brand navbar-brand-autodark">
        <span class="fw-bold text-primary fs-1">{{ config('app.name', 'Microfinance SaaS Platform') }}</span>
      </a>
    </div>
    <div class="card card-md">
      <div class="card-body">
        <h1 class="card-title text-center mb-3">Select institution</h1>
        @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        @forelse($institutions as $institution)
          <form method="POST" action="{{ route('tenant.select.store') }}" class="mb-2">
            @csrf
            <input type="hidden" name="tenant_id" value="{{ $institution->id }}">
            <button type="submit" class="btn w-100 justify-content-between {{ $current === (int) $institution->id ? 'btn-primary' : '' }}" @disabled($institution->status !== 'active')>
              <span>{{ $institution->trading_name ?: $institution->legal_name }}@if($institution->is_owner) <span class="badge bg-blue-lt ms-1">Owner</span>@endif</span>
              @if($institution->status !== 'active')<span class="badge bg-secondary-lt">{{ $institution->status === 'pending' ? 'Awaiting approval' : ucfirst($institution->status) }}</span>@endif
            </button>
          </form>
        @empty
          <p class="text-secondary text-center mb-0">No institution is associated with your account.</p>
        @endforelse
      </div>
    </div>
    <div class="text-center text-secondary mt-3">
      <form action="{{ route('logout') }}" method="POST" class="d-inline">@csrf<button type="submit" class="btn btn-link p-0 align-baseline">Sign out</button></form>
    </div>
  </div>
</main>
@endsection
