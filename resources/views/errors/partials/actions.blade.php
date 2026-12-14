{{--
    Shared actions for the error pages. A signed-in user can always sign out from here: an error such as 403 on the
    dashboard itself would otherwise leave no way back to the sign-in page, because /login sends a signed-in user
    to the dashboard again.
--}}
@php
    $actionUser = auth()->user();
    $actionDashboard = $actionUser?->is_platform_admin ? 'platform.dashboard' : 'tenant.dashboard';
@endphp

<div class="empty-action d-flex flex-wrap justify-content-center gap-2">
    @if ($actionUser)
        @if (Route::has($actionDashboard))
            <a href="{{ route($actionDashboard) }}" class="btn btn-primary">Return to Dashboard</a>
        @endif
        <form method="POST" action="{{ route('logout') }}" class="m-0" data-msp-error-logout>
            @csrf
            <button type="submit" class="btn btn-outline-danger">Sign out</button>
        </form>
    @else
        <a href="{{ route('login') }}" class="btn btn-primary">Return to Login</a>
    @endif
</div>

@if ($actionUser)
    <p class="text-secondary small mt-3 mb-0">
        Signed in as <strong>{{ $actionUser->email }}</strong>. Sign out to use a different account.
    </p>
@endif
