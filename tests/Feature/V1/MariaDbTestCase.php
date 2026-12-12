<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * V1 tests that need the production engine (MariaDB/MySQL driver "mysql").
 * Run with: vendor/bin/pest -c phpunit.mariadb.xml  (see docs/V1_WORKFLOW_MATRIX.md).
 * Skipped on any other connection so the default SQLite suite stays green.
 */
abstract class MariaDbTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    protected function refreshDatabase(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires the mysql driver against a disposable MariaDB database (phpunit.mariadb.xml).');
        }
        $database = (string) config('database.connections.mysql.database');
        if (!preg_match('/^msp_[a-z0-9_]*test[a-z0-9_]*$/', $database)) {
            $this->fail("Refusing to refresh '{$database}': V1 tests only run against a disposable msp_*test* database.");
        }
        $this->refreshTestDatabase();
    }

    /** Minimal tenant fixture: institution, branch, owner and optional staff. No financial rows. */
    protected function tenant(string $code): object
    {
        $tenantId = DB::table('tenant_institutions')->insertGetId([
            'uuid' => (string) Str::uuid(), 'code' => $code, 'slug' => strtolower($code),
            'legal_name' => "Institution {$code}", 'institution_type' => 'microfinance',
            'email' => strtolower($code) . '@example.test', 'country_code' => 'TZ', 'currency_code' => 'TZS',
            'timezone' => 'Africa/Dar_es_Salaam', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $branchId = DB::table('branch_offices')->insertGetId([
            'tenant_id' => $tenantId, 'code' => $code . '-HQ', 'name' => "{$code} HQ", 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $owner = $this->user("owner-{$code}");
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId, 'user_id' => $owner->id, 'is_owner' => true, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return (object) ['id' => $tenantId, 'branch_id' => $branchId, 'owner' => $owner];
    }

    /** A platform admin gets $platformRole (decision D-5; null = the flag without any role). */
    protected function user(string $handle, bool $platformAdmin = false, ?string $platformRole = 'Platform Super Administrator'): \App\Models\User
    {
        $id = DB::table('sys_users')->insertGetId([
            'uuid' => (string) Str::uuid(), 'name' => $handle, 'email' => $handle . '@example.test',
            'password' => bcrypt('not-a-real-password'), 'status' => 'active',
            'is_platform_admin' => $platformAdmin, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($platformAdmin && $platformRole !== null) {
            app(\App\Services\Access\PlatformPermissionResolver::class)->change(null, $id, $platformRole, true);
        }
        return \App\Models\User::query()->findOrFail($id);
    }

    /** Adds a member with the seeded role of the given name, scoped to the tenant's branch. */
    protected function staff(object $tenant, string $handle, string $roleName): \App\Models\User
    {
        $user = $this->user($handle);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenant->id, 'user_id' => $user->id, 'is_owner' => false, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('branch_user_assignments')->insert([
            'tenant_id' => $tenant->id, 'branch_id' => $tenant->branch_id, 'user_id' => $user->id, 'is_primary' => true,
            'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = DB::table('sys_roles')->where('tenant_id', $tenant->id)->where('name', $roleName)->value('id');
        $this->assertNotNull($roleId, "Seeded role {$roleName} missing for tenant {$tenant->id}");
        DB::table('sys_user_roles')->insert([
            'tenant_id' => $tenant->id, 'user_id' => $user->id, 'role_id' => $roleId, 'branch_id' => $tenant->branch_id,
            'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $user;
    }

    protected function seedAccessCatalogue(): void
    {
        $this->seed(\Database\Seeders\MicrofinancePermissionSeeder::class);
        $this->seed(\Database\Seeders\MicrofinanceTenantRoleSeeder::class);
    }

    protected function asMember(\App\Models\User $user, int $tenantId): static
    {
        return $this->actingAs($user)->withSession(['active_tenant_id' => $tenantId]);
    }
}
