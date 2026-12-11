@extends('layouts.auth')
@section('title', 'Two-factor authentication')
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
        <h1 class="card-title text-center mb-3">Two-factor authentication</h1>
        <p class="text-secondary text-center mb-0">Two-factor authentication is not enabled for this installation. Your account is protected by your password, login throttling and session controls.</p>
      </div>
    </div>
    <div class="text-center text-secondary mt-3"><a href="{{ route('profile.show') }}">Back to your profile</a></div>
  </div>
</main>
@endsection
