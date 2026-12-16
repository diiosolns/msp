@extends('layouts.app')
@section('title', 'Two-factor sign-in')
@section('content')
<div class="page-body"><div class="container-xl">
    <div class="page-header d-print-none mb-3">
        <div class="page-pretitle"><a href="{{ route('profile.show') }}">My profile</a></div>
        <h2 class="page-title">Two-factor sign-in</h2>
    </div>
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="row g-3"><div class="col-lg-8">
    @if($enabled)
        <div class="card mb-3"><div class="card-body">
            <h3 class="card-title"><span class="badge bg-success-lt me-2">On</span>Your account asks for a code at sign-in</h3>
            <p class="text-secondary">After your password, enter the 6-digit code from your authenticator app. Unused recovery codes: <strong>{{ $remaining }}</strong>.</p>
            @if($recoveryCodes)
                <div class="alert alert-warning" role="status">
                    <div class="fw-bold mb-2">Recovery codes (shown once)</div>
                    <p class="mb-2">Each code signs you in once if you lose your phone. Store them somewhere safe.</p>
                    <ul class="list-unstyled font-monospace mb-0">@foreach($recoveryCodes as $code)<li>{{ $code }}</li>@endforeach</ul>
                </div>
            @endif
            <form method="POST" action="{{ route('profile.two-factor.recovery-codes') }}" class="d-inline">@csrf
                <button class="btn btn-outline-primary">Create new recovery codes</button>
            </form>
        </div></div>
        <div class="card"><div class="card-body">
            <h3 class="card-title">Turn two-factor sign-in off</h3>
            <form method="POST" action="{{ route('profile.two-factor.destroy') }}" class="row g-2 align-items-end">@csrf @method('DELETE')
                <div class="col-sm-8">
                    <label class="form-label" for="disable-code">Current code or recovery code</label>
                    <input placeholder="6-digit code, e.g. 123456" id="disable-code" name="code" class="form-control @error('code') is-invalid @enderror" autocomplete="one-time-code"
                           @error('code') aria-invalid="true" aria-describedby="disable-code-error" @enderror>
                    @error('code')<div class="invalid-feedback" id="disable-code-error">{{ $message }}</div>@enderror
                </div>
                <div class="col-sm-4"><button class="btn btn-outline-danger w-100">Turn off</button></div>
            </form>
        </div></div>
    @elseif($pendingSecret)
        <div class="card"><div class="card-body">
            <h3 class="card-title">Finish setting up</h3>
            <ol class="mb-3">
                <li>In your authenticator app (for example Google Authenticator, Microsoft Authenticator or 2FAS), add an account by entering a key.</li>
                <li>Account: <strong>{{ $user->email }}</strong>. Key (time-based):
                    <div class="font-monospace fs-3 my-2 text-break" id="two-factor-key">{{ trim(chunk_split($pendingSecret, 4, ' ')) }}</div>
                    <details><summary class="text-secondary">Setup link for apps that accept one</summary><code class="text-break">{{ $provisioningUri }}</code></details>
                </li>
                <li>Enter the 6-digit code the app shows.</li>
            </ol>
            <form method="POST" action="{{ route('profile.two-factor.confirm') }}" class="row g-2 align-items-end">@csrf
                <div class="col-sm-8">
                    <label class="form-label" for="confirm-code">Code from the app</label>
                    <input placeholder="6-digit code, e.g. 123456" id="confirm-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7"
                           class="form-control @error('code') is-invalid @enderror" @error('code') aria-invalid="true" aria-describedby="confirm-code-error" @enderror>
                    @error('code')<div class="invalid-feedback" id="confirm-code-error">{{ $message }}</div>@enderror
                </div>
                <div class="col-sm-4"><button class="btn btn-primary w-100">Turn on</button></div>
            </form>
        </div></div>
    @else
        <div class="card"><div class="card-body">
            <h3 class="card-title"><span class="badge bg-secondary-lt me-2">Off</span>Protect your account with a second step</h3>
            <p class="text-secondary">With two-factor sign-in, someone who learns your password still cannot sign in without your phone. You will be asked for your password first.</p>
            <form method="POST" action="{{ route('profile.two-factor.store') }}">@csrf<button class="btn btn-primary">Set up two-factor sign-in</button></form>
        </div></div>
    @endif
    </div></div>
</div></div>
@endsection
