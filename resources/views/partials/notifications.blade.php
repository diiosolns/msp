{{-- Database-backed notifications, scoped to the selected workspace. --}}
@php
    $navNotificationScope = $mode === 'platform' ? 'platform' : 'tenant';
    $navNotificationCount = 0;
    $navRecentNotifications = collect();
    $navNotificationsAvailable = $viewer && method_exists($viewer, 'notifications')
        && \Illuminate\Support\Facades\Schema::hasTable('notifications')
        && ($navNotificationScope === 'platform' || $tenantId);
    if ($navNotificationsAvailable) {
        $navNotificationQuery = $viewer->notifications()->where('data->scope', $navNotificationScope);
        if ($navNotificationScope === 'tenant') {
            $navNotificationQuery->where('data->tenant_id', (int) $tenantId);
        }
        $navNotificationCount = (clone $navNotificationQuery)->whereNull('read_at')->count();
        $navRecentNotifications = (clone $navNotificationQuery)->latest()->limit(6)->get();
    }
@endphp
<!-- BEGIN NOTIFICATIONS -->
<div class="nav-item dropdown d-none d-md-flex">
    <a href="#" class="nav-link px-0" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Show notifications" aria-expanded="false" title="Notifications">
        <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 5a2 2 0 1 1 4 0a7 7 0 0 1 4 6v3a4 4 0 0 0 2 3H4a4 4 0 0 0 2-3v-3a7 7 0 0 1 4-6"/><path d="M9 17v1a3 3 0 0 0 6 0v-1"/></svg>
        @if($navNotificationCount > 0)<span class="badge bg-red">{{ $navNotificationCount > 99 ? '99+' : $navNotificationCount }}</span>@endif
    </a>
    <div class="dropdown-menu dropdown-menu-arrow dropdown-menu-end dropdown-menu-card" style="width:380px;max-width:95vw">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">Notifications</h3>
                @if($navNotificationCount > 0)<span class="badge bg-red-lt ms-2">{{ $navNotificationCount }} unread</span>@endif
                <button type="button" class="btn-close ms-auto" data-navbar-notifications-close aria-label="Close"></button>
            </div>
            <div class="list-group list-group-flush list-group-hoverable" style="max-height:420px;overflow-y:auto">
                @forelse($navRecentNotifications as $navNotification)
                    @php
                        $navData = $navNotification->data ?? [];
                        $navTitle = data_get($navData, 'title', 'System Notification');
                        $navMessage = data_get($navData, 'message', '');
                        $navUrl = data_get($navData, 'url');
                        $navSafeUrl = is_string($navUrl) && str_starts_with($navUrl, '/') && !str_starts_with($navUrl, '//') && !str_contains($navUrl, '\\') && !preg_match('/[\x00-\x1F\x7F]/', $navUrl);
                        $navUnread = !$navNotification->read_at;
                    @endphp
                    <div class="list-group-item {{ $navUnread ? 'bg-primary-lt' : '' }}">
                        <div class="row align-items-start g-2">
                            <div class="col-auto pt-1"><span class="status-dot {{ $navUnread ? 'status-dot-animated bg-primary' : 'bg-secondary' }} d-block"></span></div>
                            <div class="col text-truncate">
                                @if($navSafeUrl)<a class="text-body fw-semibold d-block text-truncate" href="{{ url($navUrl) }}">{{ $navTitle }}</a>
                                @else<span class="text-body fw-semibold d-block text-truncate">{{ $navTitle }}</span>@endif
                                <div class="text-secondary small text-wrap mt-1">{{ $navMessage }}</div>
                                <div class="text-secondary small mt-1">{{ $navNotification->created_at?->diffForHumans() }}</div>
                            </div>
                            @if($navUnread && \Illuminate\Support\Facades\Route::has('user.notifications.read'))
                                <div class="col-auto">
                                    <form method="POST" action="{{ route('user.notifications.read', $navNotification->id) }}">
                                        @csrf
                                        <input type="hidden" name="scope" value="{{ $navNotificationScope }}">
                                        @if($navNotificationScope === 'tenant')<input type="hidden" name="tenant_id" value="{{ $tenantId }}">@endif
                                        <button type="submit" class="btn btn-icon btn-ghost-primary btn-sm" title="Mark as read" aria-label="Mark as read"><svg xmlns="http://www.w3.org/2000/svg" class="icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 12 4 4L19 6"/></svg></button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="text-center py-4 px-3">
                        <div class="fw-semibold">No notifications</div>
                        <div class="text-secondary small">{{ !$navNotificationsAvailable && $navNotificationScope === 'tenant' && !$tenantId ? 'Select an institution to view notifications.' : "You're all caught up!" }}</div>
                    </div>
                @endforelse
            </div>
            @if($navNotificationCount > 0 && \Illuminate\Support\Facades\Route::has('user.notifications.read-all'))
                <div class="card-footer">
                    <form method="POST" action="{{ route('user.notifications.read-all') }}">
                        @csrf
                        <input type="hidden" name="scope" value="{{ $navNotificationScope }}">
                        @if($navNotificationScope === 'tenant')<input type="hidden" name="tenant_id" value="{{ $tenantId }}">@endif
                        <button type="submit" class="btn btn-outline-primary w-100">Mark all as read</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
<!-- END NOTIFICATIONS -->
