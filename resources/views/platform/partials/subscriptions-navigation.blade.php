<div class="mb-3">
    <div class="btn-list">
        <a href="{{ route('platform.subscriptions.index') }}" class="btn {{ request()->routeIs('platform.subscriptions.index') ? 'btn-primary' : 'btn-outline-secondary' }}">Subscriptions</a>
        <a href="{{ route('platform.subscriptions.create') }}" class="btn {{ request()->routeIs('platform.subscriptions.create') ? 'btn-primary' : 'btn-outline-secondary' }}">New Subscription</a>
        <a href="{{ route('platform.subscriptions.expiring') }}" class="btn {{ request()->routeIs('platform.subscriptions.expiring') ? 'btn-primary' : 'btn-outline-secondary' }}">Renewals &amp; Expiry</a>
        <a href="{{ route('platform.usage.index') }}" class="btn {{ request()->routeIs('platform.usage.*') ? 'btn-primary' : 'btn-outline-secondary' }}">Usage &amp; Limits</a>
    </div>
</div>
