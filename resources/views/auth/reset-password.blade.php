@extends('layouts.auth')
@section('title', 'Reset password')
@section('content')
<main class="page page-center" id="content">
  <div class="container container-tight py-4">
    <div class="text-center mb-4">
      <a href="{{ route('marketing.home') }}" class="navbar-brand navbar-brand-autodark">
        <span class="fw-bold text-primary fs-1">{{ config('app.name', 'Microfinance SaaS Platform') }}</span>
      </a>
    </div>
    <form class="card card-md" method="POST" action="{{ route('password.update') }}" autocomplete="off" novalidate>
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">
      <div class="card-body">
        <h1 class="card-title text-center mb-4">Choose a new password</h1>
      @if (session('status'))<div class="alert alert-success" role="alert">{{ session('status') }}</div>@endif
      @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        <div class="mb-3">
          <label class="form-label" for="reset-email">Email address</label>
          <input placeholder="e.g. you@institution.co.tz" type="email" name="email" value="{{ old('email', $email ?? '') }}" class="form-control @error('email') is-invalid @enderror" id="reset-email" autocomplete="email" required>
        </div>
        <div class="mb-3">
          <label class="form-label" for="reset-password">New password</label>
          <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" id="reset-password" autocomplete="new-password" required>
          <small class="form-hint">At least 8 characters with upper and lower case letters, a number and a symbol.</small>
        </div>
        <div class="mb-3">
          <label class="form-label" for="reset-password-confirmation">Confirm new password</label>
          <input type="password" name="password_confirmation" class="form-control" id="reset-password-confirmation" autocomplete="new-password" required>
        </div>
        <div class="form-footer"><button type="submit" class="btn btn-primary w-100">Reset password</button></div>
      </div>
    </form>
    <div class="text-center text-secondary mt-3"><a href="{{ route('login') }}">Back to sign in</a></div>
  </div>
</main>
@endsection
