<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 6 loan lifecycle on MariaDB, through the screens: final approval opens the account once, a legacy approved
 * application resumes, the disbursement is settled once and activates the loan from a schedule generated from the
 * sanctioned terms, receipts (partial, late, final, reversed and retried) reconcile with the schedule and the GL,
 * overpayment is refused, and the delinquency workflows (overdue, penalties and waivers, rescheduling, write-off,
 * recovery) keep paid history.
 */
final class LoanLifecycleTest extends MariaDbTestCase
{
    use Phase6Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase6();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_final_approval_opens_the_account_once_and_a_legacy_approved_application_resumes(): void
    {
        [$app, $loan] = $this->approvedLoan();
        $row = $this->loanRow($loan);
        $this->assertSame(['pending_disbursement', '300000.0000', '24.00000000', 'flat', 3, 'month', 'monthly', '0.0000'],
            [$row->status, $row->principal_amount, $row->annual_interest_rate, $row->interest_method, (int) $row->term, $row->term_unit,
                $row->repayment_frequency, $row->principal_outstanding]);
        $this->assertSame(0, DB::table('loan_schedules')->where('loan_id', $loan)->count(), 'no schedule before the money moves');
        // A second decision is refused and cannot open a second account.
        $this->decideVia('register', 'approver1', $app, ['decision' => 'approved', 'approved_amount' => '300000'])->assertSessionHasErrors();
        $this->assertSame(1, DB::table('loan_accounts')->where('application_id', $app)->count());
        $this->as('manager')->post(route('loans.accounts.open', $app))->assertRedirect(route('loans.accounts.show', $loan));
        $this->assertSame(1, DB::table('loan_accounts')->where('application_id', $app)->count());

        // Legacy: approved before Phase 6 (like production application 4: daily product, 30 days, no fee snapshot).
        $daily = $this->product(['term_unit' => 'days', 'repayment_frequency' => 'daily', 'interest_method' => 'reducing_balance',
            'annual_interest_rate' => '15', 'min_term' => 1, 'max_term' => 60]);
        $this->fee($daily, 'fixed', '10000', null, 'application');
        $this->fee($daily, 'fixed', '20000', null, 'repayment');
        $legacy = DB::table('loan_applications')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id,
            'uuid' => (string) Str::uuid(), 'application_number' => 'LEGACY-4', 'client_id' => $this->eligibleClient(['client_number' => 'C-LEG']),
            'loan_product_id' => $daily, 'requested_amount' => '100000.0000', 'approved_amount' => '100000.0000', 'term' => 30, 'term_unit' => 'days',
            'interest_rate' => '15.00000000', 'metadata' => null, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->as('manager')->get(route('loans.applications.show', $legacy))->assertOk()->assertSee('Open loan account');
        $this->as('officer')->post(route('loans.accounts.open', $legacy))->assertForbidden();
        $this->as('manager')->post(route('loans.accounts.open', $legacy))->assertSessionHasNoErrors();
        $this->as('manager')->post(route('loans.accounts.open', $legacy))->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('loan_accounts')->where('application_id', $legacy)->count(), 'resumption is retry-safe');
        $legacyLoan = (int) DB::table('loan_accounts')->where('application_id', $legacy)->value('id');
        $this->disburse($legacyLoan);
        $schedule = DB::table('loan_schedules')->where('loan_id', $legacyLoan)->orderBy('installment_number')->get();
        $this->assertCount(30, $schedule);
        $this->assertSame(['2026-02-03', '2026-03-04'], [$schedule->first()->due_date, $schedule->last()->due_date]);
        $this->assertSame('100000.0000', \App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::add('0', ...$schedule->pluck('principal_due')->all())));
        $this->assertSame('20000.0000', $this->loanRow($legacyLoan)->fees_outstanding, 'repayment fee spread over the installments');
        $this->assertSame('90000.0000', DB::table('loan_disbursements')->where('loan_id', $legacyLoan)->value('net_amount'), 'application fee withheld');
        $this->assertReconciled($legacyLoan);

        // Terms that cannot form a schedule (30 days repaid monthly) are refused at the final decision; nothing opens.
        $odd = $this->product(['term_unit' => 'days', 'min_term' => 1, 'max_term' => 60]);
        $client = $this->eligibleClient(['client_number' => 'C-ODD']);
        $oddApp = $this->submittedApplication($client, $odd, '200000', ['term' => 30]);
        $this->appraise($oddApp, '200000');
        $before = DB::table('loan_applications')->where('id', $oddApp)->value('status');
        $this->decideVia('register', 'approver1', $oddApp, ['decision' => 'approved', 'approved_amount' => '200000'])->assertSessionHasErrors('terms');
        $this->assertSame($before, DB::table('loan_applications')->where('id', $oddApp)->value('status'), 'decision rolled back with the account');
        $this->assertSame(0, DB::table('loan_accounts')->where('application_id', $oddApp)->count());
    }

    public function test_disbursement_settles_once_and_activates_from_the_sanctioned_schedule(): void
    {
        [, $loan] = $this->approvedLoan();
        $this->as('officer')->post(route('loans.disbursements.store'), ['loan_id' => $loan, 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        $disbursement = (int) DB::table('loan_disbursements')->where('loan_id', $loan)->value('id');
        $d = DB::table('loan_disbursements')->where('id', $disbursement)->first();
        $this->assertSame(['300000.0000', '10000.0000', '290000.0000', 'pending_approval'], [$d->amount, $d->fee_amount, $d->net_amount, $d->status]);
        // Duplicate instruction: refused by the service and, underneath, by the unique index.
        $this->as('officer')->post(route('loans.disbursements.store'), ['loan_id' => $loan, 'payment_method' => 'cash'])->assertSessionHasErrors('loan_id');
        $this->as('officer')->post(route('loans.applications.disburse', DB::table('loan_accounts')->where('id', $loan)->value('application_id')),
            ['payment_method' => 'cash'])->assertSessionHasErrors('loan_id');
        try {
            DB::table('loan_disbursements')->insert(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'loan_id' => $loan,
                'disbursement_number' => 'DUP', 'amount' => '300000', 'currency_code' => 'TZS', 'payment_method' => 'cash', 'status' => 'pending_approval',
                'initiated_by' => $this->u['officer']->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->fail('A second disbursement row was accepted by the database.');
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
        }
        $this->assertSame(1, DB::table('loan_disbursements')->where('loan_id', $loan)->count());
        // Settlement cannot open before the checker approves; the initiator cannot approve.
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_disbursement', 'source_id' => $disbursement,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox])->assertSessionHasErrors('source');
        $this->as('manager')->post(route('loans.disbursements.approve', $disbursement))->assertSessionHasNoErrors();

        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_disbursement', 'source_id' => $disbursement,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox])->assertSessionHasNoErrors();
        $p = DB::table('pay_transactions')->where('settlement_key', 'loan_disbursement:' . $disbursement)->first();
        $this->assertSame(['290000.0000', 'outbound'], [$p->amount, $p->direction], 'the payout is net of withheld fees');
        $this->as('cashier')->post(route('payments.settlements.evidence', $p->id), ['reference' => 'PAYOUT-1'])->assertSessionHasNoErrors();
        $this->assertSame('pending_disbursement', $this->loanRow($loan)->status, 'user-supplied evidence does not activate the loan');
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'PAYOUT-1', 'amount' => '290000.0000'])->assertSessionHasNoErrors();
        $this->assertSame('pending_disbursement', $this->loanRow($loan)->status, 'confirmed evidence alone does not activate the loan');
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => '2026-02-02'])->assertSessionHasNoErrors();
        $journal = (int) DB::table('pay_transactions')->where('id', $p->id)->value('journal_entry_id');
        $lines = DB::table('acc_journal_lines')->where('journal_entry_id', $journal)->orderBy('id')->get()
            ->map(fn ($l) => [(int) $l->account_id, $l->debit, $l->credit, (int) $l->loan_id])->all();
        $this->assertEqualsCanonicalizing([[$this->gl['loans'], '300000.0000', '0.0000', $loan], [$this->gl['cash'], '0.0000', '290000.0000', $loan],
            [$this->gl['loanFees'], '0.0000', '10000.0000', $loan]], $lines);
        $this->approveAndPost($journal);
        // The poster (accountant) may not disburse loans: the settlement waits for an authorised user.
        $this->assertSame('journal_posted', DB::table('pay_transactions')->where('id', $p->id)->value('settlement_status'));
        $this->assertSame('pending_disbursement', $this->loanRow($loan)->status);
        $this->as('manager')->post(route('payments.settlements.complete', $p->id))->assertSessionHasNoErrors();
        $this->as('manager')->post(route('payments.settlements.complete', $p->id))->assertSessionHasNoErrors(); // retry

        $row = $this->loanRow($loan);
        $this->assertSame(['active', '2026-02-02', '2026-03-02', '2026-05-02', '300000.0000', '18000.0000', '3000.0000', '0.0000'],
            [$row->status, $row->disbursed_at, $row->first_due_date, $row->maturity_date, $row->principal_outstanding,
                $row->interest_outstanding, $row->fees_outstanding, $row->penalty_outstanding]);
        $schedule = DB::table('loan_schedules')->where('loan_id', $loan)->orderBy('installment_number')->get()
            ->map(fn ($s) => [$s->due_date, $s->opening_principal, $s->principal_due, $s->interest_due, $s->fees_due])->all();
        $this->assertSame([
            ['2026-03-02', '300000.0000', '100000.0000', '6000.0000', '1000.0000'],
            ['2026-04-02', '200000.0000', '100000.0000', '6000.0000', '1000.0000'],
            ['2026-05-02', '100000.0000', '100000.0000', '6000.0000', '1000.0000'],
        ], $schedule);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'loan.account.activated')->where('entity_id', $loan)->count());
        $this->assertSame('300000.0000', $this->glNet('loans'));
        $this->assertSame('-10000.0000', $this->glNet('loanFees'));
        // Duplicate disbursement after activation is refused.
        $this->as('officer')->post(route('loans.disbursements.store'), ['loan_id' => $loan, 'payment_method' => 'cash'])->assertSessionHasErrors('loan_id');
        $this->assertReconciled($loan);
        $this->as('manager')->get(route('loans.accounts.show', $loan))->assertOk()->assertSee('Agrees')->assertDontSee('Differs');
        $this->as('manager')->get(route('loans.disbursements.show', $disbursement))->assertOk()->assertSee('290,000.00');
    }

    public function test_partial_late_reversed_retried_and_final_receipts_reconcile_and_close_once(): void
    {
        [, $loan] = $this->approvedLoan();
        $this->disburse($loan);

        // Partial receipt before the first due date: fees, then interest, then principal of installment 1.
        $this->travelTo6('2026-02-20 10:00:00');
        $partial = $this->receipt($loan, '50000.0000', 'RCPT-1');
        $alloc = DB::table('loan_repayment_allocations')->where('repayment_id', $partial)->selectRaw('component, SUM(amount) a')->groupBy('component')->pluck('a', 'component')->all();
        $this->assertEquals(['fees' => '1000.0000', 'interest' => '6000.0000', 'principal' => '43000.0000'], array_filter($alloc, fn ($a) => (float) $a > 0));
        $journal = (int) DB::table('loan_repayments')->where('id', $partial)->value('journal_entry_id');
        $this->assertSame(4, DB::table('acc_journal_lines')->where('journal_entry_id', $journal)->count(), 'cash, portfolio, interest and fee income lines');
        $row = $this->loanRow($loan);
        $this->assertSame(['active', '257000.0000', '12000.0000', '2000.0000'], [$row->status, $row->principal_outstanding, $row->interest_outstanding, $row->fees_outstanding]);
        $this->assertReconciled($loan);

        // Overpayment is denied at entry; the full balance is accepted (and then abandoned here by not settling it).
        $this->as('cashier')->post(route('loans.repayments.store'), ['loan_id' => $loan, 'amount' => '271000.0001', 'payment_method' => 'cash',
            'value_date' => now()->toDateString(), 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('amount');
        $this->assertSame(1, DB::table('loan_repayments')->where('loan_id', $loan)->count());

        // Late: two installments past due beyond the 3-day grace.
        $this->travelTo6('2026-04-10 09:00:00');
        $this->as('collector')->post(route('loans.overdue.refresh-one', $loan))->assertSessionHasNoErrors();
        $this->assertSame(['overdue', 39], [$this->loanRow($loan)->status, (int) $this->loanRow($loan)->days_past_due]);
        $this->as('collector')->post(route('loans.penalties.assess', $loan))->assertSessionHasNoErrors();
        $this->as('collector')->post(route('loans.penalties.assess', $loan))->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('loan_penalties')->where('loan_id', $loan)->count(), 'one penalty per late installment, idempotent');
        $this->assertSame('5000.0000', $this->loanRow($loan)->penalty_outstanding);
        $this->assertSame([0, 0], [DB::table('acc_journal_entries')->where('source_module', 'loans')->count(), 0], 'assessment posts no journal (cash basis)');

        $late = $this->receipt($loan, '59500.0000', 'RCPT-2');
        $row = $this->loanRow($loan);
        $this->assertSame(['overdue', 8, '200000.0000', '2500.0000'], [$row->status, (int) $row->days_past_due, $row->principal_outstanding, $row->penalty_outstanding]);
        $this->assertSame('settled', DB::table('loan_penalties')->where('loan_id', $loan)->orderBy('id')->value('status'), 'first penalty settled');
        $this->assertReconciled($loan);

        // Reversal: older receipts cannot be reversed past a newer one; the maker drafts, an independent checker posts.
        $this->as('acc')->post(route('loans.repayments.reverse', $partial), ['reason' => 'Wrong account keyed by cashier.'])->assertSessionHasErrors('reason');
        $this->as('acc')->post(route('loans.repayments.reverse', $late), ['reason' => 'Cheque returned unpaid by the bank.'])->assertSessionHasNoErrors();
        $original = (int) DB::table('loan_repayments')->where('id', $late)->value('journal_entry_id');
        $draft = (int) DB::table('acc_journal_entries')->where('source_type', 'reversal_draft')->where('source_id', $original)->value('id');
        $this->assertGreaterThan(0, $draft);
        $this->assertSame('posted', DB::table('loan_repayments')->where('id', $late)->value('status'), 'nothing changes before the checker posts');
        $this->as('acc')->post(route('loans.repayments.reverse', $late), ['reason' => 'Cheque returned unpaid by the bank.'])->assertSessionHasErrors('reason');
        $this->approveAndPost($draft);
        $this->assertSame('reversed', DB::table('loan_repayments')->where('id', $late)->value('status'), 'posting the reversal journal applies it');
        $this->as('acc')->post(route('loans.repayments.reverse', $late), ['reason' => 'Cheque returned unpaid by the bank.'])->assertSessionHasNoErrors();
        $row = $this->loanRow($loan);
        $this->assertSame(['overdue', 39, '257000.0000', '5000.0000'], [$row->status, (int) $row->days_past_due, $row->principal_outstanding, $row->penalty_outstanding]);
        $this->assertSame(0, DB::table('loan_penalties')->where('loan_id', $loan)->where('status', 'settled')->count(), 'penalty payment undone');
        $this->assertReconciled($loan);

        // Retried receipt allocates the same way; the final receipt closes the loan exactly once.
        $retry = $this->receipt($loan, '59500.0000', 'RCPT-3');
        $this->assertSame('200000.0000', $this->loanRow($loan)->principal_outstanding);
        $final = $this->receipt($loan, '216500.0000', 'RCPT-4');
        $row = $this->loanRow($loan);
        $this->assertSame(['closed', 0, '0.0000', '0.0000', '0.0000', '0.0000'], [$row->status, (int) $row->days_past_due, $row->principal_outstanding,
            $row->interest_outstanding, $row->fees_outstanding, $row->penalty_outstanding]);
        $this->assertNotNull($row->closed_at);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'loan.account.closed')->where('entity_id', $loan)->count());
        $this->assertSame(0, DB::table('loan_schedules')->where('loan_id', $loan)->whereRaw('principal_paid + interest_paid + fees_paid + penalty_paid < principal_due + interest_due + fees_due + penalty_due')->count());
        $this->as('cashier')->post(route('loans.repayments.store'), ['loan_id' => $loan, 'amount' => '1', 'payment_method' => 'cash',
            'value_date' => now()->toDateString(), 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors();

        // GL: principal is back to zero; income recognised on receipt.
        $this->assertSame(['0.0000', '-18000.0000', '-13000.0000', '-5000.0000', '36000.0000'],
            [$this->glNet('loans'), $this->glNet('loanInterest'), $this->glNet('loanFees'), $this->glNet('loanPenalty'), $this->glNet('cash')]);
        $this->assertReconciled($loan);
        $this->as('manager')->get(route('loans.accounts.show', $loan))->assertOk()->assertDontSee('Differs');
        $this->as('manager')->get(route('loans.repayments.show', $final))->assertOk();
        $this->assertGreaterThan(0, $retry);
    }

    public function test_waiver_reschedule_write_off_and_recovery_keep_paid_history_and_the_gl(): void
    {
        [, $loan] = $this->approvedLoan();
        $this->disburse($loan);
        $this->travelTo6('2026-02-20 10:00:00');
        $partial = $this->receipt($loan, '50000.0000', 'RCPT-W1');
        $paidAllocations = DB::table('loan_repayment_allocations')->where('repayment_id', $partial)->orderBy('id')->get(['schedule_id', 'component', 'amount'])->all();
        $this->travelTo6('2026-04-10 09:00:00');
        $this->as('collector')->post(route('loans.penalties.assess', $loan))->assertSessionHasNoErrors();
        [$p1, $p2] = DB::table('loan_penalties')->where('loan_id', $loan)->orderBy('id')->pluck('id')->all();

        // Waiver: maker requests, cannot decide; the branch manager approves.
        $this->as('collector')->post(route('loans.penalties.waivers.store', $p2), ['amount' => '2500.0001', 'reason' => 'Client was hospitalised.'])->assertStatus(422);
        $this->as('collector')->post(route('loans.penalties.waivers.store', $p2), ['amount' => '2500', 'reason' => 'Client was hospitalised.'])->assertSessionHasNoErrors();
        $waiver = (int) DB::table('loan_penalty_waivers')->where('penalty_id', $p2)->value('id');
        $this->as('collector')->post(route('loans.penalties.waivers.decide', $waiver), ['decision' => 'approved', 'note' => 'Self'])->assertForbidden();
        $this->as('manager')->post(route('loans.penalties.waivers.decide', $waiver), ['decision' => 'approved', 'note' => 'Medical evidence seen.'])->assertSessionHasNoErrors();
        $this->assertSame('2500.0000', $this->loanRow($loan)->penalty_outstanding);
        $this->assertSame('approved', DB::table('loan_penalty_waivers')->where('id', $waiver)->value('status'));
        $this->as('manager')->get(route('loans.penalties.show', $p2))->assertOk();
        $this->assertReconciled($loan);

        // Reschedule the unpaid balance (not the initial schedule): partly-paid installment 1 is kept as is.
        $this->as('collector')->post(route('loans.reschedules.store'), ['loan_id' => $loan, 'reason' => 'Seasonal income; agreed new plan.',
            'new_maturity_date' => '2026-08-10', 'new_term' => 4, 'new_term_unit' => 'months', 'new_repayment_frequency' => 'monthly'])->assertSessionHasNoErrors();
        $reschedule = (int) DB::table('loan_reschedules')->where('loan_id', $loan)->value('id');
        $this->as('collector')->post(route('loans.reschedules.decide', $reschedule), ['decision' => 'approved'])->assertForbidden();
        $this->as('manager')->post(route('loans.reschedules.decide', $reschedule), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->as('manager')->post(route('loans.reschedules.apply', $reschedule))->assertSessionHasNoErrors();
        $this->as('manager')->post(route('loans.reschedules.apply', $reschedule))->assertSessionHasErrors('reschedule');
        $schedule = DB::table('loan_schedules')->where('loan_id', $loan)->orderBy('due_date')->get();
        $this->assertSame(['2026-03-02', '2026-05-10', '2026-06-10', '2026-07-10', '2026-08-10'], $schedule->pluck('due_date')->all());
        $this->assertEquals($paidAllocations, DB::table('loan_repayment_allocations')->where('repayment_id', $partial)->orderBy('id')->get(['schedule_id', 'component', 'amount'])->all(),
            'paid allocations are preserved');
        $this->assertSame('43000.0000', $schedule->first()->principal_paid);
        $row = $this->loanRow($loan);
        $this->assertSame(['257000.0000', '22000.0000', '2000.0000', '2500.0000', '2026-08-10'],
            [$row->principal_outstanding, $row->interest_outstanding, $row->fees_outstanding, $row->penalty_outstanding, $row->maturity_date]);
        $scheduleIds = $schedule->pluck('id')->map(fn ($i) => (int) $i)->all();
        $this->assertContains((int) DB::table('loan_penalties')->where('id', $p2)->value('schedule_id'), $scheduleIds, 'penalty history re-pointed, not deleted');
        $this->assertSame(2, DB::table('loan_penalties')->where('loan_id', $loan)->count());
        $this->assertReconciled($loan);

        // Write-off of principal: collector requests, manager decides, accounting maker drafts, checker posts.
        $this->as('cashier')->post(route('loans.repayments.store'), ['loan_id' => $loan, 'amount' => '1000', 'payment_method' => 'cash',
            'value_date' => now()->toDateString(), 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $abandoned = $this->lastId('loan_repayments');
        $this->as('collector')->post(route('loans.write-offs.store'), ['loan_id' => $loan, 'reason' => 'Client absconded; collections exhausted.'])->assertSessionHasNoErrors();
        $writeOff = (int) DB::table('loan_write_offs')->where('loan_id', $loan)->value('id');
        $this->as('collector')->post(route('loans.write-offs.decide', $writeOff), ['decision' => 'approved'])->assertForbidden();
        $this->as('manager')->post(route('loans.write-offs.decide', $writeOff), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('loans.write-offs.journal', $writeOff), ['posting_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $journal = (int) DB::table('acc_journal_entries')->where('source_type', 'loan_write_off')->where('source_id', $writeOff)->value('id');
        $this->assertSame('257000.0000', DB::table('acc_journal_entries')->where('id', $journal)->value('total_debit'));
        $this->approveAndPost($journal);
        if (DB::table('loan_write_offs')->where('id', $writeOff)->value('status') !== 'posted') {
            $this->as('manager')->post(route('loans.write-offs.finalize', $writeOff))->assertSessionHasNoErrors();
        }
        $this->as('manager')->post(route('loans.write-offs.finalize', $writeOff))->assertSessionHasNoErrors(); // retry is harmless
        $this->assertSame(['posted', 'written_off'], [DB::table('loan_write_offs')->where('id', $writeOff)->value('status'), $this->loanRow($loan)->status]);
        $this->assertSame('cancelled', DB::table('loan_repayments')->where('id', $abandoned)->value('status'), 'receipts not yet settled are cancelled');
        $this->assertSame(['0.0000', '257000.0000'], [$this->glNet('loans'), $this->glNet('loanLoss')]);
        $this->assertEquals($paidAllocations, DB::table('loan_repayment_allocations')->where('repayment_id', $partial)->orderBy('id')->get(['schedule_id', 'component', 'amount'])->all());
        $this->assertReconciled($loan);

        // Recovery through the settlement: over-recovery refused; cash in, recoveries income credited.
        $this->as('collector')->post(route('loans.recoveries.store'), ['write_off_id' => $writeOff, 'amount' => '283500.0001'])->assertSessionHasErrors('amount');
        $this->as('collector')->post(route('loans.recoveries.store'), ['write_off_id' => $writeOff, 'amount' => '100000'])->assertSessionHasNoErrors();
        $recovery = (int) DB::table('loan_recoveries')->where('write_off_id', $writeOff)->value('id');
        $this->settle('loan_recovery', $recovery, '100000.0000', 'REC-1', 'collector');
        $this->assertSame('posted', DB::table('loan_recoveries')->where('id', $recovery)->value('status'));
        $this->assertSame('-100000.0000', $this->glNet('recoveries'));
        $this->as('collector')->post(route('loans.recoveries.store'), ['write_off_id' => $writeOff, 'amount' => '183500.0001'])->assertSessionHasErrors('amount');
        $this->assertReconciled($loan);

        foreach ([route('loans.overdue.index'), route('loans.penalties.index'), route('loans.reschedules.show', $reschedule),
            route('loans.write-offs.show', $writeOff), route('loans.recoveries.index'),
            route('loans.recoveries.show', $recovery), route('loans.accounts.show', $loan)] as $url) {
            $this->as('manager')->get($url)->assertOk();
        }
        $this->as('collector')->get(route('loans.recoveries.create'))->assertOk();
        $this->as('manager')->get(route('loans.recoveries.create'))->assertForbidden();
    }
}
