<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 1 baseline of tenant/branch access as the release behaves today.
 * Tests named *_fixed_V1_Dnn were Phase-1 defect pins (docs/V1_WORKFLOW_MATRIX.md §7) inverted in Phase 3.
 */
final class TenantAccessBaselineTest extends MariaDbTestCase
{
    private object $a;
    private object $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->tenant('TA');
        $this->b = $this->tenant('TB');
        $this->seedAccessCatalogue();
    }

    private function client(object $tenant): int
    {
        return DB::table('client_profiles')->insertGetId([
            'tenant_id' => $tenant->id, 'branch_id' => $tenant->branch_id, 'uuid' => (string) Str::uuid(),
            'client_number' => 'C-' . Str::random(6), 'client_type' => 'individual', 'first_name' => 'Test',
            'last_name' => 'Client', 'kyc_status' => 'pending', 'status' => 'active', 'registered_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_guest_is_redirected_to_login_from_tenant_workspace(): void
    {
        $this->get('/clients')->assertRedirect('/login');
    }

    public function test_member_sees_own_client_but_not_another_tenants_client(): void
    {
        $own = $this->client($this->a);
        $foreign = $this->client($this->b);

        $this->asMember($this->a->owner, $this->a->id)->get("/clients/{$own}")->assertOk();
        $status = $this->asMember($this->a->owner, $this->a->id)->get("/clients/{$foreign}")->status();
        $this->assertContains($status, [403, 404], 'Cross-tenant client must not be readable');
    }

    public function test_session_cannot_select_a_tenant_without_membership(): void
    {
        $foreign = $this->client($this->b);
        // Owner of A pretends B is active: middleware discards the session value and falls back to A.
        $status = $this->asMember($this->a->owner, $this->b->id)->get("/clients/{$foreign}")->status();
        $this->assertContains($status, [403, 404]);
    }

    public function test_inactive_membership_is_refused(): void
    {
        DB::table('tenant_users')->where('tenant_id', $this->a->id)->where('user_id', $this->a->owner->id)->update(['status' => 'suspended']);
        $this->asMember($this->a->owner, $this->a->id)->get('/clients')->assertForbidden();
    }

    public function test_suspended_institution_is_refused(): void
    {
        DB::table('tenant_institutions')->where('id', $this->a->id)->update(['status' => 'suspended']);
        $this->asMember($this->a->owner, $this->a->id)->get('/clients')->assertForbidden();
    }

    public function test_non_admin_is_refused_platform_routes(): void
    {
        $this->asMember($this->a->owner, $this->a->id)->get('/platform/dashboard')->assertForbidden();
    }

    public function test_loan_officer_can_list_clients_through_role_grant(): void
    {
        $officer = $this->staff($this->a, 'officer-a', 'Loan Officer');
        $this->asMember($officer, $this->a->id)->get('/clients')->assertOk();
    }

    /** V1-D05 fixed (phase 3): catalogue codes granted by the Loan Officer role open the application form. */
    public function test_fixed_V1_D05_loan_officer_creates_application_through_role_grant(): void
    {
        $officer = $this->staff($this->a, 'officer-b', 'Loan Officer');
        $this->assertTrue(DB::table('sys_role_permissions as rp')->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('sys_roles as r', 'r.id', '=', 'rp.role_id')->where('r.tenant_id', $this->a->id)
            ->where('r.name', 'Loan Officer')->where('p.code', 'loans.applications.create')->exists());
        $this->asMember($officer, $this->a->id)->get('/loans/applications/create')->assertOk();
        $this->asMember($this->a->owner, $this->a->id)->get('/loans/applications/create')->assertOk();
    }

    /** V1-D05 fixed: Cashier opens repayment and deposit entry through loans.repayments.create / savings.deposits.create. */
    public function test_fixed_V1_D05_cashier_opens_repayment_and_deposit_entry(): void
    {
        $cashier = $this->staff($this->a, 'cashier-a', 'Cashier');
        $this->asMember($cashier, $this->a->id)->get('/loans/repayments/create')->assertOk();
        $this->asMember($cashier, $this->a->id)->get('/savings/deposits/create')->assertOk();
        // ...but not actions outside the role.
        $this->asMember($cashier, $this->a->id)->get('/loans/applications/create')->assertForbidden();
    }

    /** V1-D03 fixed: literal routes are no longer captured by {param} routes. */
    public function test_fixed_V1_D03_literal_routes_are_reachable(): void
    {
        $this->asMember($this->a->owner, $this->a->id)->get('/loans/approvals/history')->assertOk();
        $this->asMember($this->a->owner, $this->a->id)->get('/loans/reschedules/create')->assertOk();
        $this->asMember($this->a->owner, $this->a->id)->get('/users/role-assignments')->assertOk();
        $this->asMember($this->a->owner, $this->a->id)->get('/users/direct-permissions')->assertOk();
        $this->asMember($this->a->owner, $this->a->id)->get('/approvals/history')->assertOk();
    }
}
