<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Models\Loans\LoanApplication;
use App\Services\Clients\ClientKycWorkflowService;
use App\Services\Loans\LoanAccountService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 4: application terms, fees, officer, appraisal, approval levels and limits through BOTH decision
 * entry points, stale decisions, return/reject/reapply and the credit rule at submission and disbursement.
 */
final class LoanDecisionWorkflowTest extends MariaDbTestCase
{
    use Phase4Fixtures;

    private int $client;
    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase4();
        $this->client = $this->eligibleClient();
        $this->product = $this->product();
    }

    private function app(int $id): object
    {
        return DB::table('loan_applications')->where('id', $id)->first();
    }

    public function test_application_terms_fees_and_officer_are_validated_server_side(): void
    {
        $this->fee($this->product, 'fixed', '5000', null, 'application');
        $this->fee($this->product, 'percentage', null, '2.5', 'disbursement');
        $this->fee($this->product, 'percentage', null, '1', 'repayment');
        $this->fee($this->product, 'fixed', '99999', null, 'approval', false); // inactive: ignored
        $base = ['branch_id' => $this->t->branch_id, 'client_id' => $this->client, 'loan_product_id' => $this->product, 'term' => 12];

        $this->as('officer')->post('/loans/applications', $base + ['requested_amount' => '50000'])->assertSessionHasErrors('requested_amount');
        $this->as('officer')->post('/loans/applications', ['requested_amount' => '500000', 'term' => 36] + $base)->assertSessionHasErrors('term');
        DB::table('loan_products')->where('id', $this->product)->update(['status' => 'draft']);
        $this->as('officer')->post('/loans/applications', $base + ['requested_amount' => '500000'])->assertSessionHasErrors('loan_product_id');
        DB::table('loan_products')->where('id', $this->product)->update(['status' => 'active']);

        // A client without approved KYC cannot apply.
        $pending = $this->eligibleClient(['kyc_status' => 'pending']);
        $this->as('officer')->post('/loans/applications', ['client_id' => $pending] + $base + ['requested_amount' => '500000'])
            ->assertSessionHasErrors('client_id');

        // Browser-supplied fees are discarded; the server quote is stored.
        $id = $this->submittedApplication($this->client, $this->product, '800000', ['metadata' => json_encode(['fees' => [['amount' => '0']], 'source' => 'walk-in'])]);
        $meta = json_decode((string) $this->app($id)->metadata, true);
        $this->assertSame('walk-in', $meta['source']);
        $this->assertSame(['5000.0000', '20000.0000', '8000.0000'], array_column($meta['fees'], 'amount'));
        $this->assertSame('25000.0000', $meta['fees_upfront_total']);
        $this->assertSame($this->u['officer']->id, (int) $this->app($id)->assigned_officer_id);

        // Misconfigured fee: the product cannot be used until corrected.
        $bad = $this->product();
        $this->fee($bad, 'cash', '1000', null, 'application');
        $this->as('officer')->post('/loans/applications', ['loan_product_id' => $bad] + $base + ['requested_amount' => '500000'])
            ->assertSessionHasErrors('loan_product_id');
        $oddEvent = $this->product();
        $this->fee($oddEvent, 'fixed', '1000', null, 'Charge Event 1');
        $this->as('officer')->post('/loans/applications', ['loan_product_id' => $oddEvent] + $base + ['requested_amount' => '500000'])
            ->assertSessionHasErrors('loan_product_id');
        // Upfront fees must leave a positive net amount.
        $greedy = $this->product();
        $this->fee($greedy, 'percentage', null, '100', 'disbursement');
        $this->as('officer')->post('/loans/applications', ['loan_product_id' => $greedy] + $base + ['requested_amount' => '500000'])
            ->assertSessionHasErrors('requested_amount');

        // Submission re-checks the officer's standing and the client's eligibility.
        $this->as('officer')->post('/loans/applications', $base + ['requested_amount' => '600000'])->assertSessionHasNoErrors();
        $draft = (int) DB::table('loan_applications')->max('id');
        DB::table('branch_user_assignments')->where('user_id', $this->u['officer']->id)->update(['ended_at' => now()->subMinute()]);
        $this->as('officer2')->post("/loans/applications/{$draft}/submit")->assertSessionHasErrors('assigned_officer_id');
        DB::table('branch_user_assignments')->where('user_id', $this->u['officer']->id)->update(['ended_at' => null]);
        DB::table('client_profiles')->where('id', $this->client)->update(['kyc_status' => 'needs_review']);
        $this->as('officer')->post("/loans/applications/{$draft}/submit")->assertSessionHasErrors('client_id');
        $this->assertSame('draft', $this->app($draft)->status);
    }

    public function test_appraisal_and_maker_checker_rules(): void
    {
        $id = $this->submittedApplication($this->client, $this->product, '1000000');
        // Appraisal is required before approval (installation default).
        $this->decideVia('queue', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '900000'])->assertSessionHasErrors('approved_amount');
        $this->appraise($id, '900000');
        $this->assertSame('under_review', $this->app($id)->status);

        // The assigned officer and the appraiser cannot decide, even when holding the permission.
        $this->allow($this->u['officer'], 'approvals.decide');
        $this->allow($this->u['analyst'], 'approvals.decide');
        $this->limit(['user_id' => $this->u['analyst']->id], '5000000');
        $this->decideVia('queue', 'officer', $id, ['decision' => 'approved', 'approved_amount' => '900000'])->assertSessionHasErrors('decision');
        $this->decideVia('queue', 'analyst', $id, ['decision' => 'approved', 'approved_amount' => '900000'])->assertSessionHasErrors('decision');

        // Amount rules: not above the appraisal recommendation, not below the product minimum.
        $this->decideVia('register', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '950000'])->assertSessionHasErrors('approved_amount');
        $this->decideVia('register', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '50000'])->assertSessionHasErrors('approved_amount');
        // A stale token (page opened before the appraisal changed) is refused.
        $old = $this->token($id);
        $this->appraise($id, '850000');
        $this->as('approver1')->post("/loans/applications/{$id}/approval", ['decision' => 'approved', 'approved_amount' => '800000', 'decision_token' => $old])
            ->assertSessionHasErrors('decision');
        $this->decideVia('register', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '800000'])->assertSessionHasNoErrors();
        $app = $this->app($id);
        $this->assertSame('approved', $app->status);
        $this->assertSame('800000.0000', $app->approved_amount);
        $this->assertSame(0, DB::table('loan_approvals')->where('application_id', $id)->where('approver_user_id', $this->u['analyst']->id)->count());

        // A negative recommendation blocks approval but not rejection.
        $other = $this->submittedApplication($this->client, $this->product, '400000');
        $this->appraise($other, '0', 'recommend_rejection');
        $this->decideVia('queue', 'approver1', $other, ['decision' => 'approved', 'approved_amount' => '400000'])->assertSessionHasErrors('approved_amount');
        $this->decideVia('queue', 'approver1', $other, ['decision' => 'rejected'])->assertSessionHasErrors('notes');
        $this->decideVia('queue', 'approver1', $other, ['decision' => 'rejected', 'notes' => 'Debt service too high.'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->app($other)->status);
        $this->assertSame('Debt service too high.', $this->app($other)->rejection_reason);
    }

    public function test_two_levels_limits_and_both_entry_points(): void
    {
        $this->setting('loans.approval_levels', 2);
        // approver2 has a personal limit lower than the role limit: the highest applicable limit wins.
        $this->limit(['user_id' => $this->u['approver2']->id], '500000');
        $id = $this->submittedApplication($this->client, $this->product, '1500000');
        $this->appraise($id, '1500000');

        // Over every applicable limit (role: 1,000,000).
        $this->decideVia('register', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '1500000'])->assertSessionHasErrors('approved_amount');
        $this->decideVia('register', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '1000000'])->assertSessionHasNoErrors();
        $this->assertSame('under_review', $this->app($id)->status);
        $this->assertNull($this->app($id)->approved_amount);
        // Same approver, other entry point: one decision per approver per cycle.
        $this->decideVia('queue', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '900000'])->assertSessionHasErrors('decision');
        // Level 2 cannot raise the amount.
        $this->decideVia('queue', 'approver2', $id, ['decision' => 'approved', 'approved_amount' => '1000001'])->assertSessionHasErrors('approved_amount');
        $this->decideVia('queue', 'approver2', $id, ['decision' => 'approved', 'approved_amount' => '950000'])->assertSessionHasNoErrors();
        $app = $this->app($id);
        $this->assertSame('approved', $app->status);
        $this->assertSame('950000.0000', $app->approved_amount);
        $levels = DB::table('loan_approvals')->where('application_id', $id)->orderBy('id')->pluck('approval_level')->all();
        $this->assertSame([1, 2], array_map('intval', $levels));
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'loan.application.decision.approved')->count());
        // Levels complete: nobody else may decide.
        $this->decideVia('register', 'owner', $id, ['decision' => 'rejected', 'notes' => 'Late objection.'])->assertSessionHasErrors('decision');

        // Limits are branch-aware: a branch role assigned elsewhere carries no authority here.
        $branch2 = DB::table('branch_offices')->insertGetId(['tenant_id' => $this->t->id, 'code' => 'P4-B2', 'name' => 'B2',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sys_user_roles')->where('user_id', $this->u['approver1']->id)->update(['branch_id' => $branch2]);
        $resolver = app(\App\Services\Access\ApprovalLimitResolver::class);
        $this->assertCount(0, $resolver->applicable($this->t->id, $this->u['approver1']->id, 'loan_approval', 'TZS', (int) $this->t->branch_id));
        $this->assertCount(0, $resolver->applicable($this->t->id, $this->u['approver1']->id, 'loan_approval', 'TZS', $branch2)); // not assigned there
        // An institution-scoped role assigned without a branch applies everywhere ('institution' and legacy 'tenant').
        $role = (int) DB::table('sys_roles')->where('tenant_id', $this->t->id)->where('name', 'Credit Approver')->value('id');
        DB::table('sys_roles')->where('id', $role)->update(['scope' => 'institution']);
        DB::table('sys_user_roles')->where('user_id', $this->u['approver1']->id)->update(['branch_id' => null]);
        $this->assertCount(1, $resolver->applicable($this->t->id, $this->u['approver1']->id, 'loan_approval', 'TZS', $branch2));
        DB::table('sys_roles')->where('id', $role)->update(['scope' => 'tenant']);
        $this->assertCount(1, $resolver->applicable($this->t->id, $this->u['approver1']->id, 'loan_approval', 'TZS', $branch2));
    }

    public function test_return_resubmit_new_cycle_and_reject_is_terminal(): void
    {
        $id = $this->submittedApplication($this->client, $this->product, '700000');
        $this->appraise($id, '700000');
        $this->decideVia('register', 'approver1', $id, ['decision' => 'returned'])->assertSessionHasErrors('notes');
        $this->decideVia('register', 'approver1', $id, ['decision' => 'returned', 'notes' => 'Attach the business licence.'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $this->app($id)->status);

        // The officer edits and resubmits: a new approval cycle, and the old appraisal no longer counts.
        $this->travel(2)->seconds();
        $this->as('officer')->put("/loans/applications/{$id}", ['branch_id' => $this->t->branch_id, 'client_id' => $this->client,
            'loan_product_id' => $this->product, 'requested_amount' => '650000', 'term' => 10])->assertSessionHasNoErrors();
        $this->as('officer')->post("/loans/applications/{$id}/submit")->assertSessionHasNoErrors();
        $this->assertSame('submitted', $this->app($id)->status);
        $this->decideVia('queue', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '650000'])->assertSessionHasErrors('approved_amount');
        $this->travel(2)->seconds();
        $this->appraise($id, '650000');
        // The same approver may decide again in the new cycle.
        $this->decideVia('queue', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '650000'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->app($id)->status);
        $this->assertSame(1, (int) DB::table('loan_approvals')->where('application_id', $id)->where('decision', 'approved')->value('approval_level'));

        // Rejected is terminal; the client applies again with a new application.
        $second = $this->submittedApplication($this->client, $this->product, '300000');
        $this->decideVia('register', 'approver2', $second, ['decision' => 'rejected', 'notes' => 'Insufficient collateral cover.'])->assertSessionHasNoErrors();
        $this->as('officer')->post("/loans/applications/{$second}/submit")->assertForbidden();
        $this->as('officer')->put("/loans/applications/{$second}", ['branch_id' => $this->t->branch_id, 'client_id' => $this->client,
            'loan_product_id' => $this->product, 'requested_amount' => '300000', 'term' => 10])->assertForbidden();
        $reapply = $this->submittedApplication($this->client, $this->product, '300000');
        $this->assertNotSame($second, $reapply);
        $this->assertSame('rejected', $this->app($second)->status);
    }

    public function test_credit_rule_is_enforced_at_approval_account_opening_and_disbursement(): void
    {
        $id = $this->submittedApplication($this->client, $this->product, '500000');
        $this->appraise($id, '500000');
        // KYC invalidated after submission: approval is blocked, return/reject still possible.
        $this->actingAs($this->u['officer']);
        app(\App\Support\TenantContext::class)->set($this->t->id);
        ClientKycWorkflowService::invalidate($this->t->id, $this->client, 'profile_changed', 'Phone changed.');
        $this->decideVia('register', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '500000'])->assertSessionHasErrors('approved_amount');
        DB::table('client_profiles')->where('id', $this->client)->update(['kyc_status' => 'approved']);
        $this->decideVia('register', 'approver1', $id, ['decision' => 'approved', 'approved_amount' => '500000'])->assertSessionHasNoErrors();

        // Phase 6 (V1-D46): the final approval opened the undisbursed account exactly once, in the decision transaction.
        $this->assertSame(1, DB::table('loan_accounts')->where('application_id', $id)->count());
        $account = DB::table('loan_accounts')->where('application_id', $id)->first();
        $this->assertSame(['pending_disbursement', '500000.0000', '0.0000'], [$account->status, (string) $account->principal_amount, (string) $account->principal_outstanding]);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'loan.account.opened')->where('entity_id', $account->id)
            ->where('after_values', 'like', '%final_approval%')->exists());

        // A legacy approved application without an account (approved before Phase 6): authorised resumption, and the
        // credit rule still applies. The client is suspended: no account.
        $legacy = (array) DB::table('loan_applications')->where('id', $id)->first();
        unset($legacy['id']);
        $legacyId = DB::table('loan_applications')->insertGetId(array_merge($legacy, ['uuid' => (string) \Illuminate\Support\Str::uuid(),
            'application_number' => 'LEG-' . $id, 'created_at' => now(), 'updated_at' => now()]));
        DB::table('client_profiles')->where('id', $this->client)->update(['status' => 'suspended']);
        app(\App\Services\Access\PermissionResolver::class)->forget();
        $this->actingAs($this->u['manager']);
        app(\App\Support\TenantContext::class)->set($this->t->id);
        try {
            app(LoanAccountService::class)->openFromApprovedApplication(LoanApplication::query()->findOrFail($legacyId));
            $this->fail('A loan account was opened for an ineligible client.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('application', $e->errors());
        }
        $this->assertSame(0, DB::table('loan_accounts')->where('application_id', $legacyId)->count());

        DB::table('client_profiles')->where('id', $this->client)->update(['status' => 'active']);
        $resumed = app(LoanAccountService::class)->openFromApprovedApplication(LoanApplication::query()->findOrFail($legacyId));
        $this->assertSame('pending_disbursement', $resumed->status);
        $this->assertSame($resumed->id, app(LoanAccountService::class)->openFromApprovedApplication(LoanApplication::query()->findOrFail($legacyId))->id, 'retry-safe');
        $this->assertSame($account->id, app(LoanAccountService::class)->openFromApprovedApplication(LoanApplication::query()->findOrFail($id))->id);
        DB::table('client_profiles')->where('id', $this->client)->update(['kyc_status' => 'pending']);
        $this->as('officer')->post("/loans/applications/{$id}/disburse", ['payment_method' => 'mobile_money'])->assertSessionHasErrors('loan_id');
        $this->assertSame(0, DB::table('loan_disbursements')->where('loan_id', $account->id)->count());
    }

    public function test_decision_pages_show_the_same_rule_and_carry_the_token(): void
    {
        $id = $this->submittedApplication($this->client, $this->product, '600000');
        $this->as('approver1')->get("/approvals/{$id}")->assertOk()->assertSee('Approval is blocked')
            ->assertSee('name="decision_token"', false)->assertDontSee('<option value="approved"', false);
        $this->appraise($id, '600000');
        $token = $this->token($id);
        $this->as('approver1')->get("/approvals/{$id}")->assertOk()->assertSee('Authorized for approval level 1 of 1')
            ->assertSee($token)->assertSee('<option value="approved"', false);
        $this->as('approver1')->get('/approvals')->assertOk()->assertSee('Eligible');
        $this->as('approver1')->get('/approvals/mine')->assertOk()->assertSee($this->app($id)->application_number);
        $this->as('approver1')->get('/loans/approvals')->assertOk()->assertSee($token);
        // Someone who may only view sees why they cannot act, and no decision form.
        $this->allow($this->u['officer'], 'approvals.view');
        $this->as('officer')->get("/approvals/{$id}")->assertOk()->assertSee('View only')->assertDontSee('name="decision_token"', false);
    }

    public function test_institution_settings_drive_the_policy(): void
    {
        $this->actingAs($this->u['owner']);
        app(\App\Support\TenantContext::class)->set($this->t->id);
        $values = app(\App\Services\Tenants\TenantSettingsService::class)->values();
        $this->assertSame(1, (int) $values['loans.approval_levels']);
        $this->assertTrue((bool) $values['loans.require_appraisal']);
        $form = array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : $v, $values);

        $this->as('owner')->put('/tenant/settings', ['settings' => ['loans.approval_levels' => '11'] + $form])->assertSessionHasErrors();
        $this->as('owner')->put('/tenant/settings', ['settings' => ['loans.approval_levels' => '1.5'] + $form])->assertSessionHasErrors();
        $this->as('owner')->put('/tenant/settings', ['settings' => ['loans.approval_levels' => '3', 'loans.require_appraisal' => '0',
            'kyc.legacy_verified_eligible' => '1'] + $form])->assertSessionHasNoErrors();
        $this->assertSame(3, \App\Support\TenantPolicy::approvalLevels($this->t->id));
        $this->assertFalse(\App\Support\TenantPolicy::requireAppraisal($this->t->id));
        $this->assertTrue(\App\Support\TenantPolicy::legacyVerifiedEligible($this->t->id));
        // Another institution keeps the installation defaults.
        $other = $this->tenant('P4O');
        $this->assertSame(1, \App\Support\TenantPolicy::approvalLevels($other->id));
        $this->assertTrue(\App\Support\TenantPolicy::requireAppraisal($other->id));
        // A loan officer cannot change them.
        $this->as('officer')->put('/tenant/settings', ['settings' => $form])->assertForbidden();
    }

    /** Decision D-17: a lower amount than the previous level is allowed, and approval limits cumulate per client exposure. */
    public function test_approval_limits_cumulate_per_client_exposure(): void
    {
        $service = app(\App\Services\Loans\LoanApprovalService::class);
        $first = $this->submittedApplication($this->client, $this->product, '600000');
        $this->appraise($first, '600000');
        $this->decideVia('queue', 'approver1', $first, ['decision' => 'approved', 'approved_amount' => '600000'])->assertSessionHasNoErrors();
        // The approved, undisbursed account counts with its full principal.
        $this->assertSame('600000.0000', $service->clientExposure($this->t->id, $this->client, 'TZS'));
        $this->assertSame('0.0000', $service->clientExposure($this->t->id, $this->client, 'TZS', $first));

        $second = $this->submittedApplication($this->client, $this->product, '500000');
        $this->appraise($second, '500000');
        $this->actingAs($this->u['approver2']);
        app(\App\Support\TenantContext::class)->set($this->t->id);
        $check = $service->eligibility($this->app($second));
        $this->assertSame(['1000000.0000', '600000.0000', '400000.0000', true],
            [$check['limit'], $check['exposure'], $check['headroom'], $check['can_approve']]);
        // 500,000 alone is inside the 1,000,000 limit, but 600,000 + 500,000 is not.
        $this->decideVia('register', 'approver2', $second, ['decision' => 'approved', 'approved_amount' => '500000'])
            ->assertSessionHasErrors(['approved_amount' => 'The client\'s existing exposure of 600000.0000 plus this amount exceeds your approval limit of 1000000.0000; you may approve at most 400000.0000.']);
        $this->decideVia('register', 'approver2', $second, ['decision' => 'approved', 'approved_amount' => '400000'])->assertSessionHasNoErrors();
        $this->assertSame('400000.0000', $this->app($second)->approved_amount);

        // An active loan counts with its outstanding principal; closed and written-off loans do not count.
        DB::table('loan_accounts')->where('application_id', $first)->update(['status' => 'active', 'principal_outstanding' => '250000']);
        DB::table('loan_accounts')->where('application_id', $second)->update(['status' => 'closed']);
        $this->assertSame('250000.0000', $service->clientExposure($this->t->id, $this->client, 'TZS'));
        $this->assertSame('0.0000', $service->clientExposure($this->t->id, $this->client, 'USD'));

        // With the limit used up the approver may still reject or return, but not approve.
        DB::table('loan_accounts')->where('application_id', $first)->update(['principal_outstanding' => '1000000']);
        $third = $this->submittedApplication($this->client, $this->product, '300000');
        $this->appraise($third, '300000');
        $this->actingAs($this->u['approver1']);
        app(\App\Support\TenantContext::class)->set($this->t->id);
        $check = $service->eligibility($this->app($third));
        $this->assertTrue($check['allowed']);
        $this->assertFalse($check['can_approve']);
        $this->assertStringContainsString('limits cumulate per client', (string) $check['approve_reason']);
        $this->decideVia('queue', 'approver1', $third, ['decision' => 'approved', 'approved_amount' => '300000'])->assertSessionHasErrors('approved_amount');
        $this->decideVia('queue', 'approver1', $third, ['decision' => 'returned', 'notes' => 'Exposure above authority.'])->assertSessionHasNoErrors();

        // Multi-level: level 2 may approve less than level 1, inside its own cumulative headroom.
        $this->setting('loans.approval_levels', 2);
        $other = $this->eligibleClient();
        $multi = $this->submittedApplication($other, $this->product, '900000');
        $this->appraise($multi, '900000');
        $this->decideVia('register', 'approver1', $multi, ['decision' => 'approved', 'approved_amount' => '900000'])->assertSessionHasNoErrors();
        $this->decideVia('queue', 'approver2', $multi, ['decision' => 'approved', 'approved_amount' => '700000'])->assertSessionHasNoErrors();
        $this->assertSame(['approved', '700000.0000'], [$this->app($multi)->status, $this->app($multi)->approved_amount]);
    }
}
