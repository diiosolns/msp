<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Seeders\ExistingAccessSchema;
use App\Support\Seeders\PermissionCatalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** OPTIONAL: platform-only roles using existing Spatie tables, never creates tables. */
final class MicrofinancePlatformSpatieSeeder extends Seeder
{
    public function run(): void
    {
        if (!config('microfinance_access.seed_platform_spatie', false)) {
            $this->command?->warn('Skipped optional platform Spatie roles (MF_SEED_PLATFORM_SPATIE=false).');
            return;
        }
        if (!Schema::hasTable('role_has_permissions')) {
            $this->command?->warn('Skipped platform Spatie roles: existing role_has_permissions pivot is absent. No new table created.');
            return;
        }
        ExistingAccessSchema::check([
            'roles' => ['id', 'name', 'guard_name', 'created_at', 'updated_at'],
            'permissions' => ['id', 'name', 'guard_name', 'created_at', 'updated_at'],
            'role_has_permissions' => ['role_id', 'permission_id'],
        ]);
        ExistingAccessSchema::assertNoDuplicates('roles', ['name', 'guard_name']);
        ExistingAccessSchema::assertNoDuplicates('permissions', ['name', 'guard_name']);
        $guard = (string) config('microfinance_access.guard', 'web');
        $roles = array_filter(config('microfinance_access.roles', []),
            static fn ($patterns, $name): bool => str_starts_with($name, 'Platform '), ARRAY_FILTER_USE_BOTH);
        $codes = PermissionCatalogue::all();
        foreach ($codes as $code => $meta) {
            if (!str_starts_with($code, 'platform.')) continue;
            if (DB::table('permissions')->where('name', $code)->where('guard_name', $guard)->exists()) continue;
            DB::table('permissions')->insert(['name' => $code, 'guard_name' => $guard, 'created_at' => now(), 'updated_at' => now()]);
        }
        $ids = DB::table('permissions')->where('guard_name', $guard)->pluck('id', 'name')->all();
        foreach ($roles as $name => $patterns) {
            $roleId = DB::table('roles')->where('name', $name)->where('guard_name', $guard)->value('id');
            if (!$roleId) {
                $roleId = DB::table('roles')->insertGetId(['name' => $name, 'guard_name' => $guard, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach (PermissionCatalogue::forRole($patterns) as $code) {
                if (!isset($ids[$code])) throw new RuntimeException("Missing platform permission {$code}");
                $exists = DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $ids[$code])->exists();
                if (!$exists) DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $ids[$code]]);
            }
        }
        if (class_exists(\Spatie\Permission\PermissionRegistrar::class)) {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
        $this->command?->info('Seeded optional platform-only Spatie roles without adding tables or assigning users.');
    }
}
