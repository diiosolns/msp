<div class="card mb-3"><div class="card-body py-2"><div class="nav nav-pills flex-wrap gap-1">
    <a class="nav-link {{ request()->routeIs('tenant.settings.profile*') ? 'active' : '' }}" href="{{ route('tenant.settings.profile') }}">Institution profile</a>
    <a class="nav-link {{ request()->routeIs('tenant.settings.index','tenant.settings.update') ? 'active' : '' }}" href="{{ route('tenant.settings.index') }}">Settings</a>
    <a class="nav-link {{ request()->routeIs('tenant.integrations.*') ? 'active' : '' }}" href="{{ route('tenant.integrations.index') }}">Integrations</a>
    <a class="nav-link {{ request()->routeIs('tenant.number-sequences.*') ? 'active' : '' }}" href="{{ route('tenant.number-sequences.index') }}">Number sequences</a>
    <a class="nav-link {{ request()->routeIs('tenant.kyc-requirements.*') ? 'active' : '' }}" href="{{ route('tenant.kyc-requirements.index') }}">KYC requirements</a>
    <a class="nav-link {{ request()->routeIs('tenant.subscription.*') ? 'active' : '' }}" href="{{ route('tenant.subscription.index') }}">Subscription</a>
</div></div></div>
