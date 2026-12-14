
@extends('layouts.guest')

@section('title', '404 - Page Not Found')

@section('content')
    @php

        // Retrieve the error message passed by Laravel middleware.
        $errorMessage = isset($exception)
            ? trim($exception->getMessage())
            : '';

        // Hide generic HTTP exception messages.
        $showError = filled($errorMessage)
            && !in_array(strtolower($errorMessage), [
                'not found',
                '404 not found',
                'http 404',
            ]);
    @endphp

    <div class="container-tight py-5 text-center">
        <div class="empty">

            <!-- Error Code -->
            <div class="empty-header">404</div>

            <!-- Error Title -->
            <p class="empty-title">Page Not Found</p>

            <!-- Default Description -->
            <p class="empty-subtitle text-secondary">
                The page you are looking for does not exist,
                has been moved, or is no longer available.
            </p>

            <!-- Middleware Error Message -->
            @if ($showError)
                <div class="alert alert-warning text-start mt-4 mb-4"
                     role="alert">

                    <div class="d-flex align-items-start">

                        <div class="me-3">
                            <svg xmlns="http://www.w3.org/2000/svg"
                                 width="24" height="24"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="2"
                                 stroke-linecap="round"
                                 stroke-linejoin="round"
                                 class="icon text-warning">
                                <path d="M12 9v4" />
                                <path d="M12 17h.01" />
                                <path d="M10.29 3.86l-8.47 14.14a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71 -3l-8.47 -14.14a2 2 0 0 0 -3.42 0z" />
                            </svg>
                        </div>

                        <div>
                            <h4 class="alert-title mb-1">
                                Error Details
                            </h4>

                            <div class="text-secondary">
                                {{ $errorMessage }}
                            </div>
                        </div>

                    </div>
                </div>
            @endif

            <!-- Navigation Action -->
            @include('errors.partials.actions')

        </div>
    </div>
@endsection
