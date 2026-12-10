<?php

namespace App\Services\Platform;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PlatformSubscriptionExpiryService
{
    public function report(int $days, string $scope): LengthAwarePaginator
    {
        $now = now();
        $cutoff = $now->copy()->addDays($days);
        $q = DB::table('sub_subscriptions as s')
            ->join('tenant_institutions as t', 't.id', '=', 's.tenant_id')
            ->join('sub_plans as p', 'p.id', '=', 's.plan_id')
            ->select('s.*', 't.legal_name as tenant_name', 'p.name as plan_name')
            ->whereIn('s.status', ['active', 'trialing', 'past_due'])
            ->whereNotNull('s.ends_at');
        if ($scope === 'overdue') {
            $q->where('s.ends_at', '<', $now);
        } else {
            $q->where('s.ends_at', '>=', $now)->where('s.ends_at', '<=', $cutoff);
        }
        return $q->orderBy('s.ends_at')->paginate(20)->withQueryString();
    }
}
