<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Access\PlatformPermissionResolver;
use App\Support\Seeders\PermissionCatalogue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/** Decision D-5: platform staff hold only the platform.* codes of their platform roles. */
final class PlatformPermissionTest extends MariaDbTestCase
{
    public function test_every_platform_route_declares_a_catalogue_code(): void
    {
        $map = config('platform_route_permissions');
        $codes = array_keys(PermissionCatalogue::all());
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            if (in_array('platform.admin', $route->gatherMiddleware(), true)) {
                $code = $map[$route->getName()] ?? null;
                if (!is_string($code) || !in_array($code, $codes, true) || !str_starts_with($code, 'platform.')) {
                    $missing[] = $route->getName();
                }
            }
        }
        $this->assertSame([], $missing);
        $this->assertGreaterThanOrEqual(176, count($map));
    }

    public function test_the_migration_defines_roles_but_assigns_none(): void
    {
        $this->assertSame(0, DB::table('model_has_roles')->count());
        $this->assertSame(count(PlatformPermissionResolver::definitions()), DB::table('roles')->where('name', 'like', 'Platform %')->count());
        $this->assertTrue(DB::table('sys_permissions')->where('code', 'platform.access.manage')->exists());
        $this->assertTrue(DB::table('sys_permissions')->where('code', 'platform.tenant_accounting.close_periods')->exists());
    }

    public function test_the_flag_without_a_role_opens_no_platform_page(): void
    {
        $bare = $this->user('bare-admin', true, null);
        $this->assertFalse(Gate::forUser($bare)->allows('platform.dashboard.view'));
        $this->actingAs($bare)->get('/platform/dashboard')->assertForbidden();
        $this->actingAs($bare)->get('/platform/tenants')->assertForbidden();
    }

    public function test_each_role_reaches_only_its_codes(): void
    {
        $support = $this->user('support', true, 'Platform Support Agent');
        $this->actingAs($support)->get('/platform/dashboard')->assertOk();
        $this->actingAs($support)->get('/platform/tenants')->assertOk();
        $this->actingAs($support)->get('/platform/access')->assertOk();
        $this->actingAs($support)->get('/platform/tenants/create')->assertForbidden();
        $this->actingAs($support)->get('/platform/plans')->assertForbidden();
        $this->actingAs($support)->post('/platform/plans', [])->assertForbidden();
        $this->actingAs($support)->get('/platform/monitoring/failed-jobs')->assertOk();
        $this->actingAs($support)->post('/platform/monitoring/failed-jobs/'.\Illuminate\Support\Str::uuid().'/retry')->assertForbidden();

        $billing = $this->user('billing', true, 'Platform Billing Manager');
        $this->actingAs($billing)->get('/platform/subscriptions')->assertOk();
        $this->actingAs($billing)->get('/platform/users')->assertForbidden();
        $this->actingAs($billing)->get('/platform/access')->assertForbidden();

        $super = $this->user('super', true);
        foreach (['/platform/dashboard', '/platform/tenants', '/platform/users', '/platform/plans', '/platform/access', '/platform/monitoring/system-health'] as $url) {
            $this->actingAs($super)->get($url)->assertOk();
        }
        DB::table('sys_users')->where('id', $super->id)->update(['status' => 'suspended']);
        app(PlatformPermissionResolver::class)->flush();
        $this->actingAs($super->fresh())->get('/platform/dashboard')->assertForbidden();
    }

    public function test_roles_are_assigned_on_the_screen_within_the_actors_own_codes(): void
    {
        $super = $this->user('super', true);
        $admin = $this->user('admin', true, 'Platform Administrator');
        $staff = $this->user('staff', true, null);

        $this->actingAs($super)->get("/platform/users/{$staff->id}")->assertOk()->assertSee('No platform role');
        $this->actingAs($super)->post("/platform/users/{$staff->id}/platform-roles", ['role' => 'Platform Support Agent'])->assertRedirect();
        $this->assertSame(['Platform Support Agent'], app(PlatformPermissionResolver::class)->roles($staff->id));
        $this->assertTrue(DB::table('sys_platform_audit_events')->where('action', 'platform.role.assigned')->where('target_user_id', $staff->id)->where('actor_user_id', $super->id)->exists());

        // An Administrator (no platform.security.manage, settings.manage, ...) cannot hand out the Super role.
        app(PlatformPermissionResolver::class)->flush();
        $this->actingAs($admin)->post("/platform/users/{$staff->id}/platform-roles", ['role' => PlatformPermissionResolver::SUPER_ROLE])
            ->assertSessionHasErrors('role');
        // Nobody changes their own roles.
        $this->actingAs($super)->post("/platform/users/{$super->id}/platform-roles", ['role' => 'Platform Support Agent'])->assertSessionHasErrors('role');
        // Without platform.users.assign_roles the route itself is refused.
        $this->actingAs($staff)->post("/platform/users/{$admin->id}/platform-roles", ['role' => 'Platform Support Agent'])->assertForbidden();
        // The last active Super Administrator keeps the role.
        $other = $this->user('other-super', true);
        $this->actingAs($other)->delete("/platform/users/{$super->id}/platform-roles", ['role' => PlatformPermissionResolver::SUPER_ROLE])->assertRedirect();
        $this->assertSame(1, PlatformPermissionResolver::activeSuperAdministrators());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(PlatformPermissionResolver::class)->change(null, $other->id, PlatformPermissionResolver::SUPER_ROLE, false);
    }

    public function test_operator_command_assigns_after_an_upgrade(): void
    {
        $owner = $this->user('upgraded-owner', true, null);
        $this->actingAs($owner)->get('/platform/dashboard')->assertForbidden();
        $this->assertSame(0, Artisan::call('v1:platform-role', ['email' => $owner->email, '--role' => [PlatformPermissionResolver::SUPER_ROLE]]));
        $this->assertStringContainsString('Active Super Administrators: 1', Artisan::output());
        app(PlatformPermissionResolver::class)->flush();
        $this->actingAs($owner->fresh())->get('/platform/dashboard')->assertOk();
        $this->assertSame(1, Artisan::call('v1:platform-role', ['email' => 'tenant-only@example.test']));
    }
}
