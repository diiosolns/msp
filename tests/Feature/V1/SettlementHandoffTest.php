<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TestProviderAdapter;

/**
 * Phase 5 trusted settlement handoff on MariaDB: business record -> settlement instruction -> independent evidence
 * (checker or verified provider callback) -> domain journal through maker/checker posting -> finalisation of the record.
 */
final class SettlementHandoffTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    private int $cashMethod;
    private int $bankMethod;
    private int $momoMethod;
    private int $cashbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase5();
        $method = fn (string $code, string $type) => DB::table('pay_methods')->insertGetId(['tenant_id' => $this->t->id, 'code' => $code, 'name' => $code,
            'method_type' => $type, 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->cashMethod = $method('CASH', 'cash');
        $this->bankMethod = $method('BANK', 'bank_transfer');
        $this->momoMethod = $method('MOMO', 'mobile_money');
        $this->cashbox = DB::table('acc_cashboxes')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'code' => 'TILL-1',
            'name' => 'Till 1', 'gl_account_id' => $this->gl['cash'], 'custodian_user_id' => $this->u['cashier']->id, 'opening_balance' => '0',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function loan(string $principal = '500.0000'): int
    {
        $t = $this->t;
        $client = DB::table('client_profiles')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'client_number' => 'C-' . Str::random(6), 'client_type' => 'individual', 'kyc_status' => 'verified', 'status' => 'active', 'registered_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('loan_products')->insertGetId(['tenant_id' => $t->id, 'code' => 'LP' . Str::random(4), 'name' => 'LP', 'currency_code' => 'TZS',
            'min_principal' => '1', 'max_principal' => '1000000', 'term_unit' => 'month', 'interest_method' => 'flat', 'annual_interest_rate' => '0',
            'repayment_frequency' => 'monthly', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $application = DB::table('loan_applications')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'application_number' => 'A-' . Str::random(6), 'client_id' => $client, 'loan_product_id' => $product, 'requested_amount' => $principal,
            'term_unit' => 'month', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $loan = DB::table('loan_accounts')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'loan_number' => 'L-' . Str::random(6), 'application_id' => $application, 'client_id' => $client, 'loan_product_id' => $product, 'currency_code' => 'TZS',
            'principal_amount' => $principal, 'annual_interest_rate' => '0', 'interest_method' => 'flat', 'term_unit' => 'month',
            'repayment_frequency' => 'monthly', 'principal_outstanding' => $principal, 'interest_outstanding' => '0', 'fees_outstanding' => '0',
            'penalty_outstanding' => '0', 'total_paid' => '0', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('loan_schedules')->insert(['tenant_id' => $t->id, 'loan_id' => $loan, 'installment_number' => 1,
            'due_date' => '2026-03-01', 'opening_principal' => $principal, 'principal_due' => $principal,
            'interest_due' => '0', 'fees_due' => '0', 'penalty_due' => '0', 'principal_paid' => '0', 'interest_paid' => '0', 'fees_paid' => '0',
            'penalty_paid' => '0', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        return $loan;
    }

    /** Cashier captures a pending repayment through the repayment screen. */
    private function repayment(int $loan, string $amount, string $method = 'cash'): int
    {
        $this->as('cashier')->post(route('loans.repayments.store'), ['loan_id' => $loan, 'amount' => $amount, 'payment_method' => $method,
            'value_date' => '2026-02-10', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect();
        return $this->lastId('loan_repayments');
    }

    private function settlement(): object
    {
        return DB::table('pay_transactions')->where('id', $this->lastId('pay_transactions'))->first();
    }

    private function deliver(string $body, ?string $secret = null, ?int $ts = null)
    {
        $headers = TestProviderAdapter::sign($secret ?? $this->secret, $body, $ts);
        $key = DB::table('tenant_integrations')->where('id', $this->integration)->value('webhook_key');
        $this->app['auth']->forgetGuards();
        return $this->call('POST', route('payments.callbacks', $key), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_TEST_TIMESTAMP' => $headers['X-Test-Timestamp'], 'HTTP_X_TEST_SIGNATURE' => $headers['X-Test-Signature'],
        ], $body);
    }

    private function event(object $p, array $over = []): string
    {
        return json_encode($over + ['event_id' => 'evt-' . Str::random(8), 'type' => 'payment.succeeded', 'reference' => $p->uuid,
            'provider_reference' => 'TP-' . Str::random(6), 'amount' => $p->amount, 'currency' => 'TZS', 'direction' => $p->direction], JSON_THROW_ON_ERROR);
    }

    public function test_cash_repayment_needs_an_independent_checker_and_a_posted_domain_journal(): void
    {
        $loan = $this->loan();
        $repayment = $this->repayment($loan, '120.5000');
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_repayment', 'source_id' => $repayment,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox])->assertSessionHasNoErrors();
        $p = $this->settlement();
        $this->assertSame(['pending', 'awaiting_evidence', 'inbound', 'loan_repayment', '120.5000'], [$p->status, $p->settlement_status, $p->direction, $p->source_type, $p->amount]);
        // Opening again is idempotent: same instruction, no second row.
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_repayment', 'source_id' => $repayment,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('pay_transactions')->where('source_type', 'loan_repayment')->where('source_id', $repayment)->count());

        $this->as('cashier')->post(route('payments.settlements.evidence', $p->id), ['reference' => 'RCPT-0001'])->assertSessionHasNoErrors();
        // The cashier who took the money cannot confirm it; nor can a user without the confirm permission.
        $this->as('cashier')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'RCPT-0001', 'amount' => '120.5000'])->assertForbidden();
        $this->as('acc')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'RCPT-0001', 'amount' => '120.5000'])->assertForbidden();
        // The checker re-keys the evidence; a mismatch is refused.
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'RCPT-0001', 'amount' => '120.0000'])->assertSessionHasErrors('reference');
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'RCPT-0001', 'amount' => '120.5000'])->assertSessionHasNoErrors();
        $this->assertSame(['completed', 'settled'], [$this->settlement()->status, $this->settlement()->settlement_status]);
        $this->assertSame('pending', DB::table('loan_repayments')->where('id', $repayment)->value('status'), 'settled is not yet posted');
        $this->assertSame('pending_journal', DB::table('acc_cash_movements')->where('cashbox_id', $this->cashbox)->value('status'));

        // Accounting maker drafts the domain journal from the GL mapping; the poster is a different accountant.
        $this->as('cashier')->post(route('payments.settlements.journal', $p->id), ['posting_date' => '2026-02-10'])->assertForbidden();
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => '2026-02-10'])->assertRedirect();
        $journal = (int) $this->settlement()->journal_entry_id;
        $lines = DB::table('acc_journal_lines')->where('journal_entry_id', $journal)->orderBy('id')->get(['account_id', 'debit', 'credit'])
            ->map(fn ($l) => [(int) $l->account_id, $l->debit, $l->credit])->all();
        $this->assertSame([[$this->gl['cash'], '120.5000', '0.0000'], [$this->gl['loans'], '0.0000', '120.5000']], $lines);
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => '2026-02-10'])->assertRedirect();
        $this->assertSame(1, DB::table('acc_journal_entries')->where('source_module', 'settlement')->count(), 'journal drafting is idempotent');
        $this->approveAndPost($journal);

        // Posting by an accountant cannot post the loan repayment (no loans permission); the state stays visible.
        $p = $this->settlement();
        $this->assertSame('journal_posted', $p->settlement_status);
        $this->assertStringContainsString('authorised', (string) $p->settlement_error);
        $this->assertSame('posted', DB::table('acc_cash_movements')->where('cashbox_id', $this->cashbox)->value('status'));
        $this->as('manager')->get(route('payments.settlements.index'))->assertOk()->assertSee('journal posted');

        $this->as('cashier')->post(route('payments.settlements.complete', $p->id))->assertSessionHasNoErrors();
        $this->as('cashier')->post(route('payments.settlements.complete', $p->id))->assertSessionHasNoErrors(); // retry is a no-op
        $this->assertSame(2, (int) $this->settlement()->settlement_attempts, 'automatic attempt after posting + the cashier');
        $this->assertSame(1, DB::table('loan_repayment_allocations')->where('repayment_id', $repayment)->count(), 'retry did not post twice');
        $this->assertSame('completed', $this->settlement()->settlement_status);
        $this->assertSame('posted', DB::table('loan_repayments')->where('id', $repayment)->value('status'));
        $this->assertSame('379.5000', DB::table('loan_accounts')->where('id', $loan)->value('principal_outstanding'));
        $this->assertSame('120.5000', DB::table('acc_account_balances')->where('account_id', $this->gl['cash'])->value('period_debit'));
        $show = $this->as('manager')->get(route('payments.settlements.show', $p->id))->assertOk();
        $this->assertStringNotContainsString('bg-danger-lt', $show->getContent(), 'every integrity check passes');
        // Evidence references cannot be reused by another settlement.
        $other = $this->repayment($loan, '10.0000');
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_repayment', 'source_id' => $other,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox]);
        $this->as('cashier')->post(route('payments.settlements.evidence', $this->settlement()->id), ['reference' => 'RCPT-0001'])->assertSessionHasErrors('reference');
    }

    public function test_provider_callbacks_are_verified_deduplicated_and_conflicts_recorded(): void
    {
        $loan = $this->loan();
        $repayment = $this->repayment($loan, '80.0000', 'mobile_money');
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_repayment', 'source_id' => $repayment,
            'method_id' => $this->momoMethod, 'integration_id' => $this->integration])->assertSessionHasNoErrors();
        $p = $this->settlement();
        // Provider channels never accept manual evidence.
        $this->as('cashier')->post(route('payments.settlements.evidence', $p->id), ['reference' => 'MANUAL-1'])->assertStatus(422);

        $this->deliver($this->event($p), 'wrong-secret')->assertStatus(401);
        $this->deliver($this->event($p), null, time() - 3600)->assertStatus(401);
        $this->deliver($this->event($p, ['amount' => '81.0000', 'event_id' => 'evt-mismatch']))->assertOk()->assertJson(['outcome' => 'mismatch']);
        $this->assertSame('exception', $this->settlement()->settlement_status);
        $this->as('cashier')->post(route('payments.settlements.resolve', $p->id), ['note' => 'Provider confirmed the 81.00 was a test message'])->assertForbidden();
        $this->as('manager')->post(route('payments.settlements.resolve', $p->id), ['note' => 'Provider confirmed the 81.00 was a test message'])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_evidence', $this->settlement()->settlement_status);

        $body = $this->event($p, ['event_id' => 'evt-ok', 'provider_reference' => 'TP-OK-1']);
        $this->deliver($body)->assertOk()->assertJson(['status' => 'accepted', 'outcome' => 'processed']);
        $this->assertSame(['completed', 'settled', 'signed_callback', 'TP-OK-1'], [$this->settlement()->status, $this->settlement()->settlement_status,
            $this->settlement()->evidence_type, $this->settlement()->provider_reference]);
        $this->deliver($body)->assertOk()->assertJson(['status' => 'duplicate']);                         // replayed delivery
        $this->deliver($this->event($p, ['event_id' => 'evt-ok', 'provider_reference' => 'TP-OTHER']))->assertStatus(409); // same id, different body
        $this->assertSame(3, (int) DB::table('pay_webhook_events')->where('provider_event_id', 'evt-ok')->value('delivery_count'), 'every delivery is counted');
        $this->deliver($this->event($p, ['event_id' => 'evt-late', 'type' => 'payment.failed', 'failure_reason' => 'timeout']))->assertOk()->assertJson(['outcome' => 'conflict']);
        $this->assertSame(['completed', 'disputed'], [$this->settlement()->status, $this->settlement()->settlement_status], 'a late failure never reverses a confirmed settlement silently');
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => '2026-02-10'])->assertStatus(422); // disputed blocks the journal
        $this->as('manager')->post(route('payments.settlements.resolve', $p->id), ['note' => 'Provider statement shows the funds received; failure was a retry artefact'])->assertSessionHasNoErrors();
        $this->assertSame('settled', $this->settlement()->settlement_status);
        // A conflict raised after the journal draft blocks posting until resolved.
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => '2026-02-10'])->assertRedirect();
        $journal = (int) $this->settlement()->journal_entry_id;
        $this->deliver($this->event($p, ['event_id' => 'evt-second', 'provider_reference' => 'TP-OK-2']))->assertOk()->assertJson(['outcome' => 'conflict']);
        $this->assertSame('disputed', $this->settlement()->settlement_status);
        $this->as('acc')->post(route('accounting.journals.submit', $journal), ['assigned_to' => $this->u['acc2']->id])->assertSessionHasNoErrors();
        $this->as('acc2')->post(route('accounting.journals.post', $journal))->assertStatus(422);
        $this->assertNotSame('posted', DB::table('acc_journal_entries')->where('id', $journal)->value('status'));
        $this->as('manager')->post(route('payments.settlements.resolve', $p->id), ['note' => 'Second success was a provider duplicate under a new reference'])->assertSessionHasNoErrors();
        $this->assertSame('journal_pending', $this->settlement()->settlement_status);
        $this->as('acc2')->post(route('accounting.journals.post', $journal))->assertSessionHasNoErrors();
        $this->assertSame('posted', DB::table('acc_journal_entries')->where('id', $journal)->value('status'));
        $this->deliver($this->event($p, ['event_id' => 'evt-unknown', 'reference' => (string) Str::uuid()]))->assertOk()->assertJson(['outcome' => 'unmatched']);
        $this->assertSame('pending', DB::table('loan_repayments')->where('id', $repayment)->value('status'), 'a callback alone never posts the repayment');

        // A failed instruction releases the record for a new attempt; success after failure is a conflict.
        $second = $this->repayment($loan, '5.0000', 'mobile_money');
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_repayment', 'source_id' => $second,
            'method_id' => $this->momoMethod, 'integration_id' => $this->integration]);
        $q = $this->settlement();
        $this->deliver($this->event($q, ['event_id' => 'evt-f', 'type' => 'payment.failed', 'failure_reason' => 'insufficient funds']))->assertOk()->assertJson(['outcome' => 'processed']);
        $this->deliver($this->event($q, ['event_id' => 'evt-s']))->assertOk()->assertJson(['outcome' => 'conflict']);
        $this->assertSame('failed', DB::table('pay_transactions')->where('id', $q->id)->value('status'));
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_repayment', 'source_id' => $second,
            'method_id' => $this->momoMethod, 'integration_id' => $this->integration])->assertSessionHasNoErrors();
        $this->assertNotSame($q->id, $this->settlement()->id);

        // No adapter configured (production default): callbacks fail closed.
        config(['settlement.adapters.testpay' => null]);
        $this->deliver($this->event($p, ['event_id' => 'evt-noadapter']))->assertStatus(401);
    }

    public function test_partial_refused_and_over_refunds_and_settled_refund(): void
    {
        $original = $this->completedPayment('100.0000', 'TP-REF', '2026-02-01 08:00:00', ['provider' => 'testpay', 'source_type' => null]);
        $this->allow($this->u['acc'], 'payments.refunds.create', $this->t->branch_id);
        $request = fn (string $amount) => $this->as('acc')->post(route('payments.refunds.store'), ['payment_transaction_id' => $original, 'amount' => $amount, 'reason' => 'Client overpaid the instalment']);
        $request('100.0001')->assertSessionHasErrors('amount');
        $request('60.0000')->assertSessionHasNoErrors();
        $partial = $this->lastId('pay_refunds');
        $request('40.0001')->assertSessionHasErrors('amount');
        $request('40.0000')->assertSessionHasNoErrors();
        $refused = $this->lastId('pay_refunds');

        $this->as('acc')->post(route('payments.refunds.decide', $partial), ['decision' => 'approve'])->assertForbidden();
        $this->as('owner')->post(route('payments.refunds.decide', $refused), ['decision' => 'reject'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('pay_refunds')->where('id', $refused)->value('decided_at'));
        // A refused refund cannot be settled.
        $this->as('acc')->post(route('payments.settlements.store'), ['source_type' => 'payment_refund', 'source_id' => $refused,
            'method_id' => $this->bankMethod, 'bank_account_id' => $this->bankAccount])->assertSessionHasErrors('source');
        // The refused amount is available again.
        $request('40.0000')->assertSessionHasNoErrors();

        $this->as('owner')->post(route('payments.refunds.decide', $partial), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('payments.settlements.store'), ['source_type' => 'payment_refund', 'source_id' => $partial,
            'method_id' => $this->bankMethod, 'bank_account_id' => $this->bankAccount])->assertSessionHasNoErrors();
        $out = $this->settlement();
        $this->assertSame(['outbound', '60.0000'], [$out->direction, $out->amount]);
        $this->as('acc')->post(route('payments.settlements.evidence', $out->id), ['reference' => 'BANK-ADV-77'])->assertSessionHasNoErrors();
        $this->as('manager')->post(route('payments.settlements.confirm', $out->id), ['reference' => 'BANK-ADV-77', 'amount' => '60.0000'])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('payments.settlements.journal', $out->id), ['posting_date' => '2026-02-11']);
        $this->approveAndPost((int) $this->settlement()->journal_entry_id);
        $this->assertSame('completed', $this->settlement()->settlement_status);
        $refund = DB::table('pay_refunds')->where('id', $partial)->first();
        $this->assertSame(['completed', $out->id], [$refund->status, (int) $refund->payment_transaction_out_id]);
        $this->assertSame('100.0000', DB::table('pay_transactions')->where('id', $original)->value('amount'), 'original payment unchanged');
    }

    public function test_expense_approval_and_bank_settlement(): void
    {
        $category = DB::table('acc_expense_categories')->insertGetId(['tenant_id' => $this->t->id, 'code' => 'OFF', 'name' => 'Office',
            'gl_account_id' => $this->gl['office'], 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $expense = DB::table('acc_expenses')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'expense_number' => 'EXP-1',
            'category_id' => $category, 'description' => 'Printer toner', 'expense_date' => '2026-02-12', 'amount' => '45.2500', 'currency_code' => 'TZS',
            'tax_amount' => '0.0000', 'status' => 'draft', 'requested_by' => $this->u['acc']->id, 'created_at' => now(), 'updated_at' => now()]);
        // Unapproved expenses cannot be paid.
        $this->as('acc')->post(route('payments.settlements.store'), ['source_type' => 'expense_payment', 'source_id' => $expense,
            'method_id' => $this->bankMethod, 'bank_account_id' => $this->bankAccount])->assertSessionHasErrors('source');
        $this->as('acc')->post(route('accounting.expenses.approve', $expense))->assertForbidden(); // requester
        $this->as('acc2')->post(route('accounting.expenses.approve', $expense))->assertSessionHasNoErrors();
        $this->as('acc')->get(route('accounting.expenses.show', $expense))->assertOk()->assertSee('45.2500');

        $this->as('acc')->post(route('payments.settlements.store'), ['source_type' => 'expense_payment', 'source_id' => $expense,
            'method_id' => $this->bankMethod, 'bank_account_id' => $this->bankAccount])->assertSessionHasNoErrors();
        $p = $this->settlement();
        $this->as('acc')->post(route('payments.settlements.evidence', $p->id), ['reference' => 'CHQ-5001'])->assertSessionHasNoErrors();
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'CHQ-5001', 'amount' => '45.2500'])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => '2026-02-12']);
        $journal = (int) $this->settlement()->journal_entry_id;
        $this->assertSame([[$this->gl['office'], '45.2500', '0.0000'], [$this->gl['bank'], '0.0000', '45.2500']],
            DB::table('acc_journal_lines')->where('journal_entry_id', $journal)->orderBy('id')->get()->map(fn ($l) => [(int) $l->account_id, $l->debit, $l->credit])->all());
        // Closed period: the domain journal respects fiscal-period rules.
        DB::table('acc_fiscal_periods')->where('tenant_id', $this->t->id)->where('period_number', 3)->update(['status' => 'closed']);
        $this->approveAndPost($journal);
        $e = DB::table('acc_expenses')->where('id', $expense)->first();
        $this->assertSame(['paid', $journal, $p->id], [$e->status, (int) $e->journal_entry_id, (int) $e->payment_transaction_id]);

        // A domain journal cannot be dated in a closed period, and foreign currency is refused (no rate source).
        $other = DB::table('acc_expenses')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'expense_number' => 'EXP-2',
            'category_id' => $category, 'description' => 'Paper', 'expense_date' => '2026-03-02', 'amount' => '5.0000', 'currency_code' => 'TZS',
            'tax_amount' => '0.0000', 'status' => 'approved', 'requested_by' => $this->u['acc']->id, 'approved_by' => $this->u['acc2']->id,
            'created_at' => now(), 'updated_at' => now()]);
        $this->as('acc')->post(route('payments.settlements.store'), ['source_type' => 'expense_payment', 'source_id' => $other,
            'method_id' => $this->bankMethod, 'bank_account_id' => $this->bankAccount]);
        $q = $this->settlement();
        $this->as('acc')->post(route('payments.settlements.evidence', $q->id), ['reference' => 'CHQ-5002']);
        $this->as('manager')->post(route('payments.settlements.confirm', $q->id), ['reference' => 'CHQ-5002', 'amount' => '5.0000']);
        $this->as('acc')->post(route('payments.settlements.journal', $q->id), ['posting_date' => '2026-03-02'])->assertStatus(422);
        $this->assertNull($this->settlement()->journal_entry_id);
    }

    public function test_savings_deposit_posts_only_from_its_own_verified_settlement(): void
    {
        $t = $this->t;
        $client = DB::table('client_profiles')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'client_number' => 'C-SAV', 'client_type' => 'individual', 'kyc_status' => 'verified', 'status' => 'active', 'registered_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('savings_products')->insertGetId(['tenant_id' => $t->id, 'code' => 'SAV', 'name' => 'Savings', 'product_type' => 'voluntary',
            'currency_code' => 'TZS', 'min_opening_balance' => '0', 'min_balance' => '0', 'annual_interest_rate' => '0', 'interest_calculation' => 'daily_balance',
            'interest_posting_frequency' => 'monthly', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $account = DB::table('savings_accounts')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'account_number' => 'SA-1', 'client_id' => $client, 'savings_product_id' => $product, 'currency_code' => 'TZS', 'ledger_balance' => '0',
            'available_balance' => '0', 'accrued_interest' => '0', 'status' => 'active', 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->allow($this->u['manager'], 'savings.transactions.approve', $t->branch_id);
        $this->allow($this->u['cashier'], 'savings.transactions.post', $t->branch_id);

        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $account, 'amount' => '33.3333', 'value_date' => '2026-02-15'])->assertSessionHasNoErrors();
        $deposit = $this->lastId('savings_transactions');
        // Not settleable before the savings maker-checker approval.
        $open = fn () => $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'savings_deposit', 'source_id' => $deposit,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox]);
        $open()->assertSessionHasErrors('source');
        $this->as('manager')->post(route('savings.transactions.approve', $deposit))->assertSessionHasNoErrors();
        $open()->assertSessionHasNoErrors();
        $p = $this->settlement();
        $this->as('cashier')->post(route('payments.settlements.evidence', $p->id), ['reference' => 'RCPT-SAV-1']);
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'RCPT-SAV-1', 'amount' => '33.3333'])->assertSessionHasNoErrors();

        // Evidence belonging to another record is refused by the savings service itself.
        $foreign = $this->completedPayment('33.3333', 'TP-FOREIGN', '2026-02-15 08:00:00');
        $this->actingAs($this->u['cashier']);
        app(\App\Support\TenantContext::class)->set($this->t->id);
        try {
            app(\App\Services\Savings\SavingsTransactionService::class)->postConfirmed($deposit, $foreign, 1);
            $this->fail('foreign evidence accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }

        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => '2026-02-15'])->assertSessionHasNoErrors()->assertRedirect();
        $journal = (int) DB::table('pay_transactions')->where('id', $p->id)->first()->journal_entry_id;
        $this->approveAndPost($journal);
        $this->assertSame('journal_posted', DB::table('pay_transactions')->where('id', $p->id)->first()->settlement_status, 'the accountant may not post savings');
        $this->as('cashier')->post(route('payments.settlements.complete', $p->id))->assertSessionHasNoErrors();
        $tx = DB::table('savings_transactions')->where('id', $deposit)->first();
        $this->assertSame(['posted', $p->id, $journal, '33.3333'], [$tx->status, (int) $tx->payment_transaction_id, (int) $tx->journal_entry_id, $tx->balance_after]);
        $this->assertSame('33.3333', DB::table('savings_accounts')->where('id', $account)->value('ledger_balance'));
        $this->assertSame([[$this->gl['cash'], '33.3333', '0.0000'], [$this->gl['savings'], '0.0000', '33.3333']],
            DB::table('acc_journal_lines')->where('journal_entry_id', $journal)->orderBy('id')->get()->map(fn ($l) => [(int) $l->account_id, $l->debit, $l->credit])->all());
    }

    public function test_phase5_screens_render_for_their_roles(): void
    {
        foreach ([
            ['cashier', 'payments.settlements.index'], ['cashier', 'payments.settlements.create'], ['manager', 'payments.settlements.index'],
            ['acc', 'payments.reconciliations.index'], ['acc', 'payments.reconciliations.create'], ['manager', 'payments.reconciliations.index'],
            ['acc', 'accounting.bank-reconciliations.index'], ['acc', 'accounting.bank-reconciliations.create'], ['auditor', 'accounting.bank-reconciliations.index'],
            ['owner', 'payments.settlements.index'], ['owner', 'payments.reconciliations.create'],
        ] as [$who, $route]) {
            $this->as($who)->get(route($route))->assertOk();
        }
        // Screens refuse what the server refuses.
        $this->as('cashier')->get(route('payments.reconciliations.create'))->assertForbidden();
        $this->as('manager')->get(route('accounting.bank-reconciliations.create'))->assertForbidden();
        $this->as('auditor')->get(route('payments.settlements.create'))->assertForbidden();
    }
}
