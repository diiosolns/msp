@extends('layouts.platform')
@section('title', 'User Access & Permissions')
@section('content')
@php
  $params = ['tenant' => $institution->id, 'user' => $person->id];
  $previewScope = $previewBranchId === null ? 'Institution-wide' : ($branches->firstWhere('id', $previewBranchId)->name ?? 'Branch');
  $directScope = $previewBranchId;
@endphp
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2">
  <div class="col"><div class="page-pretitle"><a href="{{ route('platform.access.tenants.show', $institution->id) }}">{{ $institution->legal_name }}</a> / Access management</div>
  <h2 class="page-title">{{ $person->name }}</h2><div class="text-secondary">{{ $person->email }} · {{ ucfirst($member->status) }} membership</div></div>
  <div class="col-auto"><a class="btn" href="{{ route('platform.access.tenants.show', $institution->id) }}">Back to institution</a></div>
</div></div></div>
<div class="page-body"><div class="container-xl">
  @include('platform.access.partials.alerts')
  @if($member->status !== 'active')<div class="alert alert-warning">This membership is inactive. Permissions are not effective until it is activated.</div>@endif
  <div class="alert alert-info"><strong>Automatic role inheritance:</strong> assigning a role immediately grants all its configured permissions. To remove one permission from this user without changing the role for everyone, add a <strong>Deny</strong> override. Use <strong>Allow</strong> to grant an additional permission. Removing an override restores the role's default behavior.</div>

  <div class="row row-cards mb-3">
    <div class="col-lg-4"><div class="card h-100"><div class="card-header"><h3 class="card-title">Institution ownership</h3></div><div class="card-body">
      <div class="mb-3"><span class="badge {{ $member->is_owner ? 'bg-success-lt' : 'bg-secondary-lt' }}">{{ $member->is_owner ? 'Institution Owner' : 'Regular member' }}</span></div>
      <p class="text-secondary">Ownership is synchronized with the protected Institution Owner role. The last active owner cannot be removed.</p>
      <form method="POST" action="{{ route('platform.access.users.ownership', $params) }}" onsubmit="return confirm('Confirm institution ownership change?')">
        @csrf @method('PUT')<input type="hidden" name="owner" value="{{ $member->is_owner ? 0 : 1 }}">
        <button class="btn {{ $member->is_owner ? 'btn-outline-danger' : 'btn-primary' }}" @disabled($member->status !== 'active')>{{ $member->is_owner ? 'Remove ownership' : 'Make institution owner' }}</button>
      </form>
      @if($member->is_owner)<form method="POST" class="mt-2" action="{{ route('platform.access.users.ownership', $params) }}">@csrf @method('PUT')<input type="hidden" name="owner" value="1"><button class="btn btn-sm" @disabled($member->status !== 'active')>Synchronize owner role</button></form>@endif
    </div></div></div>
    <div class="col-lg-8"><div class="card h-100"><div class="card-header"><h3 class="card-title">Assigned roles</h3><span class="badge bg-secondary-lt ms-auto">{{ $assignments->count() }}</span></div>
      <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Role</th><th>Scope</th><th>Branch</th><th></th></tr></thead><tbody>
        @forelse($assignments as $assignment)<tr><td class="fw-semibold">{{ $assignment->role_name }}</td><td>{{ ucfirst($assignment->scope) }}</td><td>{{ $assignment->branch_name ?: 'Entire institution' }}</td>
        <td class="text-end">@if($assignment->role_name !== 'Institution Owner')<form method="POST" action="{{ route('platform.access.users.roles.destroy', $params + ['assignment' => $assignment->id]) }}" onsubmit="return confirm('Remove this role and its inherited permissions?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove</button></form>@else<span class="text-secondary small">Ownership control</span>@endif</td></tr>
        @empty<tr><td colspan="4" class="text-center text-secondary">No assigned roles</td></tr>@endforelse
      </tbody></table></div>
      <div class="card-body border-top"><form method="POST" action="{{ route('platform.access.users.roles.store', $params) }}" class="row g-2 align-items-end">@csrf
        <div class="col-md-5"><label class="form-label">Assign role</label><select class="form-select js-searchable-select" name="role_id" id="pa-role-select" required><option value="">Search roles...</option>
          @foreach($roles as $r)@if($r->name !== 'Institution Owner')<option value="{{ $r->id }}" data-scope="{{ $r->scope }}">{{ $r->name }} ({{ $r->scope }})</option>@endif @endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Branch (branch roles only)</label><select class="form-select js-searchable-select" name="branch_id"><option value="">Institution-wide</option>@foreach($branchAssignments as $branch)<option value="{{ $branch->branch_id }}">{{ $branch->branch_name }}</option>@endforeach</select></div>
        <div class="col-md-3"><button class="btn btn-primary w-100" @disabled($member->status !== 'active')>Assign role</button></div>
      </form><div class="form-hint mt-2">Branch roles require an active branch assignment. Institution roles must have no branch selected.</div>
      <div id="pa-role-preview" class="border rounded p-2 mt-3 text-secondary small" aria-live="polite">Select a role to preview the permissions the user will inherit.</div>
      </div>
    </div></div>
  </div>

  <div class="row row-cards mb-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><h3 class="card-title">Branch access</h3></div>
      <div class="table-responsive"><table class="table card-table"><thead><tr><th>Branch</th><th>Primary</th><th></th></tr></thead><tbody>
        @forelse($branchAssignments as $b)<tr><td>{{ $b->branch_name }}</td><td>{{ $b->is_primary ? 'Yes' : 'No' }}</td><td class="text-end">
          <form method="POST" action="{{ route('platform.access.users.branches.destroy', $params + ['assignment' => $b->id]) }}" onsubmit="return confirm('End this branch assignment and remove its branch-specific roles and overrides?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">End</button></form>
        </td></tr>@empty<tr><td colspan="3" class="text-secondary text-center">No active branch assignments</td></tr>@endforelse
      </tbody></table></div>
      <div class="card-body border-top"><form method="POST" action="{{ route('platform.access.users.branches.store', $params) }}" class="row g-2 align-items-end">@csrf
        <div class="col"><label class="form-label">Add branch</label><select class="form-select js-searchable-select" name="branch_id" required><option value="">Search branches...</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div class="col-auto"><button class="btn btn-primary" @disabled($member->status !== 'active')>Add branch</button></div>
      </form></div>
    </div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><h3 class="card-title">Permission exceptions</h3></div>
      <div class="table-responsive"><table class="table card-table"><thead><tr><th>Permission</th><th>Effect</th><th>Scope</th><th></th></tr></thead><tbody>
        @forelse($overrides as $o)<tr><td class="small">{{ $o->code }}</td><td><span class="badge {{ $o->effect === 'deny' ? 'bg-danger-lt' : 'bg-success-lt' }}">{{ ucfirst($o->effect) }}</span></td><td class="small">{{ $o->branch_name ?: 'Institution' }}</td>
        <td class="text-end"><form method="POST" action="{{ route('platform.access.users.permissions.destroy', $params + ['grant' => $o->id]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Restore</button></form></td></tr>
        @empty<tr><td colspan="4" class="text-secondary text-center">No exceptions. Role defaults apply.</td></tr>@endforelse
      </tbody></table></div>
      <div class="card-body border-top"><form method="POST" action="{{ route('platform.access.users.permissions.store', $params) }}" class="row g-2">@csrf
        <div class="col-12"><label class="form-label">Permission</label><select class="form-select js-searchable-select" name="permission_id" required><option value="">Search permissions...</option>
          @foreach($permissions as $module => $items)<optgroup label="{{ $module }}">@foreach($items as $p)<option value="{{ $p->id }}">{{ $p->code }}</option>@endforeach</optgroup>@endforeach</select></div>
        <div class="col-6"><label class="form-label">Action</label><select class="form-select js-searchable-select" name="effect" required><option value="deny">Deny / Revoke</option><option value="allow">Allow / Add</option></select></div>
        <div class="col-6"><label class="form-label">Scope</label><select class="form-select js-searchable-select" name="branch_id"><option value="">Entire institution</option>@foreach($branchAssignments as $b)<option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>@endforeach</select></div>
        <div class="col-12"><button class="btn btn-primary" @disabled($member->status !== 'active')>Save permission exception</button></div>
      </form><div class="form-hint mt-2">A deny overrides inherited role grants. Removing an exception restores the role's permissions.</div></div>
    </div></div>
  </div>

  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Effective permissions</h3><span class="text-secondary ms-auto">{{ $previewScope }}</span></div>
    <div class="card-body">
      <form method="GET" action="{{ route('platform.access.users.show', $params) }}" class="row g-2 align-items-end mb-3">
        <div class="col-md-6"><label class="form-label">Permission context</label><select name="branch_id" class="form-select js-searchable-select"><option value="">Institution-wide</option>
          @foreach($branches as $b)<option value="{{ $b->id }}" @selected($previewBranchId === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div class="col-auto"><button class="btn btn-primary">View permissions</button></div>
      </form>
      <div class="row g-2 mb-3">
        <div class="col-sm-4"><div class="border rounded p-3"><div class="text-secondary small">Allowed</div><div class="h2 mb-0 text-success">{{ $effective['allowed'] }}</div></div></div>
        <div class="col-sm-4"><div class="border rounded p-3"><div class="text-secondary small">Explicitly denied / inactive</div><div class="h2 mb-0 text-danger">{{ $effective['denied'] }}</div></div></div>
        <div class="col-sm-4"><div class="border rounded p-3"><div class="text-secondary small">Not granted</div><div class="h2 mb-0">{{ $effective['unassigned'] }}</div></div></div>
      </div>
      <div class="row g-2 mb-2"><div class="col-md-8"><input id="pa-effective-search" type="search" class="form-control" placeholder="Search permission, module or inherited role" aria-label="Filter effective permissions"></div>
        <div class="col-md-4"><select id="pa-effective-status" class="form-select js-searchable-select"><option value="all">All statuses</option><option value="allowed">Allowed</option><option value="denied">Denied</option><option value="unassigned">Not granted</option></select></div></div>
      <p class="text-secondary small mb-0">A role's permissions are inherited automatically. A direct Deny wins over any Allow or role grant. Branch-specific roles and exceptions appear only in their branch context. Quick actions below apply to <strong>{{ $previewScope }}</strong>.</p>
    </div>
    <div class="table-responsive"><table class="table table-vcenter card-table" id="pa-effective-table"><thead><tr><th>Permission</th><th>Inherited from</th><th>Direct exception</th><th>Status</th><th class="text-end">Quick action</th></tr></thead><tbody>
      @foreach($effective['permissions'] as $p)
      @php
        $sameScopeOverride = $p->overrides->first(fn ($item) => $previewBranchId === null ? $item->branch_id === null : (int) $item->branch_id === $previewBranchId);
      @endphp
      <tr class="pa-effective-row" data-status="{{ $p->status }}" data-search="{{ strtolower($p->code.' '.$p->module.' '.implode(' ', $p->roles)) }}">
        <td><div class="fw-semibold small">{{ $p->code }}</div><div class="text-secondary small">{{ $p->module }}</div></td>
        <td class="small">{{ count($p->roles) ? implode(', ', $p->roles) : '—' }}</td>
        <td class="small">@if($p->has_direct_deny)<span class="badge bg-danger-lt">Deny</span>@endif @if($p->has_direct_allow)<span class="badge bg-success-lt">Allow</span>@endif @if(!$p->has_direct_deny && !$p->has_direct_allow)—@endif</td>
        <td><span class="badge {{ $p->status === 'allowed' ? 'bg-success-lt' : ($p->status === 'denied' ? 'bg-danger-lt' : 'bg-secondary-lt') }}">{{ ucfirst($p->status) }}</span></td>
        <td class="text-end">
          <div class="d-flex gap-1 justify-content-end flex-wrap">
            @if($sameScopeOverride)
              <form method="POST" action="{{ route('platform.access.users.permissions.destroy', $params + ['grant' => $sameScopeOverride->id]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary" @disabled($member->status !== 'active')>Restore default</button></form>
            @endif
            <form method="POST" action="{{ route('platform.access.users.permissions.store', $params) }}">@csrf
              <input type="hidden" name="permission_id" value="{{ $p->id }}"><input type="hidden" name="effect" value="{{ $p->status === 'allowed' ? 'deny' : 'allow' }}">
              @if($directScope !== null)<input type="hidden" name="branch_id" value="{{ $directScope }}">@endif
              <button class="btn btn-sm {{ $p->status === 'allowed' ? 'btn-outline-danger' : 'btn-outline-success' }}" @disabled($member->status !== 'active' || ($directScope !== null && !$branchAssignments->contains('branch_id', $directScope)))>{{ $p->status === 'allowed' ? 'Deny' : 'Allow' }}</button>
            </form>
          </div>
        </td>
      </tr>
      @endforeach
      </tbody></table></div>
  </div>

  <div class="card"><div class="card-header"><h3 class="card-title">Configured role permission grants</h3><span class="text-secondary ms-auto">{{ $roleGrants->count() }} assignments</span></div>
    <div class="card-body"><p class="text-secondary small">This is the underlying role configuration. The effective permission table above additionally accounts for direct exceptions and the selected branch context.</p>
      <div class="row g-2">@forelse($roleGrants->groupBy(fn ($g) => $g->role_name.'|'.($g->branch_id ?? 'institution')) as $roleKey => $grants)
        <div class="col-lg-4 col-md-6"><div class="border rounded p-3 h-100"><div class="fw-semibold mb-2">{{ $grants->first()->role_name }} <span class="badge bg-secondary-lt">{{ $grants->first()->branch_id ? 'Branch '.$grants->first()->branch_id : 'Institution' }}</span></div>
          @foreach($grants as $grant)<div class="small mb-1">{{ $grant->code }}</div>@endforeach
        </div></div>@empty<div class="col-12 text-secondary">No configured role grants.</div>@endforelse</div>
    </div>
  </div>
</div></div>
@include('platform.access.partials.searchable-selects')
<script>
(function () {
  const roleSelect = document.getElementById('pa-role-select');
  const preview = document.getElementById('pa-role-preview');
  const rolePermissions = @json($rolePermissionMap);
  function renderRolePreview() {
    if (!roleSelect || !preview) return;
    const list = rolePermissions[roleSelect.value] || [];
    preview.replaceChildren();
    if (!roleSelect.value) { preview.textContent = 'Select a role to preview the permissions the user will inherit.'; return; }
    const heading = document.createElement('strong');
    heading.textContent = list.length + ' permissions inherited automatically';
    preview.appendChild(heading);
    const description = document.createElement('div'); description.className = 'mt-1';
    description.textContent = list.length ? list.join(', ') : 'This role currently has no permissions.';
    preview.appendChild(description);
  }
  roleSelect?.addEventListener('change', renderRolePreview);
  renderRolePreview();
  const search = document.getElementById('pa-effective-search');
  const status = document.getElementById('pa-effective-status');
  function filter() {
    const term = (search?.value || '').toLowerCase().trim();
    const selected = status?.value || 'all';
    document.querySelectorAll('.pa-effective-row').forEach(row => {
      row.hidden = !(row.dataset.search.includes(term) && (selected === 'all' || row.dataset.status === selected));
    });
  }
  search?.addEventListener('input', filter);
  status?.addEventListener('change', filter);
})();
</script>
@endsection
