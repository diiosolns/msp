@extends('layouts.app')
@section('title','Platform Users')
@section('content')
<div class="page-body"><div class="container-xl">
  <div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Platform users</h2><div class="text-secondary">Manage platform administrators and user identities across institutions</div></div><div class="col-auto ms-auto"><a href="{{ route('platform.users.create') }}" class="btn btn-primary">Add user</a></div></div></div>
  @include('platform.users.partials.alerts')
  <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('platform.users.index') }}" class="row g-2 align-items-end">
    <div class="col-md-6"><label class="form-label">Search</label><input class="form-control" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, email or phone"></div>
    <div class="col-md-2"><label class="form-label">Status</label><select class="form-select" name="status"><option value="">All statuses</option>@foreach(['active','inactive','suspended','pending'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label">Platform role</label><select class="form-select" name="admin"><option value="">All</option><option value="1" @selected(($filters['admin'] ?? '')==='1')>Admin</option><option value="0" @selected(($filters['admin'] ?? '')==='0')>Standard</option></select></div>
    <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline-secondary" href="{{ route('platform.users.index') }}">Clear</a></div>
  </form></div></div>
  <div class="card"><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>User</th><th>Contact</th><th>Platform access</th><th>Status</th><th>Last login</th><th class="w-1">Actions</th></tr></thead><tbody>
    @forelse($users as $user)<tr><td><div class="fw-bold">{{ $user->name }}</div><div class="text-secondary small">#{{ $user->id }}</div></td><td><div>{{ $user->email }}</div><div class="text-secondary small">{{ $user->phone ?: '—' }}</div></td><td>@if($user->is_platform_admin)<span class="badge bg-purple-lt">Administrator</span>@else<span class="badge bg-secondary-lt">Standard user</span>@endif</td><td><span class="badge {{ $user->status==='active' ? 'bg-success-lt' : 'bg-warning-lt' }}">{{ ucfirst($user->status) }}</span></td><td>{{ $user->last_login_at ? \Illuminate\Support\Carbon::parse($user->last_login_at)->format('d M Y H:i') : 'Never' }}</td><td><div class="btn-list flex-nowrap"><a class="btn btn-sm" href="{{ route('platform.users.show',$user->id) }}">View</a><a class="btn btn-sm" href="{{ route('platform.users.edit',$user->id) }}">Edit</a></div></td></tr>
    @empty<tr><td colspan="6" class="text-center text-secondary py-5">No users found.</td></tr>@endforelse
  </tbody></table></div><div class="card-footer">{{ $users->links() }}</div></div>
</div></div>
@endsection
