<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fixtures for the Phase 6 loan lifecycle tests (disposable msp_test database only). Builds on the Phase 5
 * institution (staff, chart, cashbox) and adds the lending staff, the loan income accounts and the GL mappings
 * for every loan event. No money is inserted: every amount moves through the screens (application, approval,
 * disbursement and repayment entry, settlement evidence and an independent checker, domain journals posted by a
 * second accountant). The clock starts on 2 February 2026, inside the open fiscal year.
 */
trait Phase6Fixtures
{
    use Phase5Fixtures;

    protected int $cashMethod;
    protected int $cashbox;

    protected function bootPhase6(): void
    {
        Carbon::setTestNow('2026-02-02 09:00:00');
        $this->bootPhase5();
        $this->u += [
            'officer' => $this->staff($this->t, 'p6-officer', 'Loan Officer'),
            'analyst' => $this->staff($this->t, 'p6-analyst', 'Credit Analyst'),
            'approver1' => $this->staff($this->t, 'p6-approver1', 'Credit Approver'),
            'collector' => $this->staff($this->t, 'p6-collector', 'Collections Officer'),
        ];
        $this->allow($this->u['approver1'], 'loans.approvals.decide');
        $this->allow($this->u['approver1'], 'loans.approvals.view');
        $this->limit(['role_id' => (int) DB::table('sys_roles')->where('tenant_id', $this->t->id)->where('name', 'Credit Approver')->value('id')], '5000000');
        // Not in a seeded role: disbursement and the delinquency checkers are explicit grants (decision D-26).
        $this->allow($this->u['officer'], 'loans.disbursements.create');
        foreach (['loans.applications.disburse', 'loans.reschedules.decide', 'loans.write_offs.decide', 'loans.reschedules.view', 'loans.write_offs.view'] as $code) {
            $this->allow($this->u['manager'], $code);
        }
        foreach (['loans.write_offs.create', 'loans.write_offs.view', 'loans.reschedules.create', 'loans.reschedules.view', 'payments.settlements.view'] as $code) {
            $this->allow($this->u['collector'], $code);
        }
        foreach (['acc', 'acc2'] as $who) {
            $this->allow($this->u[$who], 'loans.repayments.reverse');
            $this->allow($this->u[$who], 'loans.write_offs.view');
        }

        $year = (int) DB::table('acc_fiscal_years')->where('tenant_id', $this->t->id)->value('id');
        foreach (range(5, 12) as $m) {
            $start = sprintf('2026-%02d-01', $m);
            DB::table('acc_fiscal_periods')->insert(['tenant_id' => $this->t->id, 'fiscal_year_id' => $year, 'period_number' => $m,
                'start_date' => $start, 'end_date' => date('Y-m-t', strtotime($start)), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([
            'loanInterest' => ['4100', 'Interest income on loans', 'income', 'credit'],
            'loanFees' => ['4110', 'Loan fee income', 'income', 'credit'],
            'loanPenalty' => ['4120', 'Loan penalty income', 'income', 'credit'],
            'recoveries' => ['4130', 'Recoveries of written-off loans', 'income', 'credit'],
            'loanLoss' => ['6500', 'Loan losses written off', 'expense', 'debit'],
        ] as $key => [$code, $name, $type, $normal]) {
            $this->gl[$key] = DB::table('acc_chart_of_accounts')->insertGetId(['tenant_id' => $this->t->id, 'account_code' => $code,
                'account_name' => $name, 'account_type' => $type, 'normal_balance' => $normal, 'currency_code' => 'TZS',
                'is_control_account' => false, 'allow_manual_posting' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([
            ['loan.disbursement', 'loans', 'cash', ['credit' => 'channel']],
            ['loan.disbursement.fees', 'loans', 'loanFees', []],
            ['loan.repayment.interest', 'cash', 'loanInterest', ['debit' => 'channel']],
            ['loan.repayment.fees', 'cash', 'loanFees', ['debit' => 'channel']],
            ['loan.repayment.penalty', 'cash', 'loanPenalty', ['debit' => 'channel']],
            ['loan.write_off', 'loanLoss', 'loans', []],
            ['loan.recovery', 'cash', 'recoveries', ['debit' => 'channel']],
        ] as [$event, $debit, $credit, $config]) {
            DB::table('acc_gl_mappings')->insert(['tenant_id' => $this->t->id, 'source_event' => $event, 'product_type' => null, 'product_id' => null,
                'debit_account_id' => $this->gl[$debit], 'credit_account_id' => $this->gl[$credit], 'configuration' => json_encode($config),
                'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->cashMethod = DB::table('pay_methods')->insertGetId(['tenant_id' => $this->t->id, 'code' => 'CASH', 'name' => 'Cash',
            'method_type' => 'cash', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->cashbox = DB::table('acc_cashboxes')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'code' => 'TILL-1',
            'name' => 'Till 1', 'gl_account_id' => $this->gl['cash'], 'custodian_user_id' => $this->u['cashier']->id, 'opening_balance' => '0',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function travelTo6(string $when): void
    {
        Carbon::setTestNow($when);
    }

    /**
     * Product: flat 24 % a year, monthly, 3-month terms; an upfront application fee (withheld from the payout), a
     * repayment fee spread over the installments, a fixed late penalty after 3 days' grace.
     */
    protected function lendingProduct(array $extra = []): int
    {
        $product = $this->product($extra + ['min_term' => 1, 'max_term' => 12, 'penalty_method' => 'fixed', 'penalty_rate' => '2500',
            'grace_period_days' => 3, 'allow_rescheduling' => 1, 'min_principal' => '100000.0000', 'max_principal' => '2000000.0000']);
        $this->fee($product, 'fixed', '10000', null, 'application');
        $this->fee($product, 'fixed', '3000', null, 'repayment');
        return $product;
    }

    /** Application through the screens, appraised and finally approved. Returns [application id, loan account id]. */
    protected function approvedLoan(string $amount = '300000', int $term = 3, ?int $product = null): array
    {
        $product ??= $this->lendingProduct();
        $client = $this->eligibleClient(['client_number' => 'C-' . \Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(8))]);
        $app = $this->submittedApplication($client, $product, $amount, ['term' => $term]);
        $this->appraise($app, $amount);
        $this->decideVia('register', 'approver1', $app, ['decision' => 'approved', 'approved_amount' => $amount, 'notes' => 'Within policy.'])
            ->assertSessionHasNoErrors();
        $loan = (int) DB::table('loan_accounts')->where('application_id', $app)->value('id');
        $this->assertGreaterThan(0, $loan, 'final approval opens the account');
        return [$app, $loan];
    }

    /**
     * Full settlement through the screens with the cash channel: cashier opens it and records the receipt or
     * payout reference, the branch manager re-keys and confirms it, accountant 1 drafts the domain journal,
     * accountant 2 posts it. If the poster cannot complete the record, $completer completes it. Returns the
     * settlement (pay_transactions) id.
     */
    protected function settle(string $type, int $id, string $amount, string $reference, string $completer, ?string $postingDate = null): int
    {
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => $type, 'source_id' => $id,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox])->assertSessionHasNoErrors();
        $p = DB::table('pay_transactions')->where('tenant_id', $this->t->id)->where('settlement_key', $type . ':' . $id)->first();
        $this->assertSame($amount, $p->amount, "{$type} settlement amount");
        $this->as('cashier')->post(route('payments.settlements.evidence', $p->id), ['reference' => $reference])->assertSessionHasNoErrors();
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => $reference, 'amount' => $amount])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => $postingDate ?? now()->toDateString()])
            ->assertSessionHasNoErrors();
        $journal = (int) DB::table('pay_transactions')->where('id', $p->id)->value('journal_entry_id');
        $this->assertGreaterThan(0, $journal, "{$type} journal drafted");
        $this->approveAndPost($journal);
        if (DB::table('pay_transactions')->where('id', $p->id)->value('settlement_status') !== 'completed') {
            $this->as($completer)->post(route('payments.settlements.complete', $p->id))->assertSessionHasNoErrors();
        }
        $this->assertSame('completed', DB::table('pay_transactions')->where('id', $p->id)->value('settlement_status'),
            (string) DB::table('pay_transactions')->where('id', $p->id)->value('settlement_error'));
        return (int) $p->id;
    }

    /** Officer initiates, manager approves, the payout is settled; the loan becomes active. Returns the disbursement id. */
    protected function disburse(int $loan): int
    {
        $this->as('officer')->post(route('loans.disbursements.store'), ['loan_id' => $loan, 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        $disbursement = (int) DB::table('loan_disbursements')->where('loan_id', $loan)->value('id');
        $this->as('manager')->post(route('loans.disbursements.approve', $disbursement))->assertSessionHasNoErrors();
        $net = (string) DB::table('loan_disbursements')->where('id', $disbursement)->value('net_amount');
        $this->settle('loan_disbursement', $disbursement, $net, 'PAYOUT-' . $disbursement, 'manager');
        $this->assertSame('active', DB::table('loan_accounts')->where('id', $loan)->value('status'));
        return $disbursement;
    }

    /** Cashier enters the receipt and it is settled and posted; returns the repayment id. */
    protected function receipt(int $loan, string $amount, string $reference): int
    {
        $this->as('cashier')->post(route('loans.repayments.store'), ['loan_id' => $loan, 'amount' => $amount, 'payment_method' => 'cash',
            'value_date' => now()->toDateString(), 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()])->assertSessionHasNoErrors();
        $repayment = $this->lastId('loan_repayments');
        $this->settle('loan_repayment', $repayment, $amount, $reference, 'cashier');
        $this->assertSame('posted', DB::table('loan_repayments')->where('id', $repayment)->value('status'));
        return $repayment;
    }

    protected function loanRow(int $loan): object
    {
        return DB::table('loan_accounts')->where('id', $loan)->first();
    }

    /** Net movement (debit - credit) of a GL account across posted journals. */
    protected function glNet(string $account): string
    {
        $row = DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('j.tenant_id', $this->t->id)->where('j.status', 'posted')->where('l.account_id', $this->gl[$account])
            ->selectRaw('COALESCE(SUM(l.debit),0) d, COALESCE(SUM(l.credit),0) c')->first();
        return \App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::sub($row->d, $row->c));
    }

    /** Every reconciliation check of the loan agrees. */
    protected function assertReconciled(int $loan): void
    {
        $this->as('manager');
        app(\App\Support\TenantContext::class)->set($this->t->id);
        $account = \App\Models\Loans\LoanAccount::query()->findOrFail($loan);
        $failed = array_values(array_filter(app(\App\Services\Loans\LoanLedgerReconciliation::class)->check($account), fn ($c) => !$c['ok']));
        $this->assertSame([], $failed, 'loan reconciliation');
    }
}
