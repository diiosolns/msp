<header class="navbar navbar-expand-lg navbar-transparent py-3">
    <div class="container-xl">
        <a class="navbar-brand fw-bold text-primary" href="{{ route('marketing.home') }}">MSP</a>
        <div class="d-flex align-items-center gap-2 ms-auto order-lg-last">
            <button type="button" class="btn btn-icon btn-ghost-secondary" data-msp-theme-toggle aria-label="Dark mode" aria-pressed="false" title="Switch to dark mode">
                <svg data-msp-theme-moon xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon" aria-hidden="true" focusable="false">
                    <path d="M12 3c.132 0 .263 0 .393 .005a9 9 0 0 0 8.602 8.602A9 9 0 1 1 12 3z"/>
                </svg>
                <svg data-msp-theme-sun xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon d-none" aria-hidden="true" focusable="false">
                    <circle cx="12" cy="12" r="4"/>
                    <path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/>
                </svg>
            </button>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#marketingNavbar" aria-controls="marketingNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
        </div>
        <nav class="collapse navbar-collapse" id="marketingNavbar" aria-label="Main navigation">
            <div class="navbar-nav mx-auto">
                <a class="nav-link {{ request()->routeIs('marketing.home') ? 'active' : '' }}" href="{{ route('marketing.home') }}">Home</a>
                <a class="nav-link {{ request()->routeIs('marketing.features') ? 'active' : '' }}" href="{{ route('marketing.features') }}">Features</a>
                <a class="nav-link {{ request()->routeIs('marketing.solutions') ? 'active' : '' }}" href="{{ route('marketing.solutions') }}">Solutions</a>
                <a class="nav-link {{ request()->routeIs('marketing.pricing') ? 'active' : '' }}" href="{{ route('marketing.pricing') }}">Pricing</a>
                <a class="nav-link {{ request()->routeIs('marketing.about') ? 'active' : '' }}" href="{{ route('marketing.about') }}">About</a>
                <a class="nav-link {{ request()->routeIs('marketing.testimonials') ? 'active' : '' }}" href="{{ route('marketing.testimonials') }}">Why choose us</a>
            </div>
            <div class="d-flex align-items-center gap-2 py-2 me-lg-2">
                @auth
                    <a href="{{ route(auth()->user()->is_platform_admin ? 'platform.dashboard' : 'tenant.dashboard') }}" class="btn btn-primary">Dashboard</a>
                    {{-- A signed-in visitor can always sign out here, even when their dashboard answers with an error. --}}
                    <form method="POST" action="{{ route('logout') }}" class="m-0" data-msp-marketing-logout>
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary">Sign out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline-primary">Sign in</a>
                    <a href="{{ route('marketing.contact') }}" class="btn btn-primary">Request a demo</a>
                @endauth
            </div>
        </nav>
    </div>
</header>