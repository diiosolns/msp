<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 1 baseline of tenant/branch access as the release behaves today.
 * Tests named *_defect_V1_Dnn pin a confirmed defect from docs/V1_WORKFLOW_MATRIX.md §7.
 * They are expected to be inverted by the phase that fixes the defect.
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

    /** V1-D05: controllers check codes absent from the catalogue (loans.create), so no role can open the form. */
    public function test_defect_V1_D05_loan_officer_cannot_create_application_despite_role_grant(): void
    {
        $officer = $this->staff($this->a, 'officer-b', 'Loan Officer');
        $this->assertTrue(DB::table('sys_role_permissions as rp')->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('sys_roles as r', 'r.id', '=', 'rp.role_id')->where('r.tenant_id', $this->a->id)
            ->where('r.name', 'Loan Officer')->where('p.code', 'loans.applications.create')->exists());
        $this->asMember($officer, $this->a->id)->get('/loans/applications/create')->assertForbidden();
        $this->asMember($this->a->owner, $this->a->id)->get('/loans/applications/create')->assertOk();
    }

    /** V1-D05: same root cause for repayment entry (loans.update) and deposits (savings.transact). */
    public function test_defect_V1_D05_cashier_cannot_open_repayment_or_deposit_entry(): void
    {
        $cashier = $this->staff($this->a, 'cashier-a', 'Cashier');
        $this->asMember($cashier, $this->a->id)->get('/loans/repayments/create')->assertForbidden();
        $this->asMember($cashier, $this->a->id)->get('/savings/deposits/create')->assertForbidden();
    }

    /** V1-D03: literal route registered after a {param} route of the resource is captured and 500s. */
    public function test_defect_V1_D03_order_captured_routes_error(): void
    {
        $this->asMember($this->a->owner, $this->a->id)->get('/loans/approvals/history')->assertStatus(500);
        $this->asMember($this->a->owner, $this->a->id)->get('/loans/reschedules/create')->assertStatus(500);
        $this->asMember($this->a->owner, $this->a->id)->get('/users/role-assignments')->assertStatus(500);
    }
}
