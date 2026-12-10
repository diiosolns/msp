<div class="mb-3"><div class="btn-list">
    <a class="btn {{ request()->routeIs('audit.index','audit.show') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('audit.index') }}">Audit logs</a>
    <a class="btn {{ request()->routeIs('audit.security.*') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('audit.security.index') }}">Security events</a>
    <a class="btn {{ request()->routeIs('compliance.*') ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('compliance.index') }}">Compliance monitoring</a>
</div></div>
