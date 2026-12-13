<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;

/**
 * Phase 9F: an institution owner sees each user's access rights on the user's page (roles, direct allow/deny rules,
 * effective permissions) and grants or revokes them there; the role and permission pages are in the menu.
 */
final class TenantOwnerUserAccessTest extends MariaDbTestCase
{
    private object $tenant;
    private \App\Models\User $staff;
    private int $membershipId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalogue();
        $this->tenant = $this->tenant('TOA');
        app(\App\Services\Access\TenantRoleProvisioner::class)->provision($this->tenant->id);
        app(\App\Services\Tenancy\InstitutionOwnerProvisioner::class)->syncOwnerRole($this->tenant->id, $this->tenant->owner->id, true);
        $this->staff = $this->staff($this->tenant, 'toa-officer', 'Loan Officer');
        $this->membershipId = (int) DB::table('tenant_users')->where('tenant_id', $this->tenant->id)->where('user_id', $this->staff->id)->value('id');
    }

    private function permissionId(string $code): int
    {
        return (int) DB::table('sys_permissions')->where('code', $code)->value('id');
    }

    public function test_owner_sees_a_users_roles_rules_and_effective_permissions(): void
    {
        $this->asMember($this->tenant->owner, $this->tenant->id)->get(route('users.show', $this->membershipId))->assertOk()
            ->assertSee('Access rights')->assertSee('Loan Officer')->assertSee('TOA HQ')
            ->assertSee('Effective permissions')->assertSee('loans.applications.create')
            ->assertDontSee('loans.write_offs.approve')
            ->assertSee(route('users.role-assignments.store'), false)
            ->assertSee(route('users.direct-permissions.store'), false);
    }

    public function test_owner_grants_and_revokes_a_direct_permission_and_the_effective_list_follows(): void
    {
        $owner = $this->tenant->owner;
        $page = route('users.show', $this->membershipId);
        $this->asMember($owner, $this->tenant->id)->from($page)->post(route('users.direct-permissions.store'), [
            'user_id' => $this->staff->id, 'permission_id' => $this->permissionId('loans.write_offs.view'), 'effect' => 'allow',
        ])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->asMember($owner, $this->tenant->id)->get($page)->assertSee('loans.write_offs.view');

        $this->asMember($owner, $this->tenant->id)->from($page)->post(route('users.direct-permissions.store'), [
            'user_id' => $this->staff->id, 'permission_id' => $this->permissionId('loans.applications.create'), 'effect' => 'deny',
        ])->assertSessionHasNoErrors();
        app(\App\Services\Access\PermissionResolver::class)->forget();
        $this->assertFalse(app(\App\Services\Access\PermissionResolver::class)->allows($this->tenant->id, $this->staff->id, 'loans.applications.create'));

        $deny = (int) DB::table('sys_user_permissions')->where('user_id', $this->staff->id)->where('effect', 'deny')->value('id');
        $this->asMember($owner, $this->tenant->id)->from($page)->delete(route('users.direct-permissions.destroy', $deny))->assertSessionHasNoErrors();
        app(\App\Services\Access\PermissionResolver::class)->forget();
        $this->assertTrue(app(\App\Services\Access\PermissionResolver::class)->allows($this->tenant->id, $this->staff->id, 'loans.applications.create'));
    }

    public function test_owner_assigns_and_revokes_a_role_from_the_users_page(): void
    {
        $owner = $this->tenant->owner;
        $page = route('users.show', $this->membershipId);
        $cashier = (int) DB::table('sys_roles')->where('tenant_id', $this->tenant->id)->where('name', 'Cashier')->value('id');
        $this->asMember($owner, $this->tenant->id)->from($page)->post(route('users.role-assignments.store'), [
            'user_id' => $this->staff->id, 'role_id' => $cashier, 'branch_id' => $this->tenant->branch_id,
        ])->assertRedirect($page)->assertSessionHasNoErrors();
        $assignment = (int) DB::table('sys_user_roles')->where('user_id', $this->staff->id)->where('role_id', $cashier)->value('id');
        $this->assertGreaterThan(0, $assignment);

        $this->asMember($owner, $this->tenant->id)->from($page)->delete(route('users.role-assignments.destroy', $assignment))->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('sys_user_roles')->where('id', $assignment)->exists());
    }

    public function test_owner_access_is_shown_but_not_editable_and_staff_without_rights_get_no_forms(): void
    {
        $ownerMembership = (int) DB::table('tenant_users')->where('tenant_id', $this->tenant->id)->where('user_id', $this->tenant->owner->id)->value('id');
        $admin = $this->staff($this->tenant, 'toa-admin', 'Branch Manager');
        $this->asMember($admin, $this->tenant->id)->get(route('users.show', $ownerMembership))->assertOk()
            ->assertSee('institution owner')->assertSee('Institution Owner')
            ->assertDontSee(route('users.direct-permissions.store'), false);

        // Branch Manager has users.view but not users.assign_roles / users.grant_permissions.
        $this->asMember($admin, $this->tenant->id)->get(route('users.show', $this->membershipId))->assertOk()
            ->assertSee('Effective permissions')
            ->assertDontSee(route('users.role-assignments.store'), false)
            ->assertDontSee(route('users.direct-permissions.store'), false);
    }

    public function test_role_and_permission_pages_are_in_the_owners_menu(): void
    {
        $this->asMember($this->tenant->owner, $this->tenant->id)->get(route('users.index'))->assertOk()
            ->assertSee(route('roles.index'), false)
            ->assertSee(route('users.role-assignments.index'), false)
            ->assertSee(route('users.direct-permissions.index'), false)
            ->assertSee(route('permissions.index'), false);
    }
}
