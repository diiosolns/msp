<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Support\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only account access summary; this service NEVER grants or changes permissions. */
final class ProfileAccessService
{
    public function forUser(Authenticatable $user): array
    {
        $userId = (int) $user->getAuthIdentifier();
        $tenantId = app()->bound(TenantContext::class)
            ? app(TenantContext::class)->id() : null;
        $isPlatformAdmin = (bool) ($user->is_platform_admin ?? false);

        $result = [
            'mode' => $tenantId ? 'tenant' : 'platform',
            'isPlatformAdmin' => $isPlatformAdmin,
            'isOwner' => false,
            'institution' => null,
            'membership' => null,
            'memberships' => [],
            'roles' => [],
            'branches' => [],
            'permissions' => [],
            'permissionCount' => 0,
        ];

        if (!Schema::hasTable('tenant_users')) {
            return $result;
        }

        if (!$tenantId) {
            // Platform profile: show only this user's own institution memberships.
            if (Schema::hasTable('tenant_institutions')) {
                $result['memberships'] = DB::table('tenant_users as tu')
                    ->join('tenant_institutions as ti', 'ti.id', '=', 'tu.tenant_id')
                    ->where('tu.user_id', $userId)
                    ->orderBy('ti.legal_name')
                    ->get(['tu.tenant_id', 'tu.is_owner', 'tu.status', 'tu.job_title',
                        'tu.employee_number', 'ti.legal_name'])
                    ->all();
            }
            return $result;
        }

        $tenantId = (int) $tenantId;
        $membership = DB::table('tenant_users')
            ->where('tenant_id', $tenantId)->where('user_id', $userId)->first();
        $result['membership'] = $membership;
        $result['isOwner'] = (bool) ($membership->is_owner ?? false)
            && ($membership->status ?? null) === 'active';

        if (Schema::hasTable('tenant_institutions')) {
            $result['institution'] = DB::table('tenant_institutions')
                ->where('id', $tenantId)->first(['id', 'legal_name', 'status']);
        }

        // An inactive/non-member account must never inherit the tenant's roles.
        if (!$membership || $membership->status !== 'active') {
            return $result;
        }

        $roleRows = collect();
        if (Schema::hasTable('sys_user_roles') && Schema::hasTable('sys_roles')) {
            $roleRows = DB::table('sys_user_roles as ur')
                ->join('sys_roles as r', function ($join) {
                    $join->on('r.id', '=', 'ur.role_id')
                        ->on('r.tenant_id', '=', 'ur.tenant_id');
                })
                ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
                ->orderBy('r.name')
                ->get(['ur.role_id', 'ur.branch_id', 'r.name', 'r.description', 'r.scope']);
        }

        $assignedBranches = [];
        if (Schema::hasTable('branch_user_assignments')) {
            $assignedBranches = DB::table('branch_user_assignments')
                ->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where(function ($query) {
                    $query->whereNull('ended_at')->orWhere('ended_at', '>', now());
                })
                ->pluck('branch_id')->map(fn ($id) => (int) $id)->all();
        }

        $roleBranchIds = $roleRows->pluck('branch_id')->filter()->map(fn ($id) => (int) $id)->all();
        $directRows = collect();
        if (Schema::hasTable('sys_user_permissions') && Schema::hasTable('sys_permissions')) {
            $directRows = DB::table('sys_user_permissions as up')
                ->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
                ->where('up.tenant_id', $tenantId)->where('up.user_id', $userId)
                ->get(['up.branch_id', 'up.effect', 'p.code', 'p.module', 'p.description']);
        }
        $directBranchIds = $directRows->pluck('branch_id')->filter()->map(fn ($id) => (int) $id)->all();

        $branchQueryIds = array_values(array_unique(array_merge(
            $assignedBranches, $roleBranchIds, $directBranchIds
        )));
        if (Schema::hasTable('branch_offices')) {
            $query = DB::table('branch_offices')->where('tenant_id', $tenantId);
            if (!$result['isOwner']) {
                $query->whereIn('id', $branchQueryIds ?: [-1]);
            }
            $result['branches'] = $query->orderBy('name')->get(['id', 'name', 'code', 'status'])->all();
        }
        $branchNames = [];
        foreach ($result['branches'] as $branch) {
            $branchNames[(int) $branch->id] = $branch->name;
        }

        $result['roles'] = $roleRows->map(static function ($role) use ($branchNames) {
            $role->branch_name = $role->branch_id
                ? ($branchNames[(int) $role->branch_id] ?? 'Assigned branch')
                : 'Institution-wide';
            return $role;
        })->all();

        $roleGrants = collect();
        $roleIds = $roleRows->pluck('role_id')->unique()->all();
        if ($roleIds && Schema::hasTable('sys_role_permissions') && Schema::hasTable('sys_permissions')) {
            $roleGrants = DB::table('sys_role_permissions as rp')
                ->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('rp.tenant_id', $tenantId)
                ->whereIn('rp.role_id', $roleIds)
                ->get(['rp.role_id', 'p.code', 'p.module', 'p.description']);
        }

        // Compute effective grants for each actual scope. Direct deny always wins;
        // institution-wide roles apply within assigned branches, while branch roles
        // never leak into other branches.
        $scopes = [null];
        foreach ($result['branches'] as $branch) {
            $scopes[] = (int) $branch->id;
        }
        $entries = [];
        foreach ($scopes as $scopeId) {
            $candidates = [];
            foreach ($roleRows as $role) {
                if ($role->branch_id !== null && (int) $role->branch_id !== $scopeId) {
                    continue;
                }
                foreach ($roleGrants as $grant) {
                    if ((int) $grant->role_id !== (int) $role->role_id) continue;
                    $code = (string) $grant->code;
                    $candidates[$code] = [
                        'code' => $code, 'module' => $grant->module,
                        'description' => $grant->description,
                        'effect' => 'allow', 'source' => 'Role',
                    ];
                }
            }
            foreach ($directRows as $direct) {
                if ($direct->branch_id !== null && (int) $direct->branch_id !== $scopeId) {
                    continue;
                }
                $code = (string) $direct->code;
                $effect = strtolower((string) $direct->effect);
                if ($effect === 'deny') {
                    $candidates[$code] = [
                        'code' => $code, 'module' => $direct->module,
                        'description' => $direct->description,
                        'effect' => 'deny', 'source' => 'Explicit restriction',
                    ];
                } elseif ($effect === 'allow' && ($candidates[$code]['effect'] ?? '') !== 'deny') {
                    $candidates[$code] = [
                        'code' => $code, 'module' => $direct->module,
                        'description' => $direct->description,
                        'effect' => 'allow', 'source' => 'Direct permission',
                    ];
                }
            }
            ksort($candidates);
            foreach ($candidates as $entry) {
                $entry['scope'] = $scopeId === null
                    ? 'Institution-wide'
                    : ($branchNames[$scopeId] ?? 'Branch #' . $scopeId);
                $entries[] = $entry;
            }
        }
        $result['permissions'] = $entries;
        $result['permissionCount'] = count(array_unique(array_column(
            array_filter($entries, fn ($entry) => $entry['effect'] === 'allow'), 'code'
        )));

        return $result;
    }
}
