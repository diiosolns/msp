<?php

declare(strict_types=1);

namespace App\Services\Access;

use Illuminate\Support\Facades\DB;

/**
 * The one tenant permission resolver. TenantAccess, EffectivePermissionService, the Gate,
 * the sidebar and every module wrapper ask this class, so the menu and the server cannot
 * disagree.
 *
 * Rules (V1):
 * - Only an active user with an active membership of the institution has any permission.
 * - Owners hold every non-platform code; an explicit deny still binds them unless
 *   microfinance_access.owner_bound_by_denies is false (decision D-2).
 * - Explicit deny beats explicit allow and role grants. A deny without a branch applies
 *   everywhere; a branch deny applies to that branch.
 * - Institution-scoped roles assigned without a branch apply in every branch.
 * - Branch-scoped roles apply only in branches with a current assignment (assigned_at <= now,
 *   ended_at null or in the future); one assigned to a specific branch applies only there.
 * - Branch-specific direct grants require a current assignment (owners excepted).
 * - Without a branch, a code is allowed if it is allowed in at least one context; branchIdsFor()
 *   tells callers in which branches.
 */
final class PermissionResolver
{
    /** @var array<string, array> per tenant:user snapshot, for the lifetime of the request */
    private array $cache = [];

    public function allows(int $tenantId, int $userId, string $code, ?int $branchId = null): bool
    {
        $s = $this->snapshot($tenantId, $userId);
        if (!$s['active'] || str_starts_with($code, 'platform.')) {
            return false;
        }
        if ($branchId !== null) {
            return isset($s['branches'][$branchId]) && $this->allowedIn($s, $code, $branchId);
        }
        foreach ($this->contexts($s) as $context) {
            if ($this->allowedIn($s, $code, $context)) {
                return true;
            }
        }
        return false;
    }

    /** @return list<int> branches of the institution in which $code is allowed */
    public function branchIdsFor(int $tenantId, int $userId, string $code): array
    {
        $s = $this->snapshot($tenantId, $userId);
        if (!$s['active']) {
            return [];
        }
        $ids = [];
        foreach (array_keys($s['branches']) as $branchId) {
            if ($this->allowedIn($s, $code, $branchId)) {
                $ids[] = $branchId;
            }
        }
        return $ids;
    }

    /** @return list<int> branches the member works in: all for owners and institution-wide roles, else current assignments */
    public function accessibleBranchIds(int $tenantId, int $userId): array
    {
        $s = $this->snapshot($tenantId, $userId);
        if (!$s['active']) {
            return [];
        }
        if ($s['owner'] || $s['institution_roles']) {
            return array_keys($s['branches']);
        }
        return array_values(array_intersect(array_keys($s['branches']), $s['assigned']));
    }

    /** @return array<string, true> every code allowed in at least one context (for navigation) */
    public function abilities(int $tenantId, int $userId): array
    {
        $s = $this->snapshot($tenantId, $userId);
        $codes = [];
        if (!$s['active']) {
            return $codes;
        }
        foreach ($s['catalogue'] as $code => $_) {
            if ($this->allows($tenantId, $userId, $code)) {
                $codes[$code] = true;
            }
        }
        return $codes;
    }

    /** Owner, or holder of an institution-wide role: works across every branch. */
    public function hasInstitutionWideAccess(int $tenantId, int $userId): bool
    {
        $s = $this->snapshot($tenantId, $userId);
        return $s['active'] && ($s['owner'] || $s['institution_roles']);
    }

    /** Whether $code is allowed institution-wide (not merely in one branch). */
    public function allowsInstitutionWide(int $tenantId, int $userId, string $code): bool
    {
        $s = $this->snapshot($tenantId, $userId);
        return $s['active'] && !str_starts_with($code, 'platform.') && $this->allowedIn($s, $code, null);
    }

    public function isOwner(int $tenantId, int $userId): bool
    {
        $s = $this->snapshot($tenantId, $userId);
        return $s['active'] && $s['owner'];
    }

