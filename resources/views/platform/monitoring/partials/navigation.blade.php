<div class="card mb-3"><div class="card-body py-2"><div class="btn-list">
    <a href="{{ route('platform.monitoring.health') }}" class="btn {{ request()->routeIs('platform.monitoring.health') ? 'btn-primary' : 'btn-outline-primary' }}">System Health</a>
    <a href="{{ route('platform.monitoring.jobs') }}" class="btn {{ request()->routeIs('platform.monitoring.jobs') ? 'btn-primary' : 'btn-outline-primary' }}">Background Jobs</a>
    <a href="{{ route('platform.monitoring.failed-jobs') }}" class="btn {{ request()->routeIs('platform.monitoring.failed-jobs*') ? 'btn-primary' : 'btn-outline-primary' }}">Failed Jobs</a>
    <a href="{{ route('platform.monitoring.integrations') }}" class="btn {{ request()->routeIs('platform.monitoring.integrations*') ? 'btn-primary' : 'btn-outline-primary' }}">Integrations</a>
</div></div></div>
