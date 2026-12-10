@extends('layouts.auth')
@section('title', 'Verify email')
@section('content')
<main class="page page-center" id="content">
      <div class="container container-tight py-4">
        <div class="text-center mb-4">
          <!-- BEGIN NAVBAR LOGO -->
          <div class="text-center mb-4">
              <a href="{{ route('marketing.home') }}" class="navbar-brand navbar-brand-autodark">
                  <span class="fw-bold text-primary fs-1">{{ config('app.name', 'Microfinance SaaS Platform') }}</span>
              </a>
          </div>
          <!-- END NAVBAR LOGO -->
        </div>

        <form class="card card-md" method="POST" action="{{ $formAction ?? '#' }}" enctype="multipart/form-data">
          @csrf
          @if(!empty($formMethod) && strtoupper($formMethod) !== 'POST') @method($formMethod) @endif
          <div class="card-body">
            <h1 class="card-title text-center mb-4">Verify Email Address</h1>

            <p class="text-secondary mb-4">Enter your email address and your will receive verification code.</p>

            <div class="mb-3">
              <label class="form-label" for="forgot-email"> Email address </label>

              <input type="email" name="email"  class="form-control" placeholder="Enter email" id="forgot-email" autocomplete="email" required />
            </div>
            <div class="form-footer">
              <button type="submit" class="btn btn-primary w-100">
                <!-- Download SVG icon from http://tabler.io/icons/icon/mail -->
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="icon">
                  <path d="M3 7a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-10" />
                  <path d="M3 7l9 6l9 -6" /></svg
                >Send Verification Code
              </button>
            </div>
          </div>
        </form>
        <div class="text-center text-secondary mt-3">Verify later, <a href="{{ route('login') }}">send me back</a> to the sign in screen.</div>
      </div>
    </main>
@endsection