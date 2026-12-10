<div class="btn-list mb-3">
    <a class="btn {{ request()->routeIs('platform.audit.*') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('platform.audit.index') }}">Activity Logs</a>
    <a class="btn {{ request()->routeIs('platform.security.*') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('platform.security.index') }}">Security Events</a>
    <a class="btn {{ request()->routeIs('platform.api-clients.*') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('platform.api-clients.index') }}">API Clients</a>
    <a class="btn {{ request()->routeIs('platform.webhooks.*') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('platform.webhooks.index') }}">Webhooks</a>
    <a class="btn {{ request()->routeIs('platform.webhook-deliveries.*') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('platform.webhook-deliveries.index') }}">Deliveries</a>
    <a class="btn {{ request()->routeIs('platform.payment-webhook-events.*') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('platform.payment-webhook-events.index') }}">Pay Webhook</a>
</div>
