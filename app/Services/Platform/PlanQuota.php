<?php

declare(strict_types=1);

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Plan limits (sub_plans.max_branches, max_users, max_clients) at the moment something new is added (Phase 8).
 *
 * The limit comes from the institution's latest active or trialing subscription; zero or no subscription means
 * no limit, as on the usage screen. Decision D-40 (decided, Phase 9C): config('subscriptions.quota_enforcement')
 * defaults to "block": adding a branch, an active staff member or a client beyond the limit, or reactivating a
 * staff member beyond it, is refused with a message. Existing excess is grandfathered: records already above the
 * limit (e.g. created before enforcement, or after a downgrade) are never removed, deactivated or refused for
 * edits; only further additions are refused until usage is below the limit. "report" keeps the pre-V1 behaviour.
 */
final class PlanQuota
{
    public const RESOURCES = ['branches' => 'max_branches', 'users' => 'max_users', 'clients' => 'max_clients'];

    /** @return array{limit:?int,used:int} */
    public function usage(int $tenantId, string $resource): array
    {
        $column = self::RESOURCES[$resource] ?? throw new \InvalidArgumentException("Unknown quota {$resource}");
        $limit = DB::table('sub_subscriptions as s')->join('sub_plans as p', 'p.id', '=', 's.plan_id')
            ->where('s.tenant_id', $tenantId)->whereIn('s.status', ['active', 'trialing'])
            ->orderByDesc('s.id')->value('p.' . $column);
        $used = match ($resource) {
            'branches' => DB::table('branch_offices')->where('tenant_id', $tenantId)->count(),
            'users' => DB::table('tenant_users')->where('tenant_id', $tenantId)->where('status', 'active')->distinct()->count('user_id'),
            'clients' => DB::table('client_profiles')->where('tenant_id', $tenantId)->count(),
        };
        return ['limit' => $limit !== null && (int) $limit > 0 ? (int) $limit : null, 'used' => (int) $used];
    }

    public static function mode(): string
    {
        return config('subscriptions.quota_enforcement', 'block') === 'report' ? 'report' : 'block';
    }

    /** Records above the limit that are kept (grandfathered), per resource; 0 when within the limit or unlimited. */
    public function grandfathered(int $tenantId): array
    {
        $out = [];
        foreach (array_keys(self::RESOURCES) as $resource) {
            ['limit' => $limit, 'used' => $used] = $this->usage($tenantId, $resource);
            $out[$resource] = $limit !== null && $used > $limit ? $used - $limit : 0;
        }
        return $out;
    }

    /** Call inside the creating transaction, before the insert. */
    public function assertCanAdd(int $tenantId, string $resource, int $adding = 1): void
    {
        if (self::mode() !== 'block') {
            return;
        }
        // Serialise additions per institution so two concurrent requests cannot both take the last place.
        DB::table('tenant_institutions')->where('id', $tenantId)->lockForUpdate()->first(['id']);
        ['limit' => $limit, 'used' => $used] = $this->usage($tenantId, $resource);
        if ($limit !== null && $used + $adding > $limit) {
            $label = ['branches' => 'branches', 'users' => 'active staff members', 'clients' => 'clients'][$resource];
            $kept = $used > $limit ? ' Existing records above the limit are kept (grandfathered), but no more can be added.' : '';
            throw ValidationException::withMessages([$resource => "The institution's plan allows {$limit} {$label}; {$used} are in use.{$kept} Ask the platform administrator to change the plan."]);
        }
    }
}
