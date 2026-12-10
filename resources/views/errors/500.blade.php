@extends('layouts.guest')

@section('title', '500 - Internal Server Error')

@section('content')
    @php
        $user = auth()->user();

        $dashboardRoute = $user?->is_platform_admin
            ? 'platform.dashboard'
            : 'tenant.dashboard';

        $redirectUrl = $user && Route::has($dashboardRoute)
            ? route($dashboardRoute)
            : route('login');
            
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
            <div class="empty-header">500</div>

            <p class="empty-title">Internal Server Error</p>

            <p class="empty-subtitle text-secondary">
                Something went wrong while processing your request.
                Please try again later. If the problem persists,
                contact the system administrator.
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

            <div class="empty-action">
                <a href="{{ $redirectUrl }}" class="btn btn-primary">
                    {{ $user ? 'Return to Dashboard' : 'Return to Login' }}
                </a>
            </div>
        </div>
    </div>
@endsection