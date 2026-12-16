@extends('layouts.auth')
@section('title', 'Forgot password')
@section('content')
<main class="page page-center" id="content">
  <div class="container container-tight py-4">
    <div class="text-center mb-4">
      <a href="{{ route('marketing.home') }}" class="navbar-brand navbar-brand-autodark">
        <span class="fw-bold text-primary fs-1">{{ config('app.name', 'Microfinance SaaS Platform') }}</span>
      </a>
    </div>
    <form class="card card-md" method="POST" action="{{ route('password.email') }}" autocomplete="off" novalidate>
      @csrf
      <div class="card-body">
        <h1 class="card-title text-center mb-4">Forgot password</h1>
      @if (session('status'))<div class="alert alert-success" role="alert">{{ session('status') }}</div>@endif
      @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        <p class="text-secondary mb-4">Enter the email address of your account and we will send you a link to reset your password.</p>
        <div class="mb-3">
          <label class="form-label" for="forgot-email">Email address</label>
          <input placeholder="e.g. you@institution.co.tz" type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" id="forgot-email" autocomplete="email" required>
        </div>
        <div class="form-footer"><button type="submit" class="btn btn-primary w-100">Send reset link</button></div>
      </div>
    </form>
    <div class="text-center text-secondary mt-3">Remembered it? <a href="{{ route('login') }}">Back to sign in</a></div>
  </div>
</main>
@endsection
