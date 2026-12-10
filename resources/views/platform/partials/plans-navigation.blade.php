<div class="btn-list mb-3">
    <a href="{{ route('platform.plans.index') }}" class="btn {{ request()->routeIs('platform.plans.*') ? 'btn-primary' : 'btn-outline-primary' }}">Subscription Plans</a>
    <a href="{{ route('platform.features.index') }}" class="btn {{ request()->routeIs('platform.features.*') ? 'btn-primary' : 'btn-outline-primary' }}">Feature Entitlements</a>
</div>
