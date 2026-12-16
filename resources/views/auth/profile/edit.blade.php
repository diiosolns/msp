@extends($access['mode'] === 'platform' ? 'layouts.platform' : 'layouts.app')
@section('title', 'Edit Profile')
@section('content')
@include('auth.profile.partials.header', ['pageTitle' => 'Edit profile'])
<div class="page-body">
    <div class="container-xl">
        @if($errors->has('account'))<div class="alert alert-danger" role="alert">{{ $errors->first('account') }}</div>@endif
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card mb-3" id="photo">
                    <div class="card-header"><h3 class="card-title">Profile photo</h3></div>
                    <div class="card-body">
                        @php($photoUrl = \App\Support\Ui\ViewerIdentity::avatarUrl($user))
                        <div class="row g-3 align-items-center">
                            <div class="col-auto">
                                @if($photoUrl)
                                    <span class="avatar avatar-xl" style="background-image: url('{{ $photoUrl }}')" role="img" aria-label="Your profile photo"></span>
                                @else
                                    <span class="avatar avatar-xl bg-primary-lt text-primary" aria-label="No profile photo">{{ \App\Support\Ui\ViewerIdentity::initials($user->name) }}</span>
                                @endif
                            </div>
                            <div class="col">
                                <form method="POST" action="{{ route('profile.photo.store') }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-start">
                                    @csrf
                                    <div class="flex-fill">
                                        <label class="form-label visually-hidden" for="profile-photo">Choose a photo</label>
                                        <input type="file" id="profile-photo" name="photo" required accept="image/png,image/jpeg,image/webp" class="form-control @error('photo', 'photo') is-invalid @enderror">
                                        @error('photo', 'photo')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="form-hint">PNG, JPG or WebP, up to 2 MB. A square photo looks best. It is shown to people in your institutions.</small>
                                    </div>
                                    <button type="submit" class="btn btn-primary">{{ $photoUrl ? 'Replace photo' : 'Upload photo' }}</button>
                                </form>
                                @if($photoUrl)
                                    <form method="POST" action="{{ route('profile.photo.destroy') }}" class="mt-2" onsubmit="return confirm('Remove your profile photo?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Remove photo</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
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
                                    <input placeholder="e.g. Neema Mushi" type="text" id="profile-name" name="name" maxlength="255" autocomplete="name" required value="{{ old('name', $user->name) }}" class="form-control @error('name', 'profile') is-invalid @enderror">
                                    @error('name', 'profile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label required" for="profile-email">Email address</label>
                                    <input placeholder="e.g. neema@example.com" type="email" id="profile-email" name="email" maxlength="255" autocomplete="email" required value="{{ old('email', $user->email) }}" class="form-control @error('email', 'profile') is-invalid @enderror">
                                    @error('email', 'profile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="profile-phone">Phone number</label>
                                    <input placeholder="e.g. 0712345678" type="tel" id="profile-phone" name="phone" maxlength="30" autocomplete="tel" value="{{ old('phone', $user->phone ?? '') }}" class="form-control @error('phone', 'profile') is-invalid @enderror">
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
                        @if($photoUrl)<span class="avatar avatar-lg" style="background-image: url('{{ $photoUrl }}')" role="img" aria-label="Profile photo"></span>@else<span class="avatar avatar-lg bg-blue-lt text-blue">{{ \App\Support\Ui\ViewerIdentity::initials($user->name) }}</span>@endif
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
