<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Fixtures for the Phase 4 client, KYC and lending tests. Never inserts money movements. */
trait Phase4Fixtures
{
    protected object $t;
    /** @var array<string, User> */
    protected array $u = [];

    protected function bootPhase4(): void
    {
        $this->t = $this->tenant('P4');
        $this->seedAccessCatalogue();
        $this->u = [
            'owner' => $this->t->owner,
            'manager' => $this->staff($this->t, 'p4-manager', 'Branch Manager'),
            'officer' => $this->staff($this->t, 'p4-officer', 'Loan Officer'),
            'officer2' => $this->staff($this->t, 'p4-officer2', 'Loan Officer'),
            'analyst' => $this->staff($this->t, 'p4-analyst', 'Credit Analyst'),
            'approver1' => $this->staff($this->t, 'p4-approver1', 'Credit Approver'),
            'approver2' => $this->staff($this->t, 'p4-approver2', 'Credit Approver'),
        ];
        // The register entry point (loans.approvals.decide) is not in a seeded role: grant it explicitly.
        foreach (['approver1', 'approver2'] as $who) {
            $this->allow($this->u[$who], 'loans.approvals.decide');
            $this->allow($this->u[$who], 'loans.approvals.view');
        }
        $this->allow($this->u['officer'], 'loans.disbursements.create');
        $this->allow($this->u['manager'], 'loans.applications.disburse');
        $this->allow($this->u['manager'], 'loans.disbursements.create');
        $approverRole = (int) DB::table('sys_roles')->where('tenant_id', $this->t->id)->where('name', 'Credit Approver')->value('id');
        $this->limit(['role_id' => $approverRole], '1000000');
    }

    protected function allow(User $user, string $code, ?int $branchId = null, string $effect = 'allow'): void
    {
        $permissionId = DB::table('sys_permissions')->where('code', $code)->value('id');
        $this->assertNotNull($permissionId, "Permission {$code} missing from the catalogue");
        DB::table('sys_user_permissions')->insert(['tenant_id' => $this->t->id, 'user_id' => $user->id,
            'permission_id' => $permissionId, 'effect' => $effect, 'branch_id' => $branchId,
            'created_at' => now(), 'updated_at' => now()]);
        app(\App\Services\Access\PermissionResolver::class)->forget();
    }

    protected function limit(array $owner, string $amount, string $type = 'loan_approval'): void
    {
        DB::table('sys_approval_limits')->insert($owner + ['role_id' => null, 'user_id' => null, 'tenant_id' => $this->t->id,
            'transaction_type' => $type, 'currency_code' => 'TZS', 'maximum_amount' => $amount, 'active' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }

    protected function setting(string $key, mixed $value): void
    {
        DB::table('tenant_settings')->updateOrInsert(['tenant_id' => $this->t->id, 'setting_key' => $key],
            ['setting_value' => json_encode(['value' => $value]), 'category' => explode('.', $key)[0], 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function as(string $who): static
    {
        app(\App\Services\Access\PermissionResolver::class)->forget();
        $this->flushSession();
        return $this->asMember($this->u[$who], $this->t->id);
    }

    /** A client that already meets the credit rule (active, KYC approved), with phone and next of kin. */
    protected function eligibleClient(array $extra = []): int
    {
        $id = DB::table('client_profiles')->insertGetId($extra + [
            'tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'uuid' => (string) Str::uuid(),
            'client_number' => 'C-' . Str::upper(Str::random(8)), 'client_type' => 'individual', 'first_name' => 'Asha',
            'last_name' => 'Borrower', 'phone' => '+255700000001', 'kyc_status' => 'approved', 'status' => 'active',
            'registered_by' => $this->u['officer']->id, 'registered_at' => now(), 'kyc_version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_contacts')->insert(['tenant_id' => $this->t->id, 'client_id' => $id, 'full_name' => 'Kin Person',
            'relationship' => 'sibling', 'phone' => '+255700000002', 'is_emergency' => 1, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    protected function product(array $extra = []): int
    {
        return DB::table('loan_products')->insertGetId($extra + [
            'tenant_id' => $this->t->id, 'code' => 'P' . Str::upper(Str::random(5)), 'name' => 'Biashara Loan', 'currency_code' => 'TZS',
            'min_principal' => '100000.0000', 'max_principal' => '2000000.0000', 'min_term' => 1, 'max_term' => 24,
            'term_unit' => 'month', 'interest_method' => 'flat', 'annual_interest_rate' => '24.00000000',
            'repayment_frequency' => 'monthly', 'requires_guarantor' => 0, 'requires_collateral' => 0,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function fee(int $productId, string $method, ?string $amount, ?string $percentage, string $event, bool $active = true): void
    {
        DB::table('loan_product_fees')->insert(['tenant_id' => $this->t->id, 'loan_product_id' => $productId,
            'fee_code' => strtoupper($method . '_' . $event), 'name' => ucfirst($method) . ' ' . $event . ' fee',
            'calculation_method' => $method, 'amount' => $amount, 'percentage' => $percentage, 'charge_event' => $event,
            'is_refundable' => 0, 'active' => $active, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Officer creates (HTTP) and submits (HTTP) an application. Returns its id. */
    protected function submittedApplication(int $clientId, int $productId, string $amount = '1000000', array $extra = []): int
    {
        $this->as('officer')->post('/loans/applications', $extra + ['branch_id' => $this->t->branch_id, 'client_id' => $clientId,
            'loan_product_id' => $productId, 'requested_amount' => $amount, 'term' => 12, 'purpose' => 'Stock for shop'])
            ->assertSessionHasNoErrors();
        $id = (int) DB::table('loan_applications')->where('tenant_id', $this->t->id)->max('id');
        $this->as('officer')->post("/loans/applications/{$id}/submit")->assertSessionHasNoErrors();
        $this->assertSame('submitted', DB::table('loan_applications')->where('id', $id)->value('status'));
        return $id;
    }

    protected function appraise(int $applicationId, string $recommended = '1000000', string $recommendation = 'recommend_approval', string $who = 'analyst'): void
    {
        $existing = DB::table('loan_appraisals')->where('application_id', $applicationId)->value('id');
        $payload = ['income' => '900000', 'expenses' => '300000', 'existing_debt' => '100000',
            'recommended_amount' => $recommended, 'recommendation' => $recommendation, 'notes' => 'Cash flow verified at the shop.'];
        $response = $existing
            ? $this->as($who)->put("/loans/appraisals/{$existing}", $payload)
            : $this->as($who)->post('/loans/appraisals', $payload + ['application_id' => $applicationId]);
        $response->assertSessionHasNoErrors();
    }

    protected function token(int $applicationId): string
    {
        $app = DB::table('loan_applications')->where('id', $applicationId)->first();
        return app(\App\Services\Loans\LoanApprovalService::class)->decisionToken($app);
    }

    /** Decide through either entry point: 'register' (loans.approvals.decide) or 'queue' (approvals.decide). */
    protected function decideVia(string $entry, string $who, int $applicationId, array $data): \Illuminate\Testing\TestResponse
    {
        $data += ['decision_token' => $this->token($applicationId)];
        $url = $entry === 'register' ? "/loans/applications/{$applicationId}/approval" : "/approvals/{$applicationId}/decide";
        return $this->as($who)->post($url, $data);
    }
}
