@extends('layouts.platform')
@section('title', 'Roles & Permissions')
@section('content')
<div class="page-header d-print-none"><div class="container-xl">
  <div class="row g-2 align-items-center"><div class="col">
    <div class="page-pretitle">Access &amp; Roles</div><h2 class="page-title">Roles &amp; permissions</h2>
    <div class="text-secondary mt-1">Every role and permission the system has: platform staff roles, the role templates each institution receives, and the full permission catalogue.</div>
  </div></div>
</div></div>
<div class="page-body"><div class="container-xl">
  @include('platform.access.partials.alerts')
  @include('platform.access.partials.tabs')

  <div class="row row-cards mb-3">
    <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Permission codes</div><div class="h1 mb-0">{{ number_format(count($catalogue)) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Platform roles</div><div class="h1 mb-0">{{ count($platformRoles) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Institution role templates</div><div class="h1 mb-0">{{ count($institutionRoles) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Custom institution roles</div><div class="h1 mb-0">{{ number_format($customRoles) }}</div></div></div></div>
  </div>

  <div class="card mb-3" id="platform-roles">
    <div class="card-header"><div><h3 class="card-title">Platform roles</h3><p class="card-subtitle">Platform pages open only through these roles. Assign or remove them on a platform staff member's page.</p></div></div>
    <div class="table-responsive"><table class="table table-vcenter card-table">
      <thead><tr><th>Role</th><th class="text-end">Permissions</th><th>Held by</th><th class="w-1"></th></tr></thead>
      <tbody>@foreach($platformRoles as $name => $role)
        <tr><td class="fw-semibold">{{ $name }}</td>
          <td class="text-end">{{ count($role['codes']) }}</td>
          <td>@forelse($role['holders'] as $holder)
              @can('platform.users.view')<a href="{{ route('platform.users.show', $holder->id) }}#platform-roles" class="badge bg-blue-lt me-1 mb-1">{{ $holder->name }}</a>@else<span class="badge bg-blue-lt me-1 mb-1">{{ $holder->name }}</span>@endcan
            @empty<span class="text-secondary">Nobody</span>@endforelse</td>
          <td><button class="btn btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#platform-role-{{ $loop->index }}">Permissions</button></td></tr>
        <tr class="collapse" id="platform-role-{{ $loop->index }}"><td colspan="4"><div class="d-flex flex-wrap gap-1">@foreach($role['codes'] as $code)<code class="small">{{ $code }}</code>@endforeach</div></td></tr>
      @endforeach</tbody>
    </table></div>
    @can('platform.users.assign_roles')
    <div class="card-footer"><form method="GET" action="" class="row g-2 align-items-end" onsubmit="if(this.staff.value){window.location=this.staff.value+'#platform-roles';}return false;">
      <div class="col-md-6"><label class="form-label" for="staff">Assign a platform role to</label><select class="form-select" id="staff" name="staff"><option value="">Choose platform staff member</option>@foreach($staff as $member)<option value="{{ route('platform.users.show', $member->id) }}">{{ $member->name }} ({{ $member->email }})</option>@endforeach</select></div>
      <div class="col-md-3"><button class="btn btn-primary" type="submit">Open staff roles</button></div>
    </form></div>
    @endcan
  </div>

  <div class="card mb-3" id="institution-roles">
    <div class="card-header"><div><h3 class="card-title">Institution role templates</h3><p class="card-subtitle">Every institution receives these roles. Change one institution's copy, create custom roles and assign them to users under <a href="{{ route('platform.access.index') }}">Institutions &amp; users</a>.</p></div></div>
    <div class="table-responsive"><table class="table table-vcenter card-table">
      <thead><tr><th>Role</th><th>Scope</th><th class="text-end">Permissions</th><th class="text-end">Assignments (all institutions)</th><th class="w-1"></th></tr></thead>
      <tbody>@foreach($institutionRoles as $name => $role)
        <tr><td class="fw-semibold">{{ $name }}@if($name === 'Institution Owner')<div class="text-secondary small">Granted automatically to every institution owner</div>@endif</td>
          <td><span class="badge bg-azure-lt">{{ ucfirst($role['scope']) }}</span></td>
          <td class="text-end">{{ count($role['codes']) }}</td>
          <td class="text-end">{{ number_format($role['assignments']) }}</td>
          <td><button class="btn btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#institution-role-{{ $loop->index }}">Permissions</button></td></tr>
        <tr class="collapse" id="institution-role-{{ $loop->index }}"><td colspan="5"><div class="d-flex flex-wrap gap-1">@foreach($role['codes'] as $code)<code class="small">{{ $code }}</code>@endforeach</div></td></tr>
      @endforeach</tbody>
    </table></div>
  </div>

  <div class="card" id="permissions">
    <div class="card-header"><div><h3 class="card-title">Permission catalogue</h3><p class="card-subtitle">All {{ number_format(count($catalogue)) }} permission codes by module, with the roles that include each one.</p></div></div>
    <div class="card-body border-bottom"><input class="form-control" id="permission-filter" type="search" placeholder="Filter by code, description or role" autocomplete="off"></div>
    <div class="accordion accordion-flush" id="permission-modules">
      @foreach($modules as $module => $codes)
      <div class="accordion-item" data-module>
        <div class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#module-{{ $loop->index }}">
          <span class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $module)) }}</span><span class="badge bg-secondary-lt ms-2">{{ count($codes) }}</span></button></div>
        <div id="module-{{ $loop->index }}" class="accordion-collapse collapse"><div class="table-responsive"><table class="table table-sm table-vcenter card-table mb-0">
          <thead><tr><th>Code</th><th>Description</th><th>Included in</th></tr></thead>
          <tbody>@foreach($codes as $code => $item)
            <tr data-permission="{{ strtolower($code . ' ' . $item['description'] . ' ' . implode(' ', $item['roles'])) }}"><td><code>{{ $code }}</code></td><td>{{ $item['description'] }}</td>
              <td class="small">{{ implode(', ', $item['roles']) ?: '—' }}</td></tr>
          @endforeach</tbody>
        </table></div></div>
      </div>
      @endforeach
    </div>
  </div>
</div></div>
<script>
document.getElementById('permission-filter')?.addEventListener('input', function () {
  const term = this.value.trim().toLowerCase();
  document.querySelectorAll('#permission-modules [data-module]').forEach(function (module) {
    let hits = 0;
    module.querySelectorAll('tr[data-permission]').forEach(function (row) {
      const show = term === '' || row.dataset.permission.includes(term);
      row.classList.toggle('d-none', !show);
      if (show) hits++;
    });
    module.classList.toggle('d-none', term !== '' && hits === 0);
    const panel = module.querySelector('.accordion-collapse');
    if (term !== '' && hits > 0) panel.classList.add('show'); else if (term === '') panel.classList.remove('show');
  });
});
</script>
@endsection
