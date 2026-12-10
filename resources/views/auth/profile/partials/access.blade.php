<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Access levels &amp; roles</h3></div>
    <div class="card-body">
        <div class="d-flex flex-wrap gap-2 mb-3">
            @if($access['isPlatformAdmin'])<span class="badge bg-purple-lt">Platform administrator</span>@endif
            @if($access['isOwner'])<span class="badge bg-green-lt">Institution owner</span>@endif
            @if($access['membership'])
                <span class="badge {{ ($access['membership']->status ?? '') === 'active' ? 'bg-green-lt' : 'bg-red-lt' }}">Membership: {{ ucfirst($access['membership']->status ?? 'Unknown') }}</span>
            @endif
            @if(!$access['isPlatformAdmin'] && !$access['isOwner'] && !$access['membership'])
                <span class="badge bg-secondary-lt">No active institution context</span>
            @endif
        </div>
        @if($access['mode'] === 'platform')
            <div class="text-secondary mb-2">Institution memberships associated with your account</div>
            <div class="table-responsive">
                <table class="table table-sm table-vcenter">
                    <thead><tr><th>Institution</th><th>Role</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($access['memberships'] as $membership)
                        <tr><td>{{ $membership->legal_name }}</td><td>{{ $membership->is_owner ? 'Owner' : ($membership->job_title ?: 'Member') }}</td><td><span class="badge bg-secondary-lt">{{ ucfirst($membership->status) }}</span></td></tr>
                    @empty<tr><td colspan="3" class="text-secondary">No institution memberships found.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        @else
            @if($access['institution'])<p class="mb-3"><strong>Institution:</strong> {{ $access['institution']->legal_name }}</p>@endif
            <div class="table-responsive">
                <table class="table table-sm table-vcenter">
                    <thead><tr><th>Assigned role</th><th>Scope</th><th>Description</th></tr></thead>
                    <tbody>
                    @forelse($access['roles'] as $role)
                        <tr><td class="fw-medium">{{ $role->name }}</td><td>{{ $role->branch_name }}</td><td class="text-secondary">{{ $role->description ?: '—' }}</td></tr>
                    @empty<tr><td colspan="3" class="text-secondary">No explicit roles assigned{{ $access['isOwner'] ? '; institution owner access applies.' : '.' }}</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@if($access['mode'] === 'tenant')
<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Branch access</h3></div>
    <div class="card-body">
        @if($access['isOwner'])
            <p class="text-secondary mb-2">Institution owner: all branches within this institution.</p>
        @else
            <p class="text-secondary mb-2">Branches associated with your active assignments or configured access rules.</p>
        @endif
        <div class="d-flex flex-wrap gap-2">
            @forelse($access['branches'] as $branch)
                <span class="badge bg-blue-lt">{{ $branch->name }} ({{ $branch->code }})</span>
            @empty
                <span class="text-secondary">No branches assigned.</span>
            @endforelse
        </div>
    </div>
</div>
<div class="card mb-3">
    <div class="card-header">
        <div><h3 class="card-title">Configured permissions</h3><div class="text-secondary small mt-1">Read-only access summary; permissions are managed by administrators.</div></div>
    </div>
    <div class="table-responsive" style="max-height: 440px; overflow-y: auto;">
        <table class="table card-table table-sm table-vcenter">
            <thead><tr><th>Permission</th><th>Scope</th><th>Access</th><th>Source</th></tr></thead>
            <tbody>
            @forelse($access['permissions'] as $permission)
                <tr>
                    <td><div class="fw-medium">{{ $permission['code'] }}</div><div class="text-secondary small">{{ $permission['description'] ?: $permission['module'] }}</div></td>
                    <td>{{ $permission['scope'] }}</td>
                    <td><span class="badge {{ $permission['effect'] === 'allow' ? 'bg-green-lt' : 'bg-red-lt' }}">{{ $permission['effect'] === 'allow' ? 'Allowed' : 'Denied' }}</span></td>
                    <td class="text-secondary">{{ $permission['source'] }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-secondary">No explicit permission records found{{ $access['isOwner'] ? '; owner privileges are inherited from membership.' : '.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer text-secondary small">Effective authorization is still enforced server-side for each action and branch. This page does not change access rights.</div>
</div>
@endif
