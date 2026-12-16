@extends('layouts.app')
@section('title',$user ? 'Edit Platform User' : 'Create Platform User')
@section('content')
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-lg-9">
  <div class="page-header mb-3"><h2 class="page-title">{{ $user ? 'Edit user: '.$user->name : 'Create platform user' }}</h2></div>
  @include('platform.users.partials.alerts')
  <form method="POST" action="{{ $user ? route('platform.users.update',$user->id) : route('platform.users.store') }}">@csrf @if($user) @method('PUT') @endif
  <div class="card"><div class="card-header"><h3 class="card-title">User identity and access</h3></div><div class="card-body"><div class="row g-3">
    <div class="col-md-6"><label class="form-label required">Full name</label><input placeholder="e.g. Neema Mushi" name="name" required maxlength="255" class="form-control @error('name') is-invalid @enderror" value="{{ old('name',$user->name ?? '') }}">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-6"><label class="form-label required">Email</label><input placeholder="e.g. neema@example.com" name="email" type="email" required class="form-control @error('email') is-invalid @enderror" value="{{ old('email',$user->email ?? '') }}">@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-6"><label class="form-label">Phone</label><input placeholder="e.g. 0712345678" name="phone" class="form-control" value="{{ old('phone',$user->phone ?? '') }}"></div>
    <div class="col-md-6"><label class="form-label required">Account status</label><select name="status" class="form-select" required>@foreach(['active','inactive','suspended','pending'] as $status)<option value="{{ $status }}" @selected(old('status',$user->status ?? 'active')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
    <div class="col-md-6"><label class="form-label {{ $user ? '' : 'required' }}">{{ $user ? 'New password (leave blank to keep)' : 'Password' }}</label><input type="password" name="password" class="form-control" {{ $user ? '' : 'required' }} minlength="12" autocomplete="new-password"><div class="form-hint">At least 12 characters.</div></div>
    <div class="col-md-6"><label class="form-label {{ $user ? '' : 'required' }}">Confirm password</label><input type="password" name="password_confirmation" class="form-control" {{ $user ? '' : 'required' }} autocomplete="new-password"></div>
    <div class="col-12"><input type="hidden" name="is_platform_admin" value="0"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_platform_admin" value="1" @checked((bool)old('is_platform_admin',$user->is_platform_admin ?? false))><span class="form-check-label">Grant platform administrator access</span></label><div class="form-hint">Platform administrators can manage users across institutions. Grant only to trusted personnel.</div></div>
  </div></div><div class="card-footer text-end"><a href="{{ $user ? route('platform.users.show',$user->id) : route('platform.users.index') }}" class="btn">Cancel</a><button class="btn btn-primary" type="submit">{{ $user ? 'Save changes' : 'Create user' }}</button></div></div>
  </form>
</div></div></div></div>
@endsection
