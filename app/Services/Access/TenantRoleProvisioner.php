<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Support\Seeders\PermissionCatalogue;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Idempotent catalogue and default-role provisioning, shared by the seeders, the V1 access migration
 * and every tenant-creation path (platform create, onboarding, self-registration).
 *
 * - Catalogue: inserts missing permission codes only; never renames or deletes codes.
 * - Roles: per tenant, creates missing system roles and adds missing baseline grants keyed by
 *   (tenant, role, permission code). Custom roles, custom grants, user assignments and direct
 *   allow/deny rules are never touched. Grants an administrator removed from a system role are
 *   re-added by design (the configured baseline); use a direct deny to withhold a code from a user.
 */
final class TenantRoleProvisioner
{
    /** @return int number of permission codes inserted */
    public function syncCatalogue(): int
    {
        $now = now();
        $existing = DB::table('sys_permissions')->pluck('code')->flip()->all();
        $created = 0;
        foreach (PermissionCatalogue::all() as $code => $item) {
            if (isset($existing[$code])) {
                continue;
            }
            DB::table('sys_permissions')->insert([
                'code' => $code, 'module' => $item['module'], 'description' => $item['description'],
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $created++;
        }
        return $created;
    }

    /** @return array{roles_created:int, grants_added:int} */
    public function ensureDefaultRoles(int $tenantId): array
    {
        $ids = DB::table('sys_permissions')->pluck('id', 'code')->all();
        $roles = array_filter(config('microfinance_access.roles', []),
            static fn ($patterns, $name): bool => !str_starts_with((string) $name, 'Platform '), ARRAY_FILTER_USE_BOTH);
        $institutionScope = (string) config('microfinance_access.tenant_scope_value', 'institution');
        $branchScope = (string) config('microfinance_access.branch_scope_value', 'branch');
        $stats = ['roles_created' => 0, 'grants_added' => 0];

        DB::transaction(function () use ($tenantId, $roles, $ids, $institutionScope, $branchScope, &$stats): void {
            foreach ($roles as $name => $patterns) {
                $codes = PermissionCatalogue::forRole($patterns);
                $missing = array_diff($codes, array_keys($ids));
                if ($missing !== []) {
                    throw new RuntimeException('Permission catalogue is not synchronised. Missing: ' . implode(', ', $missing));
                }
                $scope = in_array($name, ['Institution Owner', 'Institution Administrator'], true) ? $institutionScope : $branchScope;
                $existing = DB::table('sys_roles')->where('tenant_id', $tenantId)->where('name', $name)->lockForUpdate()->first();
                if ($existing && (string) $existing->scope !== $scope) {
                    throw new RuntimeException("Existing role {$name} for tenant {$tenantId} uses scope '{$existing->scope}', expected '{$scope}'. Configure MF_ROLE_*_SCOPE to match before provisioning.");
                }
                if (!$existing) {
                    $roleId = (int) DB::table('sys_roles')->insertGetId([
                        'tenant_id' => $tenantId, 'name' => $name, 'description' => 'System default: ' . $name,
                        'scope' => $scope, 'is_system' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $stats['roles_created']++;
                } else {
                    $roleId = (int) $existing->id;
                }
                $have = DB::table('sys_role_permissions')->where('tenant_id', $tenantId)->where('role_id', $roleId)
                    ->pluck('permission_id')->map(static fn ($v): int => (int) $v)->flip()->all();
                foreach ($codes as $code) {
                    $permissionId = (int) $ids[$code];
                    if (isset($have[$permissionId])) {
                        continue;
                    }
                    DB::table('sys_role_permissions')->insert([
                        'tenant_id' => $tenantId, 'role_id' => $roleId, 'permission_id' => $permissionId,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $have[$permissionId] = true;
                    $stats['grants_added']++;
                }
            }
        }, 3);

        return $stats;
    }

    /** Catalogue plus default roles for one new institution. */
    public function provision(int $tenantId): array
    {
        $this->syncCatalogue();
        return $this->ensureDefaultRoles($tenantId);
    }
}
