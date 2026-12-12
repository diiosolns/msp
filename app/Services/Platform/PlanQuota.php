<?php

declare(strict_types=1);

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Plan limits (sub_plans.max_branches, max_users, max_clients) at the moment something new is added (Phase 8).
 *
 * The limit comes from the institution's latest active or trialing subscription; zero or no subscription means
 * no limit, as on the usage screen. config('subscriptions.quota_enforcement'):
 *  - "report" (default, the behaviour before V1): nothing is refused; the usage screen shows who is over;
 *  - "block": adding a branch, an active staff member or a client beyond the limit is refused with a message.
 * Existing records are never removed or deactivated, whatever the mode (decision D‑40).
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

    /** Call inside the creating transaction, before the insert. */
    public function assertCanAdd(int $tenantId, string $resource, int $adding = 1): void
    {
        if (config('subscriptions.quota_enforcement', 'report') !== 'block') {
            return;
        }
        ['limit' => $limit, 'used' => $used] = $this->usage($tenantId, $resource);
        if ($limit !== null && $used + $adding > $limit) {
            $label = ['branches' => 'branches', 'users' => 'active staff members', 'clients' => 'clients'][$resource];
            throw ValidationException::withMessages([$resource => "The institution's plan allows {$limit} {$label}; {$used} are in use. Ask the platform administrator to change the plan."]);
        }
    }
}
