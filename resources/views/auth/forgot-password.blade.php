@extends('layouts.auth')

@section('title', 'Verify Email Address')

@section('content')
<main class="page page-center" id="content">
    <div class="container container-tight py-4">

        <!-- Logo -->
        <div class="text-center mb-4">
            <a href="{{ route('marketing.home') }}"
               class="navbar-brand navbar-brand-autodark">
                <span class="fw-bold text-primary fs-1">
                    {{ config('app.name', 'Microfinance SaaS Platform') }}
                </span>
            </a>
        </div>

        <!-- Email Verification Card -->
        <div class="card card-md">
            <div class="card-body">

                <!-- Icon -->
                <div class="text-center mb-4">
                    <span class="avatar avatar-xl bg-primary-lt text-primary rounded-circle">
                        <svg xmlns="http://www.w3.org/2000/svg"
                             width="40" height="40"
                             viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.5"
                             stroke-linecap="round"
                             stroke-linejoin="round"
                             class="icon">
                            <path d="M3 7a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-10" />
                            <path d="M3 7l9 6l9 -6" />
                            <path d="M16 3l2 2l4 -4" />
                        </svg>
                    </span>
                </div>

                <h1 class="card-title text-center mb-3">
                    Verify Your Email Address
                </h1>

                <p class="text-secondary text-center mb-3">
                    Thank you for registering your institution.
                    Before accessing your account, please verify
                    your email address by clicking the verification
                    link we sent to:
                </p>

                <!-- Registered Email -->
                <div class="text-center mb-4">
                    <span class="badge bg-primary-lt text-primary p-2">
                        {{ auth()->user()?->email }}
                    </span>
                </div>

                <p class="text-secondary text-center mb-4">
                    If you did not receive the email, you can request
                    another verification link below.
                </p>

                <!-- Success Message -->
                @if (session('status') === 'verification-link-sent')
                    <div class="alert alert-success" role="alert">
                        A new verification link has been sent to
                        your registered email address.
                    </div>
                @elseif (session('status'))
                    <div class="alert alert-success" role="alert">
                        {{ __(session('status')) }}
                    </div>
                @endif

                <!-- Errors -->
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                <!-- Resend Verification Email -->
                <form action="{{ route('verification.send') }}"
                      method="POST">
                    @csrf

                    <div class="form-footer">
                        <button type="submit"
                                class="btn btn-primary w-100">

                            <svg xmlns="http://www.w3.org/2000/svg"
                                 width="24" height="24"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="2"
                                 stroke-linecap="round"
                                 stroke-linejoin="round"
                                 class="icon">
                                <path d="M3 7a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-10" />
                                <path d="M3 7l9 6l9 -6" />
                            </svg>

                            Resend Verification Email
                        </button>
                    </div>
                </form>

                <!-- Additional Information -->
                <div class="text-center mt-4">
                    <p class="small text-secondary mb-0">
                        Please check your inbox and spam folder.
                        The verification link may take a few moments
                        to arrive.
                    </p>
                </div>

            </div>
        </div>

        <!-- Logout -->
        <div class="text-center text-secondary mt-3">
            Signed in with the wrong account?

            <form action="{{ route('logout') }}"
                  method="POST"
                  class="d-inline">
                @csrf

                <button type="submit"
                        class="btn btn-link p-0 align-baseline">
                    Sign Out
                </button>
            </form>
        </div>

    </div>
</main>
@endsection
