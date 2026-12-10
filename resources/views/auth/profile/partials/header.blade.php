<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Account &amp; security</div>
                <h2 class="page-title">{{ $pageTitle ?? 'My profile' }}</h2>
                <div class="text-secondary mt-1">Manage your personal details and review your assigned access.</div>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    @if(request()->routeIs('profile.edit'))
                        <a href="{{ route('profile.show') }}" class="btn btn-outline-secondary">View profile</a>
                    @else
                        <a href="{{ route('profile.edit') }}" class="btn btn-primary">Edit profile &amp; password</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
