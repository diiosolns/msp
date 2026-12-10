<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Seeders\ExistingAccessSchema;
use App\Support\Seeders\PermissionCatalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Creates institution-specific role definitions and grants, never user assignments. */
final class MicrofinanceTenantRoleSeeder extends Seeder
{
    public function run(): void
    {
        ExistingAccessSchema::check([
            'tenant_institutions' => ['id'],
            'sys_permissions' => ['id', 'code'],
            'sys_roles' => ['id', 'tenant_id', 'name', 'description', 'scope', 'is_system', 'created_at', 'updated_at'],
            'sys_role_permissions' => ['id', 'tenant_id', 'role_id', 'permission_id', 'created_at', 'updated_at'],
            'sys_user_roles' => ['id', 'tenant_id', 'user_id', 'role_id', 'branch_id', 'assigned_at'],
            'sys_user_permissions' => ['id', 'tenant_id', 'user_id', 'permission_id', 'effect', 'branch_id'],
        ]);
        ExistingAccessSchema::assertNoDuplicates('sys_roles', ['tenant_id', 'name']);
        ExistingAccessSchema::assertNoDuplicates('sys_role_permissions', ['tenant_id', 'role_id', 'permission_id']);
        $ids = DB::table('sys_permissions')->pluck('id', 'code')->all();
        $roles = array_filter(config('microfinance_access.roles', []),
            static fn ($patterns, $name): bool => !str_starts_with($name, 'Platform '), ARRAY_FILTER_USE_BOTH);

        $selected = config('microfinance_access.seed_tenant_id');
        if ($selected !== null && $selected !== '') {
            if (!ctype_digit((string) $selected) || (int) $selected < 1) {
                throw new RuntimeException('MF_SEED_TENANT_ID must be a positive integer.');
            }
            $tenants = DB::table('tenant_institutions')->where('id', (int) $selected)->pluck('id');
            if ($tenants->isEmpty()) throw new RuntimeException('MF_SEED_TENANT_ID does not exist.');
        } else {
            $tenants = DB::table('tenant_institutions')->pluck('id');
        }

        $count = 0;
        foreach ($tenants as $tenantId) {
            DB::transaction(function () use ($tenantId, $roles, $ids, &$count): void {
                foreach ($roles as $name => $patterns) {
                    $codes = PermissionCatalogue::forRole($patterns);
                    $missing = array_diff($codes, array_keys($ids));
                    if ($missing !== []) {
                        throw new RuntimeException('Run MicrofinancePermissionSeeder first. Missing: ' . implode(', ', $missing));
                    }
                    $scope = in_array($name, ['Institution Owner', 'Institution Administrator'], true)
                        ? (string) config('microfinance_access.tenant_scope_value', 'institution')
                        : (string) config('microfinance_access.branch_scope_value', 'branch');
                    $existing = DB::table('sys_roles')
                        ->where('tenant_id', $tenantId)->where('name', $name)->first();
                    if ($existing && (string) $existing->scope !== $scope) {
                        throw new RuntimeException("Existing role {$name} for tenant {$tenantId} uses scope '{$existing->scope}', expected '{$scope}'. Configure MF_ROLE_*_SCOPE to match your application before seeding.");
                    }
                    if (!$existing) {
                        $roleId = DB::table('sys_roles')->insertGetId([
                            'tenant_id' => $tenantId, 'name' => $name,
                            'description' => 'System default: ' . $name,
                            'scope' => $scope, 'is_system' => 1,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    } else {
                        $roleId = (int) $existing->id;
                    }
                    // Add missing baseline grants only; preserve custom grants and all user assignments.
                    $existingIds = DB::table('sys_role_permissions')
                        ->where('tenant_id', $tenantId)->where('role_id', $roleId)
                        ->pluck('permission_id')->map(static fn ($v): int => (int) $v)->all();
                    $have = array_fill_keys($existingIds, true);
                    foreach ($codes as $code) {
                        $permissionId = (int) $ids[$code];
                        if (isset($have[$permissionId])) continue;
                        DB::table('sys_role_permissions')->insert([
                            'tenant_id' => $tenantId, 'role_id' => $roleId,
                            'permission_id' => $permissionId,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $have[$permissionId] = true;
                    }
                    $count++;
                }
            });
        }
        $this->command?->info("Verified/seeded {$count} tenant-specific role definitions across {$tenants->count()} institutions. No users were assigned.");
    }
}
