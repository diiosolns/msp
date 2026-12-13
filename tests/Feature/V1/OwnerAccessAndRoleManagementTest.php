<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9F: institution owners always hold the Institution Owner role and reach their institution; the platform
 * owner sees and uses Access & Roles (institutions, users, roles and the permission catalogue).
 */
final class OwnerAccessAndRoleManagementTest extends MariaDbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(TenantRoleProvisioner::class)->syncCatalogue();
    }

    private function ownerRoleHeld(int $tenantId, int $userId): bool
    {
        return DB::table('sys_user_roles as ur')->join('sys_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)->whereNull('ur.branch_id')
            ->where('r.name', 'Institution Owner')->exists();
    }

    public function test_owner_membership_added_on_platform_users_grants_owner_role_and_opens_the_institution(): void
    {
        $tenant = $this->tenant('OWA');
        $admin = $this->user('9f-admin', true);
        $person = $this->user('9f-new-owner');

        $this->actingAs($admin)->post(route('platform.users.memberships.store', $person->id), [
            'tenant_id' => $tenant->id, 'employee_number' => 'EMP-DEMO-001', 'job_title' => 'Institution Owner',
            'status' => 'active', 'joined_at' => now()->toDateString(), 'is_owner' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->ownerRoleHeld($tenant->id, $person->id), 'Owner membership carries the Institution Owner role.');

        auth()->logout();
        $this->actingAs($person)->get(route('tenant.dashboard'))->assertOk()->assertSee('Institution Owner');
        $this->actingAs($person)->get(route('clients.index'))->assertOk();
    }

    public function test_editing_a_membership_to_owner_grants_and_clearing_it_removes_the_owner_role(): void
    {
        $tenant = $this->tenant('OWB');
        $admin = $this->user('9f-admin-b', true);
        $person = $this->user('9f-staff-b');
        $this->actingAs($admin)->post(route('platform.users.memberships.store', $person->id), [
            'tenant_id' => $tenant->id, 'status' => 'active', 'is_owner' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($this->ownerRoleHeld($tenant->id, $person->id));
        $membershipId = (int) DB::table('tenant_users')->where('tenant_id', $tenant->id)->where('user_id', $person->id)->value('id');

        $this->actingAs($admin)->put(route('platform.users.memberships.update', [$person->id, $membershipId]), [
            'status' => 'active', 'is_owner' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->ownerRoleHeld($tenant->id, $person->id));

        // The fixture owner remains, so ownership can be removed; the owner role goes with it.
        $this->actingAs($admin)->put(route('platform.users.memberships.update', [$person->id, $membershipId]), [
            'status' => 'active', 'is_owner' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($this->ownerRoleHeld($tenant->id, $person->id));
    }

    public function test_backfill_migration_grants_the_owner_role_to_existing_owners(): void
    {
        $tenant = $this->tenant('OWC'); // fixture owner: is_owner membership, no role
        $this->assertFalse($this->ownerRoleHeld($tenant->id, $tenant->owner->id));

        $migration = require database_path('migrations/2026_12_22_000001_v1_owner_role_backfill.php');
        $migration->up();
        $migration->up(); // idempotent

        $this->assertTrue($this->ownerRoleHeld($tenant->id, $tenant->owner->id));
        $this->assertSame(1, DB::table('sys_user_roles')->where('tenant_id', $tenant->id)->where('user_id', $tenant->owner->id)->count());
    }

    public function test_platform_owner_sees_access_and_roles_in_the_menu_and_opens_both_pages(): void
    {
        $this->tenant('OWD');
        $admin = $this->user('9f-super', true);

        $this->actingAs($admin)->get(route('platform.dashboard'))->assertOk()
            ->assertSee(route('platform.access.index'), false)
            ->assertSee(route('platform.access.catalogue'), false);

        $this->actingAs($admin)->get(route('platform.access.catalogue'))->assertOk()
            ->assertSee('Platform Super Administrator')->assertSee('9f-super')
            ->assertSee('Institution Owner')->assertSee('Granted automatically to every institution owner')
            ->assertSee('platform.access.manage')->assertSee('loans.applications.create');
    }

    public function test_access_pages_follow_the_platform_access_codes(): void
    {
        $billing = $this->user('9f-billing', true, 'Platform Billing Manager');
        $this->actingAs($billing)->get(route('platform.dashboard'))->assertOk()
            ->assertDontSee(route('platform.access.catalogue'), false);
        $this->actingAs($billing)->get(route('platform.access.catalogue'))->assertForbidden();

        $support = $this->user('9f-support', true, 'Platform Support Agent');
        $this->actingAs($support)->get(route('platform.access.catalogue'))->assertOk();
    }

    public function test_find_user_lists_memberships_with_roles_and_a_manage_access_link(): void
    {
        $tenant = $this->tenant('OWE');
        $admin = $this->user('9f-admin-e', true);
        app(\App\Services\Tenancy\InstitutionOwnerProvisioner::class)->syncOwnerRole($tenant->id, $tenant->owner->id, true);

        $this->actingAs($admin)->get(route('platform.access.index', ['user' => 'owner-OWE']))->assertOk()
            ->assertSee('owner-OWE@example.test')->assertSee('Institution OWE')->assertSee('Institution Owner')
            ->assertSee(route('platform.access.users.show', [$tenant->id, $tenant->owner->id]), false);

        $this->actingAs($admin)->get(route('platform.users.show', $tenant->owner->id))->assertOk()
            ->assertSee('Manage access')->assertSee('Institution Owner');
    }

    public function test_member_of_another_institution_on_a_custom_domain_gets_a_clear_refusal(): void
    {
        $home = $this->tenant('OWF');
        $other = $this->tenant('OWG');
        DB::table('tenant_domains')->insert(['tenant_id' => $other->id, 'domain' => 'owg.example.test', 'is_primary' => true,
            'verified_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($home->owner)->get('http://owg.example.test/dashboard')->assertForbidden()
            ->assertSee('is the custom domain of Institution OWG', false);

        // Listed as a central domain, the same host serves every institution's own users.
        config(['tenant_management.central_domains' => ['owg.example.test']]);
        $this->actingAs($home->owner)->get('http://owg.example.test/dashboard')->assertOk()->assertSee('Institution OWF');
    }

    public function test_the_application_address_cannot_be_registered_as_an_institution_domain(): void
    {
        $tenant = $this->tenant('OWH');
        $admin = $this->user('9f-admin-h', true);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        config(['tenant_management.central_domains' => ['msp.example.test']]);

        foreach (['msp.example.test', 'MSP.example.test.'] as $domain) {
            $this->actingAs($admin)->post(route('platform.domains.store'), ['tenant_id' => $tenant->id, 'domain' => $domain])
                ->assertSessionHasErrors('domain');
        }
        $this->assertSame(0, DB::table('tenant_domains')->count());
        $this->assertContains(strtolower((string) $appHost), \App\Http\Middleware\ResolveTenant::centralHosts());
    }
}
