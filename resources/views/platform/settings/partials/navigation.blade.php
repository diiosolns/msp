<div class="btn-list mb-3">
    <a href="{{ route('platform.settings') }}" class="btn {{ request()->routeIs('platform.settings*') ? 'btn-primary' : 'btn-outline-secondary' }}">General Settings</a>
    <a href="{{ route('platform.currencies.index') }}" class="btn {{ request()->routeIs('platform.currencies.*') ? 'btn-primary' : 'btn-outline-secondary' }}">Currencies</a>
    <a href="{{ route('platform.countries.index') }}" class="btn {{ request()->routeIs('platform.countries.*') ? 'btn-primary' : 'btn-outline-secondary' }}">Countries</a>
    <a href="{{ route('platform.feature-flags.index') }}" class="btn {{ request()->routeIs('platform.feature-flags.*') ? 'btn-primary' : 'btn-outline-secondary' }}">Feature Flags</a>
</div>
