@extends('layouts.platform')
@section('title', 'Access & Roles')
@section('content')
<div class="page-header d-print-none"><div class="container-xl">
  <div class="row g-2 align-items-center"><div class="col">
    <div class="page-pretitle">Platform administration</div><h2 class="page-title">Access & Role Management</h2>
    <div class="text-secondary mt-1">Manage every role and permission: institution roles, ownership, user role assignments, direct allow/deny overrides and platform staff roles.</div>
  </div></div>
</div></div>
<div class="page-body"><div class="container-xl">
  @include('platform.access.partials.alerts')
  @include('platform.access.partials.tabs')
  <div class="card mb-3" id="find-user"><div class="card-header"><div><h3 class="card-title">Find a user</h3><p class="card-subtitle">Search any institution user by name or email, then open their roles, ownership, branch access and permission overrides.</p></div></div>
    <div class="card-body">
      <form method="GET" action="{{ route('platform.access.index') }}" class="row g-2 align-items-end">
        <input type="hidden" name="search" value="{{ $search }}">
        <div class="col-md-8"><label class="form-label" for="access-user">Name or email</label><input class="form-control" id="access-user" name="user" maxlength="100" value="{{ $person }}" placeholder="e.g. owner@institution.co.tz"></div>
        <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Find user</button></div>
      </form>
    </div>
    @if($person !== '')
    <div class="table-responsive"><table class="table table-vcenter card-table">
      <thead><tr><th>User</th><th>Institution</th><th>Membership</th><th>Roles</th><th class="text-end">Action</th></tr></thead>
      <tbody>@forelse($people as $row)
        <tr><td><div class="fw-semibold">{{ $row->name }}</div><div class="text-secondary small">{{ $row->email }}</div></td>
          <td>{{ $row->legal_name }}<div class="text-secondary small">{{ $row->code }}</div></td>
          <td><span class="badge {{ $row->status === 'active' ? 'bg-success-lt' : 'bg-warning-lt' }}">{{ ucfirst($row->status) }}</span>@if($row->is_owner) <span class="badge bg-purple-lt">Owner</span>@endif</td>
          <td class="small">{{ implode(', ', $roleNames[$row->tenant_id . ':' . $row->user_id] ?? []) ?: 'No role' }}</td>
          <td class="text-end"><a class="btn btn-sm btn-primary" href="{{ route('platform.access.users.show', [$row->tenant_id, $row->user_id]) }}">Manage access</a></td></tr>
      @empty<tr><td colspan="5" class="text-secondary text-center py-4">No institution user matches “{{ $person }}”.</td></tr>@endforelse</tbody>
    </table></div>
    @endif
  </div>
  <div class="card mb-3"><div class="card-body">
    <form method="GET" action="{{ route('platform.access.index') }}" class="row g-2 align-items-end">
      <div class="col-md-8"><label class="form-label">Find institution</label><input class="form-control" name="search" maxlength="100" value="{{ $search }}" placeholder="Institution name or code"><input type="hidden" name="user" value="{{ $person }}"></div>
      <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Search</button></div>
      <div class="col-md-2"><a href="{{ route('platform.access.index') }}" class="btn w-100">Clear</a></div>
    </form>
  </div></div>
  <div class="card"><div class="table-responsive"><table class="table table-vcenter card-table">
    <thead><tr><th>Institution</th><th>Status</th><th class="text-end">Active users</th><th class="text-end">Roles</th><th class="text-end">Action</th></tr></thead>
    <tbody>@forelse($tenants as $tenant)
      <tr><td><div class="fw-semibold">{{ $tenant->legal_name }}</div><div class="text-secondary small">{{ $tenant->code }}</div></td>
        <td><span class="badge bg-azure-lt">{{ ucfirst($tenant->status) }}</span></td>
        <td class="text-end">{{ number_format($tenant->users_count) }}</td>
        <td class="text-end">{{ number_format($tenant->roles_count) }}</td>
        <td class="text-end"><a class="btn btn-sm btn-primary" href="{{ route('platform.access.tenants.show', $tenant->id) }}">Manage access</a></td></tr>
    @empty<tr><td colspan="5" class="text-secondary text-center py-4">No institutions found.</td></tr>@endforelse</tbody>
  </table></div><div class="card-footer">{{ $tenants->links() }}</div></div>
</div></div>
@endsection
