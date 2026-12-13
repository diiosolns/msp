{{-- Phase 9F: a user's access rights — roles, direct allow/deny rules, grant/revoke, and effective permissions. --}}
@php($branchLabel = fn ($id) => $id === null ? 'All branches' : ($accessBranchNames[$id] ?? 'Branch #' . $id))
<div class="card mt-3" id="access-rights">
  <div class="card-header">
    <div>
      <h3 class="card-title">Access rights</h3>
      <p class="card-subtitle">What this user may do in the institution: roles, direct allow/deny rules, and the permissions they add up to.</p>
    </div>
  </div>
  <div class="card-body">
    @if($accessIsOwner)
      <div class="alert alert-info mb-3">This user is an <strong>institution owner</strong>: they hold every institution permission through the Institution Owner role. Owner access is changed by the platform, not here.</div>
    @elseif($accessIsSelf)
      <div class="alert alert-secondary mb-3">You are viewing your own access. Another administrator must change it.</div>
    @endif

    <div class="row g-3">
      <div class="col-lg-6">
        <h4 class="mb-2">Roles</h4>
        <div class="table-responsive border rounded"><table class="table table-vcenter card-table mb-0">
          <thead><tr><th>Role</th><th>Where</th><th class="w-1"></th></tr></thead>
          <tbody>@forelse($accessAssignments as $assignment)
            <tr><td class="fw-semibold">{{ $assignment->name }}</td><td>{{ $branchLabel($assignment->branch_id === null ? null : (int) $assignment->branch_id) }}</td>
              <td>@if($accessCanAssignRoles)<form method="POST" action="{{ route('users.role-assignments.destroy', $assignment->id) }}" onsubmit="return confirm('Revoke this role from the user?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Revoke</button></form>@endif</td></tr>
          @empty<tr><td colspan="3" class="text-secondary text-center">No role assigned.</td></tr>@endforelse</tbody>
        </table></div>
        @if($accessCanAssignRoles)
        <form method="POST" action="{{ route('users.role-assignments.store') }}" class="row g-2 align-items-end mt-2">@csrf
          <input type="hidden" name="user_id" value="{{ $record->id }}">
          <div class="col-md-5"><label class="form-label" for="access-role">Assign role</label>
            <select class="form-select" id="access-role" name="role_id" required><option value="">Choose role</option>
              @foreach($accessRoles as $role)<option value="{{ $role->id }}">{{ $role->name }} ({{ $role->scope }})</option>@endforeach</select></div>
          <div class="col-md-4"><label class="form-label" for="access-role-branch">Branch</label>
            <select class="form-select" id="access-role-branch" name="branch_id"><option value="">All branches (institution role)</option>
              @foreach($accessUserBranches as $branchId)<option value="{{ $branchId }}">{{ $branchLabel($branchId) }}</option>@endforeach</select></div>
          <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Assign</button></div>
          <div class="col-12 form-hint">Branch roles need one of the user's assigned branches.</div>
        </form>
        @endif
      </div>

      <div class="col-lg-6">
        <h4 class="mb-2">Direct permission rules</h4>
        <div class="table-responsive border rounded"><table class="table table-vcenter card-table mb-0">
          <thead><tr><th>Permission</th><th>Effect</th><th>Where</th><th class="w-1"></th></tr></thead>
          <tbody>@forelse($accessOverrides as $override)
            <tr><td><code>{{ $override->code }}</code><div class="text-secondary small">{{ $override->description }}</div></td>
              <td><span class="badge {{ $override->effect === 'deny' ? 'bg-danger-lt' : 'bg-success-lt' }}">{{ ucfirst($override->effect) }}</span></td>
              <td>{{ $branchLabel($override->branch_id === null ? null : (int) $override->branch_id) }}</td>
              <td>@if($accessCanGrant)<form method="POST" action="{{ route('users.direct-permissions.destroy', $override->id) }}" onsubmit="return confirm('Revoke this permission rule?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Revoke</button></form>@endif</td></tr>
          @empty<tr><td colspan="4" class="text-secondary text-center">No direct rule: access comes from roles only.</td></tr>@endforelse</tbody>
        </table></div>
        @if($accessCanGrant)
        <form method="POST" action="{{ route('users.direct-permissions.store') }}" class="row g-2 align-items-end mt-2">@csrf
          <input type="hidden" name="user_id" value="{{ $record->id }}">
          <div class="col-md-6"><label class="form-label" for="access-permission">Permission</label>
            <select class="form-select" id="access-permission" name="permission_id" required><option value="">Choose permission</option>
              @foreach($accessPermissions->groupBy(fn ($p) => explode('.', $p->code)[0]) as $module => $items)
                <optgroup label="{{ ucfirst(str_replace('_', ' ', $module)) }}">@foreach($items as $permission)<option value="{{ $permission->id }}">{{ $permission->code }}</option>@endforeach</optgroup>
              @endforeach</select></div>
          <div class="col-md-3"><label class="form-label" for="access-effect">Effect</label>
            <select class="form-select" id="access-effect" name="effect"><option value="allow">Allow</option><option value="deny">Deny</option></select></div>
          <div class="col-md-3"><label class="form-label" for="access-permission-branch">Branch</label>
            <select class="form-select" id="access-permission-branch" name="branch_id"><option value="">All branches</option>
              @foreach($accessUserBranches as $branchId)<option value="{{ $branchId }}">{{ $branchLabel($branchId) }}</option>@endforeach</select></div>
          <div class="col-12"><button class="btn btn-primary" type="submit">Save rule</button> <span class="form-hint d-inline">A deny always wins over roles and grants.</span></div>
        </form>
        @endif
      </div>
    </div>

    <h4 class="mt-4 mb-2">Effective permissions <span class="badge bg-secondary-lt">{{ collect($accessEffective)->flatten()->count() }}</span></h4>
    @if($accessEffective === [])
      <div class="text-secondary">This user has no permission in the institution.</div>
    @else
      <div class="accordion" id="access-effective">
        @foreach($accessEffective as $module => $codes)
        <div class="accordion-item">
          <div class="accordion-header"><button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#effective-{{ $loop->index }}">
            {{ ucfirst(str_replace('_', ' ', $module)) }} <span class="badge bg-green-lt ms-2">{{ count($codes) }}</span></button></div>
          <div id="effective-{{ $loop->index }}" class="accordion-collapse collapse"><div class="table-responsive"><table class="table table-sm card-table mb-0">
            <tbody>@foreach($codes as $code => $where)<tr><td><code>{{ $code }}</code></td><td class="text-secondary">{{ $where }}</td></tr>@endforeach</tbody>
          </table></div></div>
        </div>
        @endforeach
      </div>
    @endif
  </div>
</div>
