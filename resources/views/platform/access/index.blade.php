@extends('layouts.platform')
@section('title', 'Access & Roles')
@section('content')
<div class="page-header d-print-none"><div class="container-xl">
  <div class="row g-2 align-items-center"><div class="col">
    <div class="page-pretitle">Platform administration</div><h2 class="page-title">Access & Role Management</h2>
    <div class="text-secondary mt-1">Manage institution roles, ownership, user assignments and direct permission overrides.</div>
  </div></div>
</div></div>
<div class="page-body"><div class="container-xl">
  @include('platform.access.partials.alerts')
  <div class="card mb-3"><div class="card-body">
    <form method="GET" action="{{ route('platform.access.index') }}" class="row g-2 align-items-end">
      <div class="col-md-8"><label class="form-label">Find institution</label><input class="form-control" name="search" maxlength="100" value="{{ $search }}" placeholder="Institution name or code"></div>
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
