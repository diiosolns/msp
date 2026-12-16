@extends('layouts.auth')
@section('title', 'Two-factor sign-in')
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
        <h1 class="card-title text-center mb-2">Two-factor sign-in</h1>
        <p class="text-secondary text-center mb-4">Enter the 6-digit code shown in your authenticator app.</p>
        <form method="POST" action="{{ route('two-factor.challenge.store') }}" autocomplete="off" novalidate>
          @csrf
          <div class="mb-3">
            <label class="form-label" for="two-factor-code">Authentication code</label>
            <input placeholder="6-digit code, e.g. 123456" id="two-factor-code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="7"
                   autocomplete="one-time-code" autofocus
                   class="form-control @error('code') is-invalid @enderror"
                   @error('code') aria-invalid="true" aria-describedby="two-factor-code-error" @enderror>
            @error('code')<div class="invalid-feedback" id="two-factor-code-error">{{ $message }}</div>@enderror
          </div>
          <details class="mb-3" @if($errors->has('recovery_code')) open @endif>
            <summary class="text-secondary">Lost your phone? Use a recovery code</summary>
            <label class="form-label mt-2" for="two-factor-recovery">Recovery code</label>
            <input placeholder="e.g. ABCD-EFGH" id="two-factor-recovery" name="recovery_code" type="text" autocomplete="off" maxlength="20"
                   class="form-control @error('recovery_code') is-invalid @enderror"
                   @error('recovery_code') aria-invalid="true" aria-describedby="two-factor-recovery-error" @enderror>
            @error('recovery_code')<div class="invalid-feedback" id="two-factor-recovery-error">{{ $message }}</div>@enderror
          </details>
          <button type="submit" class="btn btn-primary w-100">Sign in</button>
        </form>
      </div>
    </div>
    <div class="text-center text-secondary mt-3"><a href="{{ route('login') }}">Start again</a></div>
  </div>
</main>
@endsection
