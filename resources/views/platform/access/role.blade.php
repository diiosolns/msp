@extends('layouts.platform')
@section('title', $role ? 'Edit Role' : 'Create Role')
@section('content')
@php($system = $role && (bool) $role->is_system)
@php($target = $role ? route('platform.access.roles.update', [$institution->id, $role->id]) : route('platform.access.roles.store', $institution->id))
<div class="page-header d-print-none"><div class="container-xl"><div class="page-pretitle"><a href="{{ route('platform.access.tenants.show', $institution->id) }}">{{ $institution->legal_name }}</a> / Roles</div>
  <h2 class="page-title">{{ $role ? $role->name : 'Create institution role' }}</h2></div></div>
<div class="page-body"><div class="container-xl">
  @include('platform.access.partials.alerts')
  @if($system)<div class="alert alert-info">System role name and scope are protected. Permission grants can be reviewed and updated.</div>@endif
  <form method="POST" action="{{ $system ? route('platform.access.roles.permissions', [$institution->id, $role->id]) : $target }}">
    @csrf @if($role) @method('PUT') @endif
    <div class="row row-cards"><div class="col-lg-4"><div class="card"><div class="card-header"><h3 class="card-title">Role details</h3></div><div class="card-body">
      <div class="mb-3"><label class="form-label">Role name</label><input name="name" class="form-control" maxlength="255" value="{{ old('name', $role->name ?? '') }}" {{ $system ? 'disabled' : 'required' }}></div>
      <div class="mb-3"><label class="form-label">Scope</label><select name="scope" class="form-select js-searchable-select" {{ $system ? 'disabled' : 'required' }}>
        @foreach($scopes as $scope)<option value="{{ $scope }}" @selected(old('scope', $role->scope ?? $scopes[0]) === $scope)>{{ ucfirst($scope) }}</option>@endforeach
      </select><div class="form-hint">Institution roles apply across the institution; branch roles require a branch assignment.</div></div>
      <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="3" {{ $system ? 'disabled' : '' }}>{{ old('description', $role->description ?? '') }}</textarea></div>
    </div></div></div>
    <div class="col-lg-8"><div class="card"><div class="card-header"><h3 class="card-title">Permission grants</h3></div>
      <div class="card-body"><p class="text-secondary">Only institution permissions are available. Platform permissions cannot be assigned to tenant roles.</p>
      <div class="mb-3"><input type="search" id="permission-checkbox-search" class="form-control" placeholder="Search permissions by code or module" aria-label="Search role permissions"></div>
      <div class="row g-3" id="role-permission-groups">@foreach($permissions as $module => $items)<div class="col-md-6 pa-permission-group"><div class="border rounded p-3 h-100">
        <div class="fw-semibold mb-2">{{ str_replace(['.', '_'], [' / ', ' '], ucfirst($module)) }}</div>
        @foreach($items as $permission)<label class="form-check mb-1 pa-permission-item"><input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked(in_array((int) $permission->id, old('permissions', $selected), true))>
          <span class="form-check-label" title="{{ $permission->description }}">{{ $permission->code }}</span></label>@endforeach
      </div></div>@endforeach</div></div>
      <div class="card-footer d-flex justify-content-between"><a class="btn" href="{{ route('platform.access.tenants.show', $institution->id) }}">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ $role ? 'Save role' : 'Create role' }}</button></div>
    </div></div></div>
  </form>
  @include('platform.access.partials.searchable-selects')
  <script>
  document.getElementById('permission-checkbox-search')?.addEventListener('input', function () {
    const term = this.value.toLowerCase().trim();
    document.querySelectorAll('.pa-permission-group').forEach(group => {
      let visible = 0;
      group.querySelectorAll('.pa-permission-item').forEach(item => {
        const match = !term || item.textContent.toLowerCase().includes(term) ||
          group.querySelector('.fw-semibold').textContent.toLowerCase().includes(term);
        item.hidden = !match; if (match) visible++;
      });
      group.hidden = visible === 0;
    });
  });
  </script>
  @if($role && !$system)<div class="card mt-3"><div class="card-body d-flex justify-content-between align-items-center">
    <div><strong>Delete custom role</strong><div class="text-secondary">Only roles without assignments can be deleted.</div></div>
    <form method="POST" action="{{ route('platform.access.roles.destroy', [$institution->id, $role->id]) }}" onsubmit="return confirm('Delete this role permanently?')">@csrf @method('DELETE')<button class="btn btn-outline-danger">Delete role</button></form>
  </div></div>@endif
</div></div>
@endsection