    public function isActiveMember(int $tenantId, int $userId): bool
    {
        return $this->snapshot($tenantId, $userId)['active'];
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    private function allowedIn(array $s, string $code, ?int $branchId): bool
    {
        if (isset($s['deny'][''][$code]) || ($branchId !== null && isset($s['deny'][$branchId][$code]))) {
            return !$s['owner'] ? false : !config('microfinance_access.owner_bound_by_denies', true);
        }
        if ($s['owner']) {
            return isset($s['catalogue'][$code]);
        }
        if (isset($s['grants'][''][$code])) {
            return true;
        }
        return $branchId !== null && isset($s['grants'][$branchId][$code]);
    }

    /** @return list<?int> null = institution-wide context, then each branch the member may act in */
    private function contexts(array $s): array
    {
        return array_merge([null], $s['owner'] ? array_keys($s['branches']) : $s['assigned']);
    }

    private function snapshot(int $tenantId, int $userId): array
    {
        $key = $tenantId . ':' . $userId;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        // Decision D-41: the system identity holds only the running task's codes, in every branch, and only inside
        // SystemIdentity::within() for that institution. It is never a member, owner or role holder.
        $system = app(\App\Services\Scheduling\SystemIdentity::class);
        if (\App\Services\Scheduling\SystemIdentity::is($userId)) {
            $codes = $system->grantsFor($tenantId);
            $branches = array_fill_keys(DB::table('branch_offices')->where('tenant_id', $tenantId)->orderBy('id')
                ->pluck('id')->map(fn ($id) => (int) $id)->all(), true);
            return $this->cache[$key] = ['active' => $codes !== [], 'owner' => false, 'branches' => $codes !== [] ? $branches : [],
                'assigned' => $codes !== [] ? array_keys($branches) : [], 'grants' => $codes !== [] ? ['' => $codes] : [], 'deny' => [],
                'catalogue' => $codes, 'institution_roles' => $codes !== []];
        }
        $member = DB::table('tenant_users as tu')->join('sys_users as u', 'u.id', '=', 'tu.user_id')
            ->where('tu.tenant_id', $tenantId)->where('tu.user_id', $userId)
            ->where('tu.status', 'active')->where('u.status', 'active')
            ->first(['tu.is_owner']);
        $s = ['active' => $member !== null, 'owner' => (bool) ($member->is_owner ?? false), 'branches' => [], 'assigned' => [],
            'grants' => [], 'deny' => [], 'catalogue' => [], 'institution_roles' => false];
        if (!$s['active']) {
            return $this->cache[$key] = $s;
        }

        $s['branches'] = array_fill_keys(DB::table('branch_offices')->where('tenant_id', $tenantId)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(), true);
        $now = now();
        $s['assigned'] = DB::table('branch_user_assignments')->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where(fn ($q) => $q->whereNull('assigned_at')->orWhere('assigned_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $now))
            ->distinct()->pluck('branch_id')->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => isset($s['branches'][$id]))->values()->all();
        $s['catalogue'] = array_fill_keys(DB::table('sys_permissions')->where('code', 'not like', 'platform.%')->pluck('code')->all(), true);

        $institutionScopes = array_unique(['institution', 'tenant', (string) config('microfinance_access.tenant_scope_value', 'institution')]);
        $branchScopes = array_unique(['branch', (string) config('microfinance_access.branch_scope_value', 'branch')]);
        $roles = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', fn ($j) => $j->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id'))
            ->join('sys_role_permissions as rp', fn ($j) => $j->on('rp.role_id', '=', 'r.id')->on('rp.tenant_id', '=', 'r.tenant_id'))
            ->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)->where('p.code', 'not like', 'platform.%')
            ->get(['p.code', 'r.scope', 'ur.branch_id']);
        foreach ($roles as $g) {
            $scope = (string) $g->scope;
            if ($g->branch_id === null && in_array($scope, $institutionScopes, true)) {
                $s['grants'][''][$g->code] = true;
                $s['institution_roles'] = true;
            } elseif ($g->branch_id !== null) {
                if (in_array((int) $g->branch_id, $s['assigned'], true)) {
                    $s['grants'][(int) $g->branch_id][$g->code] = true;
                }
            } elseif (in_array($scope, $branchScopes, true)) {
                foreach ($s['assigned'] as $b) {
                    $s['grants'][$b][$g->code] = true;
                }
            }
            // Any other scope value (e.g. factory text "Scope 1") grants nothing: fail closed.
        }
        $direct = DB::table('sys_user_permissions as up')->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
            ->where('up.tenant_id', $tenantId)->where('up.user_id', $userId)->where('p.code', 'not like', 'platform.%')
            ->get(['p.code', 'up.effect', 'up.branch_id']);
        foreach ($direct as $d) {
            $branch = $d->branch_id === null ? '' : (int) $d->branch_id;
            $effect = strtolower((string) $d->effect);
            if ($effect === 'deny') {
                $s['deny'][$branch][$d->code] = true;
            } elseif ($effect === 'allow' && ($branch === '' || $s['owner'] || in_array($branch, $s['assigned'], true))) {
                $s['grants'][$branch][$d->code] = true;
            }
            // Unknown effects (e.g. "Effect 1") are ignored: neither allow nor deny.
        }
        return $this->cache[$key] = $s;
    }
}
