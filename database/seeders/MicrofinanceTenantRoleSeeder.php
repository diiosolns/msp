<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Seeders\ExistingAccessSchema;
use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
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

        $provisioner = app(TenantRoleProvisioner::class);
        $count = 0;
        $grants = 0;
        foreach ($tenants as $tenantId) {
            $stats = $provisioner->ensureDefaultRoles((int) $tenantId);
            $count += count(array_filter(array_keys(config('microfinance_access.roles', [])), static fn ($n) => !str_starts_with((string) $n, 'Platform ')));
            $grants += $stats['grants_added'];
        }
        $this->command?->info("Verified/seeded {$count} tenant-specific role definitions across {$tenants->count()} institutions ({$grants} missing grants added). No users were assigned.");
    }
}
