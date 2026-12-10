@extends('layouts.platform')
@section('title', 'Institution Access')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2">
  <div class="col"><div class="page-pretitle"><a href="{{ route('platform.access.index') }}">Access & Roles</a> / {{ $institution->code }}</div>
  <h2 class="page-title">{{ $institution->legal_name }}</h2><div class="text-secondary mt-1">Institution-level and branch-level access management</div></div>
  <div class="col-auto"><a class="btn btn-primary" href="{{ route('platform.access.roles.create', $institution->id) }}">Create role</a></div>
</div></div></div>
<div class="page-body"><div class="container-xl">
  @include('platform.access.partials.alerts')
  <div class="row row-cards">
    <div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Institution roles</h3><span class="badge bg-secondary-lt ms-auto">{{ $roles->count() }} roles</span></div>
      <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Role</th><th>Scope</th><th>Type</th><th class="text-end">Permissions</th><th class="text-end">Assignments</th><th></th></tr></thead>
      <tbody>@forelse($roles as $role)<tr>
        <td><div class="fw-semibold">{{ $role->name }}</div><div class="small text-secondary">{{ $role->description }}</div></td>
        <td><span class="badge bg-blue-lt">{{ ucfirst($role->scope) }}</span></td>
        <td>{{ $role->is_system ? 'System' : 'Custom' }}</td><td class="text-end">{{ $role->permissions_count }}</td><td class="text-end">{{ $role->assignments_count }}</td>
        <td class="text-end"><a class="btn btn-sm" href="{{ route('platform.access.roles.edit', [$institution->id, $role->id]) }}">{{ $role->is_system ? 'Permissions' : 'Edit' }}</a></td>
      </tr>@empty<tr><td colspan="6" class="text-center text-secondary py-4">No roles. Run the existing tenant role seeder to initialize defaults.</td></tr>@endforelse</tbody>
      </table></div></div></div>
    <div class="col-12"><div class="card"><div class="card-header"><h3 class="card-title">Institution members</h3><span class="text-secondary ms-auto">Select a user to manage access</span></div>
      <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>User</th><th>Job title</th><th>Status</th><th>Owner</th><th class="text-end">Action</th></tr></thead><tbody>
      @forelse($members as $member)<tr><td><div class="fw-semibold">{{ $member->name }}</div><div class="small text-secondary">{{ $member->email }}</div></td>
        <td>{{ $member->job_title ?: '—' }}</td><td><span class="badge {{ $member->status === 'active' ? 'bg-success-lt' : 'bg-secondary-lt' }}">{{ $member->status }}</span></td>
        <td>{{ $member->is_owner ? 'Yes' : 'No' }}</td>
        <td class="text-end"><a class="btn btn-sm btn-primary" href="{{ route('platform.access.users.show', [$institution->id, $member->user_id]) }}">Manage user</a></td></tr>
      @empty<tr><td colspan="5" class="text-center text-secondary py-4">No institution members found.</td></tr>@endforelse</tbody></table></div>
      <div class="card-footer">{{ $members->links() }}</div>
    </div></div>
  </div>
</div></div>
@endsection
