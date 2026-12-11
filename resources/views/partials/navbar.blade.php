{{-- Complete MSP top navbar: requires authenticated user; include once per layout. --}}
@php
    $viewer = auth()->user();
    $isPlatformAdmin = (bool) ($viewer?->is_platform_admin ?? false);
    $displayName = $viewer?->name ?? 'System User';
    $resolvedTenant = $resolvedTenant ?? $currentTenant ?? request()->attributes->get('tenant');
    $tenantId = filter_var(data_get($resolvedTenant, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $navMemberships = $viewer ? \Illuminate\Support\Facades\DB::table('tenant_users')
        ->where('user_id', $viewer->getAuthIdentifier())->where('status', 'active')->get() : collect();
    $navSelectedTenantId = session('current_tenant_id') ?? session('tenant_id');
    if ($tenantId && !$navMemberships->contains('tenant_id', (int) $tenantId)) {
        $tenantId = null;
        $resolvedTenant = null;
    }
    if (!$tenantId && $navSelectedTenantId && $navMemberships->contains('tenant_id', (int) $navSelectedTenantId)) {
        $tenantId = (int) $navSelectedTenantId;
    }
    if (!$tenantId && $navMemberships->count() === 1) {
        $tenantId = (int) $navMemberships->first()->tenant_id;
    }
    if ($tenantId && (int) data_get($resolvedTenant, 'id') !== $tenantId) {
        $resolvedTenant = \Illuminate\Support\Facades\DB::table('tenant_institutions')->where('id', $tenantId)->first();
    }
    $currentTenant = $resolvedTenant;
    $platformMode = $isPlatformAdmin && (bool) ($platformLayout ?? request()->routeIs('platform.*'));
    if ($isPlatformAdmin && !$tenantId && !request()->routeIs('tenant.*')) $platformMode = true;
    $mode = $platformMode ? 'platform' : 'tenant';
    $platformLayout = $mode === 'platform';
    $institutionName = $mode === 'platform' ? 'Platform Administration' : (data_get($resolvedTenant, 'legal_name') ?? 'No Assigned Institution');
    $userRole = 'No Role Assigned';
    if ($viewer) {
        if ($mode === 'platform') {
            $userRole = method_exists($viewer, 'getRoleNames') ? $viewer->getRoleNames()->implode(', ') : '';
            $userRole = $userRole ?: 'Platform Administrator';
        } elseif ($tenantId) {
            $navRoles = \Illuminate\Support\Facades\DB::table('sys_user_roles as ur')
                ->join('sys_roles as r', function ($join) {
                    $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
                })->where('ur.user_id', $viewer->getAuthIdentifier())
                ->where('ur.tenant_id', $tenantId)->distinct()->pluck('r.name');
            $navOwner = (bool) data_get($navMemberships->firstWhere('tenant_id', $tenantId), 'is_owner');
            $userRole = $navRoles->isNotEmpty() ? $navRoles->implode(', ') : ($navOwner ? 'Institution Owner' : 'No Role Assigned');
        }
    }
    $navDashboardRoute = collect($mode === 'platform' ? ['platform.dashboard'] : ['tenant.dashboard', 'dashboard'])
        ->first(fn ($name) => \Illuminate\Support\Facades\Route::has($name));
    $navProfileRoute = collect(['profile.show', 'profile.index', 'profile.edit'])
        ->first(fn ($name) => \Illuminate\Support\Facades\Route::has($name));
    $navSettingsRoute = collect($mode === 'platform' ? ['platform.settings'] : ['tenant.settings.index'])
        ->first(fn ($name) => \Illuminate\Support\Facades\Route::has($name));
    $navHelpRoute = collect(['help.index', 'help'])
        ->first(fn ($name) => \Illuminate\Support\Facades\Route::has($name));
    $navLocale = in_array(app()->getLocale(), ['en', 'sw'], true) ? app()->getLocale() : 'en';
@endphp
<!-- BEGIN MSP NAVBAR -->
<header class="navbar navbar-expand-md d-none d-md-flex d-print-none">
    <div class="container-xl">
        <div class="navbar-brand navbar-brand-autodark pe-0 pe-md-3">
            <span class="small text-secondary" aria-label="Current date">{{ now()->format('l, d M Y') }}</span>
        </div>
        <div class="navbar-nav flex-row order-md-last align-items-center gap-2">
            <!-- BEGIN THEME TOGGLE -->
                <div class="nav-item">
                    <button type="button" class="btn btn-icon btn-ghost-secondary" data-msp-theme-toggle aria-label="Dark mode" aria-pressed="false" title="Switch to dark mode">
                        <svg data-msp-theme-moon xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon" aria-hidden="true" focusable="false">
                            <path d="M12 3c.132 0 .263 0 .393 0a7.5 7.5 0 0 0 7.92 12.446a9 9 0 1 1-8.313-12.454l0 .008"/>
                        </svg>
                        <svg data-msp-theme-sun xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon d-none" aria-hidden="true" focusable="false">
                            <path d="M8 12a4 4 0 1 0 8 0a4 4 0 1 0-8 0"/>
                            <path d="M3 12h1m8-9v1m8 8h1m-9 8v1m-6.4-15.4l.7 .7m12.1-.7l-.7 .7m0 11.4l.7 .7m-12.1-.7l-.7 .7"/>
                        </svg>
                    </button>
                </div>
                <!-- END THEME TOGGLE -->
                <div class="nav-item d-none d-sm-block">
                    {{-- Phase 7B: opens the theme settings panel (was a floating button that covered page content). --}}
                    <button type="button" class="btn btn-icon btn-ghost-secondary msp-settings-trigger" data-bs-toggle="offcanvas" data-bs-target="#offcanvas-settings" aria-controls="offcanvas-settings" aria-label="Theme settings" title="Theme settings">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon" aria-hidden="true" focusable="false">
                            <path d="M3 21v-4a4 4 0 1 1 4 4h-4" /><path d="M21 3a16 16 0 0 0 -12.8 10.2" /><path d="M21 3a16 16 0 0 1 -10.2 12.8" /><path d="M10.6 9a9 9 0 0 1 4.4 4.4" />
                        </svg>
                    </button>
                </div>
            @include('partials.notifications')
            @include('partials.apps')
            <!-- LANGUAGE -->
            @if(\Illuminate\Support\Facades\Route::has('msp.locale.update'))
                <div class="nav-item dropdown">
                    <a href="#" class="nav-link px-1" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Select language" aria-expanded="false" title="Language">{{ strtoupper($navLocale) }}</a>
                    <div class="dropdown-menu dropdown-menu-arrow dropdown-menu-end">
                        @foreach(['en' => 'English', 'sw' => 'Kiswahili'] as $navCode => $navLabel)
                            <form method="POST" action="{{ route('msp.locale.update') }}">
                                @csrf
                                <input type="hidden" name="locale" value="{{ $navCode }}">
                                <button type="submit" class="dropdown-item {{ $navLocale === $navCode ? 'active' : '' }}">{{ $navLabel }}</button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @else
                <span class="small text-secondary" title="Current language">{{ strtoupper($navLocale) }}</span>
            @endif
            
            
            
            <!-- BEGIN USER MENU -->
            <div class="nav-item dropdown">
              <a href="#" class="nav-link d-flex lh-1 p-0 px-2" data-bs-toggle="dropdown" aria-label="Open user menu">
                <span style="background-image: url({{ asset('assets/avatars/0001.jpg') }})" class="avatar avatar-sm"></span>
                <div class="d-none d-xl-block ps-2">
                  <div class="mt-1 small text-secondary">{{ $displayName }}</div>
                  <div class="mt-1 small text-secondary">{{ $mode === 'platform' ? 'Platform Administrator' : ($currentTenant->legal_name ?? 'Institution Workspace') }}</div>
                </div>
              </a>
              <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
                <div class="d-flex1 align-items-center text-center gap-3 ps-2">
                    <span class="avatar avatar-sm bg-primary-lt text-primary fw-bold flex-shrink-0">
                        {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                    </span>
                    <div class="flex-fill overflow-hidden">
                        <div class="fw-semibold text-body text-truncate">
                            {{ $displayName }}
                        </div>
                        <div class="small text-secondary text-truncate"
                             title="Institution">
                            {{ $mode === 'platform' ? 'Platform Administrator' : ($currentTenant->legal_name ?? 'Institution Workspace') }}
                        </div>
                        <div class="small text-info">
                                <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-sm me-1" width="16" height="16"
                                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                    <path d="m9 12 2 2 4-4"/>
                                </svg>
                                {{ $userRole }}
                            </div>
                    </div>
                </div>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item" href="{{ url('/profile') }}"
                  ><!-- Download SVG icon from http://tabler.io/icons/icon/user -->
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="icon dropdown-item-icon">
                    <path d="M8 7a4 4 0 1 0 8 0a4 4 0 0 0 -8 0" />
                    <path d="M6 21v-2a4 4 0 0 1 4 -4h4a4 4 0 0 1 4 4v2" />
                  </svg>
                  Profile</a
                >
                <a class="dropdown-item" href="{{ url('/dashboard') }}"
                  ><!-- Download SVG icon from http://tabler.io/icons/icon/chart-pie -->
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="icon dropdown-item-icon">
                    <path d="M10 3.2a9 9 0 1 0 10.8 10.8a1 1 0 0 0 -1 -1h-6.8a2 2 0 0 1 -2 -2v-7a.9 .9 0 0 0 -1 -.8" />
                    <path d="M15 3.5a9 9 0 0 1 5.5 5.5h-4.5a1 1 0 0 1 -1 -1v-4.5" />
                  </svg>
                  Analytics</a
                >
                <div class="dropdown-divider"></div>
                <a class="dropdown-item" href="{{ url('/profile/edit') }}">Settings &amp; Privacy</a>
                <button type="button" class="dropdown-item d-sm-none" data-bs-toggle="offcanvas" data-bs-target="#offcanvas-settings" aria-controls="offcanvas-settings">Theme settings</button>
                <a class="dropdown-item" href="{{ url('/help') }}">Help</a>
                <form method="POST" action="{{ url('/logout') }}">@csrf
                        <button class="dropdown-item" type="submit">Sign out</button>
                </form>
              </div>
            </div>
            <!-- END USER MENU -->
            
            
            
            
        </div>
    </div>
</header>
<!-- END MSP NAVBAR -->

