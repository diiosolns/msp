@extends('layouts.app')
@section('title','Platform User Details')
@section('content')
<div class="page-body"><div class="container-xl">
  <div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">{{ $user->name }}</h2><div class="text-secondary">Platform user #{{ $user->id }}</div></div><div class="col-auto ms-auto"><a class="btn" href="{{ route('platform.users.index') }}">Back</a><a class="btn btn-primary" href="{{ route('platform.users.edit',$user->id) }}">Edit user</a></div></div></div>
  @include('platform.users.partials.alerts')
  <div class="row row-cards mb-3"><div class="col-lg-7"><div class="card h-100"><div class="card-header"><h3 class="card-title">Account details</h3></div><div class="card-body"><dl class="row mb-0">
    <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $user->email }}</dd><dt class="col-sm-4">Phone</dt><dd class="col-sm-8">{{ $user->phone ?: '—' }}</dd><dt class="col-sm-4">Status</dt><dd class="col-sm-8"><span class="badge {{ $user->status==='active' ? 'bg-success-lt' : 'bg-warning-lt' }}">{{ ucfirst($user->status) }}</span></dd><dt class="col-sm-4">Platform admin</dt><dd class="col-sm-8">{{ $user->is_platform_admin ? 'Yes' : 'No' }}</dd><dt class="col-sm-4">Email verified</dt><dd class="col-sm-8">{{ $user->email_verified_at ?: 'Not verified' }}</dd><dt class="col-sm-4">Last login</dt><dd class="col-sm-8">{{ $user->last_login_at ?: 'Never' }}</dd><dt class="col-sm-4">Last login IP</dt><dd class="col-sm-8">{{ $user->last_login_ip ?: '—' }}</dd><dt class="col-sm-4">UUID</dt><dd class="col-sm-8"><code>{{ $user->uuid }}</code></dd>
  </dl></div></div></div><div class="col-lg-5"><div class="card h-100"><div class="card-header"><h3 class="card-title">Administrative actions</h3></div><div class="card-body"><p class="text-secondary">Password changes and status changes are available through Edit user.</p>
    @if(!$user->email_verified_at)<form method="POST" action="{{ route('platform.users.verify-email',$user->id) }}" onsubmit="return confirm('Mark this email as verified without sending an email verification link?')">@csrf<button class="btn btn-outline-primary mb-3" type="submit">Mark email verified</button></form>@endif
    <form method="POST" action="{{ route('platform.users.destroy',$user->id) }}" onsubmit="return confirm('Permanently delete this user? Deletion is blocked if linked records exist.')">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">Delete unlinked user</button></form><div class="form-hint mt-2">For users with institutional history, set the account status to inactive instead.</div>
  </div></div></div></div>
  @if($user->is_platform_admin)
  <div class="card mb-3" id="platform-roles"><div class="card-header"><div><h3 class="card-title">Platform roles</h3><p class="card-subtitle">Platform pages open only through these roles; the platform admin flag alone opens none.</p></div></div>
    <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Role</th><th class="w-1">Action</th></tr></thead><tbody>
    @forelse($platformRoles as $roleName)<tr><td>{{ $roleName }}</td><td>@can('platform.users.assign_roles')<form method="POST" action="{{ route('platform.users.platform-roles.destroy',$user->id) }}" onsubmit="return confirm('Remove this platform role?')">@csrf @method('DELETE')<input type="hidden" name="role" value="{{ $roleName }}"><button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form>@endcan</td></tr>
    @empty<tr><td colspan="2" class="text-center text-secondary">No platform role: this login cannot open any platform page.</td></tr>@endforelse
    </tbody></table></div>
    @can('platform.users.assign_roles')<div class="card-footer"><form method="POST" action="{{ route('platform.users.platform-roles.store',$user->id) }}" class="row g-2 align-items-end">@csrf
      <div class="col-md-6"><label class="form-label required" for="platform-role">Assign role</label><select class="form-select @error('role') is-invalid @enderror" id="platform-role" name="role" required><option value="">Choose role</option>@foreach(array_diff($platformRoleNames,$platformRoles) as $roleName)<option value="{{ $roleName }}">{{ $roleName }}</option>@endforeach</select>@error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-hint">You can assign only roles whose permissions you hold, and not to yourself.</div></div>
      <div class="col-md-3"><button class="btn btn-primary" type="submit">Assign role</button></div>
    </form></div>@endcan
  </div>
  @endif
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Institution memberships</h3></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Institution</th><th>Employee / job title</th><th>Status</th><th>Owner</th><th>Access</th><th>Dates</th><th>Update</th></tr></thead><tbody>
  @forelse($memberships as $membership)<tr><td>{{ $membership->tenant_name ?: 'Tenant #'.$membership->tenant_id }}<div class="text-secondary small">{{ $membership->tenant_code }}</div></td><td>{{ $membership->employee_number ?: '—' }}<div class="text-secondary small">{{ $membership->job_title }}</div></td><td>{{ ucfirst($membership->status) }}</td><td>{{ $membership->is_owner ? 'Yes' : 'No' }}</td><td><div class="small">{{ implode(', ', $membershipRoles[$membership->tenant_id] ?? []) ?: 'No role' }}</div>@can('platform.access.view')<a class="small" href="{{ route('platform.access.users.show',[$membership->tenant_id,$user->id]) }}">Manage access</a>@endcan</td><td><div class="small">Joined: {{ $membership->joined_at ?: '—' }}</div><div class="small">Left: {{ $membership->left_at ?: '—' }}</div></td><td>
    <button class="btn btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#membership-{{ $membership->id }}">Edit</button></td></tr>
    <tr class="collapse" id="membership-{{ $membership->id }}"><td colspan="7"><form class="row g-2" method="POST" action="{{ route('platform.users.memberships.update',[$user->id,$membership->id]) }}">@csrf @method('PUT')
      <div class="col-md-2"><label class="form-label">Employee no.</label><input class="form-control" name="employee_number" value="{{ $membership->employee_number }}"></div><div class="col-md-2"><label class="form-label">Job title</label><input class="form-control" name="job_title" value="{{ $membership->job_title }}"></div><div class="col-md-2"><label class="form-label">Status</label><select class="form-select" name="status">@foreach(['active','inactive','suspended','pending'] as $s)<option value="{{ $s }}" @selected($membership->status===$s)>{{ ucfirst($s) }}</option>@endforeach</select></div><div class="col-md-2"><label class="form-label">Joined</label><input class="form-control" type="date" name="joined_at" value="{{ $membership->joined_at }}"></div><div class="col-md-2"><label class="form-label">Left</label><input class="form-control" type="date" name="left_at" value="{{ $membership->left_at }}"></div><div class="col-md-2"><label class="form-label">Owner</label><input type="hidden" name="is_owner" value="0"><select class="form-select" name="is_owner"><option value="0" @selected(!$membership->is_owner)>No</option><option value="1" @selected($membership->is_owner)>Yes</option></select></div><div class="col-12"><button class="btn btn-primary btn-sm">Save membership</button></div>
    </form></td></tr>
  @empty<tr><td colspan="7" class="text-center text-secondary">No institution memberships.</td></tr>@endforelse
  </tbody></table></div><div class="card-footer"><h4>Add institution membership</h4><form method="POST" action="{{ route('platform.users.memberships.store',$user->id) }}" class="row g-2 align-items-end">@csrf
    <div class="col-md-3"><label class="form-label required">Institution</label><select class="form-select" name="tenant_id" required><option value="">Choose institution</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}">{{ $tenant->legal_name }} ({{ $tenant->code }})</option>@endforeach</select></div><div class="col-md-2"><label class="form-label">Employee no.</label><input class="form-control" name="employee_number"></div><div class="col-md-2"><label class="form-label">Job title</label><input class="form-control" name="job_title"></div><div class="col-md-2"><label class="form-label required">Status</label><select class="form-select" name="status"><option value="active">Active</option><option value="pending">Pending</option><option value="inactive">Inactive</option></select></div><div class="col-md-2"><label class="form-label">Joined</label><input type="date" class="form-control" name="joined_at"></div><div class="col-md-1"><label class="form-label">Owner</label><input type="hidden" name="is_owner" value="0"><input type="checkbox" class="form-check-input" name="is_owner" value="1"></div><div class="col-12"><div class="form-hint mb-2">An owner automatically receives the institution-wide Institution Owner role (full institution access).</div><button class="btn btn-primary">Add membership</button></div>
  </form></div></div>
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Branch assignments</h3></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Institution</th><th>Branch</th><th>Primary</th><th>Assigned</th><th>Ended</th><th>Action</th></tr></thead><tbody>
    @forelse($assignments as $assignment)<tr><td>{{ $assignment->tenant_name ?: 'Tenant #'.$assignment->tenant_id }}</td><td>{{ $assignment->branch_name ?? 'Branch #'.$assignment->branch_id }}</td><td>{{ $assignment->is_primary ? 'Yes' : 'No' }}</td><td>{{ $assignment->assigned_at }}</td><td>{{ $assignment->ended_at ?: 'Active' }}</td><td>@if(!$assignment->ended_at)<form method="POST" action="{{ route('platform.users.branches.end',[$user->id,$assignment->id]) }}" onsubmit="return confirm('End this branch assignment?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-warning">End</button></form>@else — @endif</td></tr>
    @empty<tr><td colspan="6" class="text-center text-secondary">No branch assignments.</td></tr>@endforelse
  </tbody></table></div><div class="card-footer"><h4>Assign to branch</h4><form method="POST" action="{{ route('platform.users.branches.store',$user->id) }}" class="row g-2 align-items-end">@csrf
    <div class="col-md-4"><label class="form-label required">Institution</label><select class="form-select" id="branch-tenant" name="tenant_id" required><option value="">Choose institution</option>@foreach($memberships->where('status','active') as $membership)<option value="{{ $membership->tenant_id }}">{{ $membership->tenant_name }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label required">Branch ID</label><select class="form-select" name="branch_id" id="branch-id" required><option value="">Choose branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" data-tenant="{{ $branch->tenant_id }}">{{ $branch->name ?? ('Branch #'.$branch->id) }}</option>@endforeach</select><div class="form-hint">Only branches of the selected institution are available.</div></div>
    <div class="col-md-2"><label class="form-label">Primary</label><input type="hidden" name="is_primary" value="0"><input type="checkbox" name="is_primary" class="form-check-input" value="1"></div><div class="col-md-2"><button class="btn btn-primary" type="submit">Assign branch</button></div>
  </form></div></div>
</div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const tenant = document.getElementById('branch-tenant');
  const branch = document.getElementById('branch-id');
  if (!tenant || !branch) return;
  const refresh = () => {
    branch.value = '';
    for (const option of branch.options) {
      if (!option.value) continue;
      option.hidden = option.dataset.tenant !== tenant.value;
      option.disabled = option.hidden;
    }
  };
  tenant.addEventListener('change', refresh);
  refresh();
});
</script>
@endsection
