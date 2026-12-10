<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserNotificationController extends Controller
{
    private function scopedNotifications(Request $request): MorphMany
    {
        $data = $request->validate([
            'scope' => ['required', 'in:platform,tenant'],
            'tenant_id' => ['required_if:scope,tenant', 'nullable', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $scope = $data['scope'];
        $query = $user->notifications()->where('data->scope', $scope);
        if ($scope === 'platform') {
            abort_unless((bool) $user->is_platform_admin, 403);
        } else {
            $tenantId = (int) $data['tenant_id'];
            abort_unless(DB::table('tenant_users')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->getAuthIdentifier())
                ->where('status', 'active')->exists(), 403);
            $query->where('data->tenant_id', $tenantId);
        }
        return $query;
    }

    public function markAllRead(Request $request)
    {
        $this->scopedNotifications($request)->whereNull('read_at')->update(['read_at' => now()]);
        return back()->with('success', 'All notifications marked as read.');
    }

    public function markRead(Request $request, string $id)
    {
        $this->scopedNotifications($request)->where('id', $id)->firstOrFail()->markAsRead();
        return back();
    }
}
