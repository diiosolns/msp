@extends($access['mode'] === 'platform' ? 'layouts.platform' : 'layouts.app')
@section('title', 'Edit Profile')
@section('content')
@include('auth.profile.partials.header', ['pageTitle' => 'Edit profile'])
<div class="page-body">
    <div class="container-xl">
        @if(session('success'))<div class="alert alert-success" role="alert">{{ session('success') }}</div>@endif
        @if($errors->has('account'))<div class="alert alert-danger" role="alert">{{ $errors->first('account') }}</div>@endif
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card mb-3" id="details">
                    <div class="card-header"><h3 class="card-title">Personal information</h3></div>
                    <form method="POST" action="{{ route('profile.update') }}">
                        @csrf
                        @method('PATCH')
                        <div class="card-body">
                            <p class="text-secondary">Update your contact information. Your roles and access rights cannot be changed here.</p>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label required" for="profile-name">Full name</label>
                                    <input type="text" id="profile-name" name="name" maxlength="255" autocomplete="name" required value="{{ old('name', $user->name) }}" class="form-control @error('name', 'profile') is-invalid @enderror">
                                    @error('name', 'profile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label required" for="profile-email">Email address</label>
                                    <input type="email" id="profile-email" name="email" maxlength="255" autocomplete="email" required value="{{ old('email', $user->email) }}" class="form-control @error('email', 'profile') is-invalid @enderror">
                                    @error('email', 'profile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="profile-phone">Phone number</label>
                                    <input type="tel" id="profile-phone" name="phone" maxlength="30" autocomplete="tel" value="{{ old('phone', $user->phone ?? '') }}" class="form-control @error('phone', 'profile') is-invalid @enderror">
                                    @error('phone', 'profile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </div>
                        <div class="card-footer text-end"><button type="submit" class="btn btn-primary">Save profile changes</button></div>
                    </form>
                </div>
                <div class="card mb-3" id="password">
                    <div class="card-header"><h3 class="card-title">Change password</h3></div>
                    <form method="POST" action="{{ route('profile.password.update') }}">
                        @csrf
                        @method('PUT')
                        <div class="card-body">
                            <p class="text-secondary">Confirm your current password before setting a new one.</p>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="current-password" class="form-label required">Current password</label>
                                    <input id="current-password" type="password" name="current_password" autocomplete="current-password" required class="form-control @error('current_password', 'password') is-invalid @enderror">
                                    @error('current_password', 'password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label for="new-password" class="form-label required">New password</label>
                                    <input id="new-password" type="password" name="password" autocomplete="new-password" required class="form-control @error('password', 'password') is-invalid @enderror">
                                    @error('password', 'password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label for="password-confirmation" class="form-label required">Confirm new password</label>
                                    <input id="password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" required class="form-control">
                                </div>
                            </div>
                            <div class="form-hint mt-3">Use a strong password. The application applies its configured password policy.</div>
                        </div>
                        <div class="card-footer text-end"><button type="submit" class="btn btn-primary">Update password</button></div>
                    </form>
                </div>
                @include('auth.profile.partials.access')
            </div>
            <div class="col-lg-4">
                <div class="card mb-3"><div class="card-body">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="avatar avatar-lg bg-blue-lt text-blue">{{ mb_strtoupper(mb_substr(trim($user->name ?: 'U'), 0, 2)) }}</span>
                        <div><h3 class="mb-0">{{ $user->name }}</h3><div class="text-secondary small">{{ $user->email }}</div></div>
                    </div>
                    <h3 class="card-title">Account summary</h3>
                    <div class="mb-2"><span class="text-secondary">Account status</span><div>{{ ucfirst($user->status ?? 'Active') }}</div></div>
                    <div class="mb-2"><span class="text-secondary">Access type</span><div>{{ $access['isPlatformAdmin'] ? 'Platform administrator' : ($access['isOwner'] ? 'Institution owner' : 'Institution user') }}</div></div>
                    @if($access['institution'])<div><span class="text-secondary">Institution</span><div>{{ $access['institution']->legal_name }}</div></div>@endif
                </div></div>
                <div class="card"><div class="card-body">
                    <h3 class="card-title">Account safety</h3>
                    <p class="text-secondary mb-0">Never share your password. If you suspect unauthorized access, change your password and contact your system administrator.</p>
                </div></div>
            </div>
        </div>
    </div>
</div>
@endsection
