<?php

declare(strict_types=1);

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/**
 * Tenant permission inheritance: roles grant permissions automatically;
 * direct denies override all grants, and direct allows add permissions.
 *
 * Important: integrate allows() into the application's existing runtime
 * TenantAccess/policies; showing the matrix alone does not enforce access.
 */
final class TenantEffectivePermissionService
{
    /**
     * @return array{active:bool,branch_id:?int,permissions:Collection,allowed:int,denied:int,unassigned:int}
     */
    public function resolve(int $tenantId, int $userId, ?int $branchId = null): array
    {
        $member = DB::table('tenant_users')
            ->where('tenant_id', $tenantId)->where('user_id', $userId)->first();
        $active = $member !== null && ($member->status ?? null) === 'active';
        // Existing tenant_users.is_owner marks an institution owner. Owners
        // inherit the tenant catalogue, but explicit deny overrides still win.
        $isOwner = $active && (bool) ($member->is_owner ?? false);

        if ($branchId !== null) {
            $branchExists = DB::table('branch_offices')
                ->where('tenant_id', $tenantId)->where('id', $branchId)->exists();
            abort_unless($branchExists, 404, 'Branch not found in institution.');
        }

        $catalog = DB::table('sys_permissions')->where('code', 'not like', 'platform.%')
            ->orderBy('module')->orderBy('code')->get(['id', 'code', 'module', 'description']);

        $roleSources = collect();
        $direct = collect();
        if ($active) {
            // Branch roles are only valid for the selected branch while the user
            // still has an active assignment to that branch.
            $roleSources = DB::table('sys_user_roles as ur')
                ->join('sys_roles as r', function ($join): void {
                    $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
                })
                ->join('sys_role_permissions as rp', function ($join): void {
                    $join->on('rp.role_id', '=', 'r.id')->on('rp.tenant_id', '=', 'r.tenant_id');
                })
                ->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
                ->where('p.code', 'not like', 'platform.%')
                ->where(function ($q) use ($tenantId, $userId, $branchId): void {
                    $q->where(function ($institution): void {
                        $institution->where('r.scope', config('platform_access.tenant_role_scope', 'institution'))
                            ->whereNull('ur.branch_id');
                    });
                    if ($branchId !== null) {
                        $q->orWhere(function ($branch) use ($tenantId, $userId, $branchId): void {
                            $branch->where('r.scope', config('platform_access.branch_role_scope', 'branch'))
                                ->where('ur.branch_id', $branchId)
                                ->whereExists(function ($assigned) use ($tenantId, $userId, $branchId): void {
                                    $assigned->selectRaw('1')->from('branch_user_assignments as ba')
                                        ->where('ba.tenant_id', $tenantId)
                                        ->where('ba.user_id', $userId)
                                        ->where('ba.branch_id', $branchId)
                                        ->whereNull('ba.ended_at');
                                });
                        });
                    }
                })
                ->get(['p.id as permission_id', 'r.name as role_name', 'r.scope as role_scope']);

            $direct = DB::table('sys_user_permissions as up')
                ->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
                ->where('up.tenant_id', $tenantId)->where('up.user_id', $userId)
                ->where('p.code', 'not like', 'platform.%')
                ->where(function ($q) use ($tenantId, $userId, $branchId, $isOwner): void {
                    $q->whereNull('up.branch_id');
                    if ($branchId !== null) {
                        $q->orWhere(function ($branch) use ($tenantId, $userId, $branchId, $isOwner): void {
                            $branch->where('up.branch_id', $branchId);
                            if (!$isOwner) {
                                $branch->whereExists(function ($assigned) use ($tenantId, $userId, $branchId): void {
                                    $assigned->selectRaw('1')->from('branch_user_assignments as ba')
                                        ->where('ba.tenant_id', $tenantId)->where('ba.user_id', $userId)
                                        ->where('ba.branch_id', $branchId)->whereNull('ba.ended_at');
                                });
                            }
                        });
                    }
                })
                ->get(['up.id', 'up.permission_id', 'up.effect', 'up.branch_id']);
        }

        $sourcesByPermission = $roleSources->groupBy('permission_id');
        $directByPermission = $direct->groupBy('permission_id');
        $counts = ['allowed' => 0, 'denied' => 0, 'unassigned' => 0];

        $rows = $catalog->map(function ($permission) use ($active, $isOwner, $sourcesByPermission, $directByPermission, &$counts): object {
            $roles = $sourcesByPermission->get($permission->id, collect())
                ->pluck('role_name')->unique()->values()->all();
            $overrides = $directByPermission->get($permission->id, collect());
            $denies = $overrides->where('effect', 'deny');
            $allows = $overrides->where('effect', 'allow');

            // Explicit deny wins over any allow and any inherited role grant.
            $status = !$active ? 'denied' : ($denies->isNotEmpty() ? 'denied'
                : (($isOwner || $allows->isNotEmpty() || count($roles) > 0) ? 'allowed' : 'unassigned'));
            $counts[$status]++;

            return (object) [
                'id' => (int) $permission->id,
                'code' => $permission->code,
                'module' => $permission->module,
                'description' => $permission->description,
                'roles' => $roles,
                'status' => $status,
                'has_direct_allow' => $allows->isNotEmpty(),
                'has_direct_deny' => $denies->isNotEmpty(),
                'overrides' => $overrides,
            ];
        });

        return [
            'active' => $active, 'is_owner' => $isOwner, 'branch_id' => $branchId, 'permissions' => $rows,
            'allowed' => $counts['allowed'], 'denied' => $counts['denied'],
            'unassigned' => $counts['unassigned'],
        ];
    }

    /**
     * Returns the user's effective ability for a specific institution/branch.
     * Uses the same deny-wins rules as the sidebar and role management UI.
     */
    public function allows(int $tenantId, int $userId, string $permissionCode, ?int $branchId = null): bool
    {
        if (str_starts_with($permissionCode, 'platform.')) {
            return false;
        }
        $state = $this->resolve($tenantId, $userId, $branchId);
        return $state['permissions']->contains(static fn (object $p): bool =>
            $p->code === $permissionCode && $p->status === 'allowed'
        );
    }

    /**
     * Sidebar-only visibility. If no branch is selected, show links available
     * institution-wide OR in at least one actively assigned branch. This does
     * not grant branch access; controllers must authorize the requested branch.
     *
     * @return array<string, bool> Map of allowed permission codes.
     */
    public function navigationAbilities(int $tenantId, int $userId, ?int $branchId = null): array
    {
        $states = [$this->resolve($tenantId, $userId, $branchId)];
        if ($branchId === null && $states[0]['active'] && !$states[0]['is_owner']) {
            $branchIds = DB::table('branch_user_assignments')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->whereNull('ended_at')
                ->distinct()
                ->pluck('branch_id');
            foreach ($branchIds as $id) {
                if (is_numeric($id) && (int) $id > 0) {
                    $states[] = $this->resolve($tenantId, $userId, (int) $id);
                }
            }
        }

        $allowed = [];
        foreach ($states as $state) {
            foreach ($state['permissions'] as $permission) {
                if ($permission->status === 'allowed') {
                    $allowed[$permission->code] = true;
                }
            }
        }
        return $allowed;
    }
}
