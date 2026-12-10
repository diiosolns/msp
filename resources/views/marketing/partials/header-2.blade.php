<!-- BEGIN MARKETING NAVBAR -->
    <header class="navbar navbar-expand-lg navbar-transparent py-3">
      <div class="container">
        <!-- BEGIN NAVBAR LOGO -->
        <a href="{{ route('marketing.home') }}" aria-label="Tabler" class="navbar-brand navbar-brand-autodark">
          MSP
        </a>
        <!-- END NAVBAR LOGO -->

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarTogglerDemo01" aria-controls="navbarTogglerDemo01" aria-expanded="false" aria-label="Toggle primary navigation">
          <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarTogglerDemo01">
          <nav aria-label="Primary">
            <ul class="navbar-nav ms-auto">
              <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('marketing.home') ? 'active' : '' }}" href="{{ route('marketing.home') }}"><span class="nav-link-title">Home</span></a>
              </li>
              <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('marketing.features') ? 'active' : '' }}" href="{{ route('marketing.features') }}"><span class="nav-link-title">Features</span></a>
              </li>
              <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('marketing.solutions') ? 'active' : '' }}" href="{{ route('marketing.solutions') }}"><span class="nav-link-title">Solutions</span></a>
              </li>
              <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('marketing.pricing') ? 'active' : '' }}" href="{{ route('marketing.pricing') }}"><span class="nav-link-title">Pricing</span></a>
              </li>
              <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('marketing.about') ? 'active' : '' }}" href="{{ route('marketing.about') }}"><span class="nav-link-title">About</span></a>
              </li>
              <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('marketing.testimonials') ? 'active' : '' }}" href="{{ route('marketing.testimonials') }}"><span class="nav-link-title">Why Choose Us</span></a>
              </li>
              <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('marketing.contact') ? 'active' : '' }}" href="{{ route('marketing.contact') }}"><span class="nav-link-title">Contact Us</span></a>
              </li>
              
              @auth
                <li class="nav-item ms-4">
                    <a href="{{ route(auth()->user()->is_platform_admin ? 'platform.dashboard' : 'tenant.dashboard') }}"
                       class="btn btn-primary">
                        Dashboard
                    </a>
                </li>
              @else
                <li class="nav-item ms-4">
                    <a href="{{ route('login') }}" class="btn btn-outline-primary">
                        Sign in
                    </a>
                </li>
                <li class="nav-item ms-4">
                    <a href="{{ route('marketing.contact') }}" class="btn btn-primary">
                        Request a demo
                    </a>
                </li>
              @endauth
              
            </ul>
          </nav>
        </div>
      </div>
    </header>
    <!-- END MARKETING NAVBAR -->