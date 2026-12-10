<?php

namespace App\Services\Platform;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlatformSubscriptionUsageService
{
    private function countFor(int $tenantId, string $resource): ?int
    {
        $map = config("platform_subscription_usage.resources.{$resource}");
        if (!is_array($map) || empty($map['table'])) return null;
        $table = $map['table'];
        $tenantColumn = $map['tenant_column'] ?? 'tenant_id';
        $distinctColumn = $map['distinct_column'] ?? 'id';
        $activeColumn = $map['active_column'] ?? null;
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $tenantColumn) || !Schema::hasColumn($table, $distinctColumn)) return null;
        if ($activeColumn && !Schema::hasColumn($table, $activeColumn)) return null;
        $q = DB::table($table)->where($tenantColumn, $tenantId);
        if ($activeColumn && !empty($map['active_values'])) $q->whereIn($activeColumn, $map['active_values']);
        return (int)$q->distinct()->count($distinctColumn);
    }

    public function report(?string $search): LengthAwarePaginator
    {
        $q = DB::table('tenant_institutions as t')
            ->leftJoin('sub_subscriptions as s', function ($join) {
                // Latest active/trial subscription, determined by max ID subquery below.
                $join->on('s.tenant_id', '=', 't.id')->whereRaw("s.id = (SELECT MAX(s2.id) FROM sub_subscriptions s2 WHERE s2.tenant_id = t.id AND s2.status IN ('active', 'trialing'))");
            })
            ->leftJoin('sub_plans as p', 'p.id', '=', 's.plan_id')
            ->select('t.id as tenant_id', 't.code as tenant_code', 't.legal_name as tenant_name',
                's.id as subscription_id', 's.status as subscription_status', 's.ends_at',
                'p.name as plan_name', 'p.max_branches', 'p.max_users', 'p.max_clients');
        if ($search) $q->where(fn($inner) => $inner->where('t.legal_name', 'like', "%{$search}%")->orWhere('t.code', 'like', "%{$search}%"));
        $page = $q->orderBy('t.legal_name')->paginate(15)->withQueryString();
        $page->getCollection()->transform(function ($row) {
            foreach (['branches', 'users', 'clients'] as $resource) {
                $row->{$resource . '_used'} = $this->countFor((int)$row->tenant_id, $resource);
                $limit = $row->{'max_' . $resource};
                // Convention: zero/null means unlimited; change if your product uses another convention.
                $row->{$resource . '_limit'} = $limit !== null && (int)$limit > 0 ? (int)$limit : null;
                $row->{$resource . '_over'} = $row->{$resource . '_used'} !== null && $row->{$resource . '_limit'} !== null
                    && $row->{$resource . '_used'} > $row->{$resource . '_limit'};
            }
            return $row;
        });
        return $page;
    }
}
