@extends('layouts.auth')
@section('title', 'Confirm password')
@section('content')
<main class="page page-center" id="content">
  <div class="container container-tight py-4">
    <div class="text-center mb-4">
      <a href="{{ route('marketing.home') }}" class="navbar-brand navbar-brand-autodark">
        <span class="fw-bold text-primary fs-1">{{ config('app.name', 'Microfinance SaaS Platform') }}</span>
      </a>
    </div>
    <form class="card card-md" method="POST" action="{{ route('password.confirm.store') }}" autocomplete="off" novalidate>
      @csrf
      <div class="card-body">
        <h1 class="card-title text-center mb-4">Confirm your password</h1>
      @if (session('status'))<div class="alert alert-success" role="alert">{{ session('status') }}</div>@endif
      @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        <p class="text-secondary mb-4">This is a protected area. Confirm your password to continue.</p>
        <div class="mb-3">
          <label class="form-label" for="confirm-password">Password</label>
          <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" id="confirm-password" autocomplete="current-password" required>
        </div>
        <div class="form-footer"><button type="submit" class="btn btn-primary w-100">Confirm</button></div>
      </div>
    </form>
  </div>
</main>
@endsection
