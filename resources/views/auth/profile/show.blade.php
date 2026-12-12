@extends($access['mode'] === 'platform' ? 'layouts.platform' : 'layouts.app')
@section('title', 'My Profile')
@section('content')
@include('auth.profile.partials.header', ['pageTitle' => 'My profile'])
<div class="page-body">
    <div class="container-xl">
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3">
                            @if($photoUrl = \App\Support\Ui\ViewerIdentity::avatarUrl($user))<span class="avatar avatar-xl" style="background-image: url('{{ $photoUrl }}')" role="img" aria-label="Profile photo"></span>@else<span class="avatar avatar-xl bg-blue-lt text-blue">{{ \App\Support\Ui\ViewerIdentity::initials($user->name) }}</span>@endif
                            <div class="flex-fill">
                                <h2 class="mb-1">{{ $user->name }}</h2>
                                <div class="text-secondary">{{ $user->email }}</div>
                                <div class="mt-2"><span class="badge {{ ($user->status ?? 'active') === 'active' ? 'bg-green-lt' : 'bg-secondary-lt' }}">{{ ucfirst($user->status ?? 'Active') }}</span></div>
                            </div>
                        </div>
                    </div>
                </div>
                {{-- Replaces the sample social-activity timeline with real access information. --}}
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">My account overview</h3></div>
                    <div class="card-body">
                        <ul class="timeline mb-0">
                            <li class="timeline-event">
                                <div class="timeline-event-icon bg-blue-lt text-blue"><span class="fw-bold">1</span></div>
                                <div class="card timeline-event-card"><div class="card-body">
                                    <h4>Account identity</h4>
                                    <p class="text-secondary mb-0">{{ $user->name }} &middot; {{ $user->email }}</p>
                                </div></div>
                            </li>
                            <li class="timeline-event">
                                <div class="timeline-event-icon bg-green-lt text-green"><span class="fw-bold">2</span></div>
                                <div class="card timeline-event-card"><div class="card-body">
                                    <h4>Access level</h4>
                                    <p class="text-secondary mb-0">{{ $access['isPlatformAdmin'] ? 'Platform administrator' : ($access['isOwner'] ? 'Institution owner' : ($access['membership'] ? 'Institution user' : 'Standard account')) }}</p>
                                </div></div>
                            </li>
                            <li class="timeline-event">
                                <div class="timeline-event-icon bg-azure-lt text-azure"><span class="fw-bold">3</span></div>
                                <div class="card timeline-event-card"><div class="card-body">
                                    <h4>Assigned access</h4>
                                    <p class="text-secondary mb-0">{{ count($access['roles']) }} role assignment(s) &middot; {{ count($access['branches']) }} branch(es) &middot; {{ $access['permissionCount'] }} configured permission code(s)</p>
                                </div></div>
                            </li>
                        </ul>
                    </div>
                </div>
                @include('auth.profile.partials.access')
            </div>
            <div class="col-lg-4">
                <div class="card mb-3"><div class="card-body">
                    <h3 class="card-title">Basic info</h3>
                    <dl class="row mb-0">
                        <dt class="col-5 text-secondary">Full name</dt><dd class="col-7">{{ $user->name }}</dd>
                        <dt class="col-5 text-secondary">Email</dt><dd class="col-7 text-break">{{ $user->email }}</dd>
                        <dt class="col-5 text-secondary">Phone</dt><dd class="col-7">{{ $user->phone ?: 'Not provided' }}</dd>
                        <dt class="col-5 text-secondary">User ID</dt><dd class="col-7">{{ $user->getAuthIdentifier() }}</dd>
                        <dt class="col-5 text-secondary">Joined</dt><dd class="col-7">{{ $user->created_at ? $user->created_at->format('d M Y') : '—' }}</dd>
                        <dt class="col-5 text-secondary">Last login</dt><dd class="col-7">{{ $user->last_login_at ? \Illuminate\Support\Carbon::parse($user->last_login_at)->format('d M Y, H:i') : '—' }}</dd>
                    </dl>
                </div></div>
                <div class="card mb-3"><div class="card-body">
                    <h3 class="card-title">Security</h3>
                    <p class="text-secondary">Update your password regularly and keep your sign-in details private.</p>
                    <div class="mb-3"><span class="text-secondary">Password last changed</span><div class="fw-medium">{{ $user->password_changed_at ? \Illuminate\Support\Carbon::parse($user->password_changed_at)->format('d M Y, H:i') : 'Not recorded' }}</div></div>
                    <div class="mb-3"><span class="text-secondary">Two-factor sign-in</span><div class="fw-medium">{{ $user->two_factor_confirmed_at ? 'On since '.$user->two_factor_confirmed_at->format('d M Y') : 'Off' }}</div></div>
                    <a href="{{ route('profile.edit') }}#password" class="btn btn-outline-primary w-100 mb-2">Change password</a>
                    <a href="{{ route('profile.two-factor') }}" class="btn btn-outline-primary w-100">{{ $user->two_factor_confirmed_at ? 'Manage two-factor sign-in' : 'Set up two-factor sign-in' }}</a>
                </div></div>
                <div class="card"><div class="card-body">
                    <h3 class="card-title">About access rights</h3>
                    <p class="text-secondary mb-0">Roles and permissions are assigned by your institution or platform administrator. Contact an administrator if you need additional access.</p>
                </div></div>
            </div>
        </div>
    </div>
</div>
@endsection
