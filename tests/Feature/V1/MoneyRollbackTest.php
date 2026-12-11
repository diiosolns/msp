<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Accounting\JournalWorkflowService;
use App\Services\Database\DataFingerprint;
use App\Services\Loans\LoanPenaltyService;
use App\Services\Platform\TenantAccountingOperationsService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Phase 2: every money operation is all-or-nothing on InnoDB. A write failure is injected just
 * before a chosen statement (DB::beforeExecuting); afterwards the whole database must equal its
 * fingerprint from before the call. Each scenario ends with an uninjected run to prove the
 * fixture was valid, so the rollback was of real work.
 */
final class MoneyRollbackTest extends MariaDbTestCase
{
    private ?string $failOn = null;
    private int $failAt = 1;
    private int $seen = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beforeExecuting(function (string $sql): void {
            if ($this->failOn !== null && preg_match($this->failOn, $sql) && ++$this->seen === $this->failAt) {
                throw new RuntimeException('Injected write failure: ' . $sql);
            }
        });
    }

    public function test_tables_holding_money_are_innodb(): void
    {
        $this->assertSame([], DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())
            ->where('table_type', 'BASE TABLE')->whereRaw('UPPER(engine) <> ?', ['INNODB'])->pluck('table_name')->all());
    }

    public function test_journal_posting_rolls_back_balances_status_and_events(): void
    {
        [$t, $accounts] = $this->ledger('JPOST');
        $journal = $this->pendingJournal($t, $accounts, '1250000.1234');
        $request = Request::create('/', 'POST', ['owner_reason' => 'Owner posting during rehearsal']);
        $post = fn () => app(JournalWorkflowService::class)->post($journal, $request);

        $this->assertRollsBack('/^insert into `acc_account_balances`/', 2, $post);
        $this->assertRollsBack('/^update `acc_journal_entries`/', 1, $post);
        $this->assertRollsBack('/^insert into `acc_journal_events`/', 1, $post);
        $this->assertRollsBack('/^insert into `audit_logs`/', 1, $post);

        $post();
        $this->assertSame('posted', DB::table('acc_journal_entries')->where('id', $journal)->value('status'));
        $this->assertSame(['1250000.1234', '1250000.1234'], [
            DB::table('acc_account_balances')->where('account_id', $accounts[0])->value('period_debit'),
            DB::table('acc_account_balances')->where('account_id', $accounts[1])->value('period_credit'),
        ]);
    }

    public function test_platform_journal_creation_posting_and_reversal_roll_back(): void
    {
        [$t, $accounts] = $this->ledger('PJ');
        $ops = app(TenantAccountingOperationsService::class);
        $data = ['branch_id' => $t->branch_id, 'posting_date' => now()->toDateString(), 'description' => 'Rehearsal', 'currency_code' => 'TZS',
            'lines' => [['account_id' => $accounts[0], 'debit' => '10.0001', 'credit' => ''], ['account_id' => $accounts[1], 'debit' => '', 'credit' => '10.0001']]];

        $this->assertRollsBack('/^insert into `acc_journal_lines`/', 2, fn () => $ops->createJournal($t->id, $data));
        $id = $ops->createJournal($t->id, $data);
        $this->assertSame('10.0001', DB::table('acc_journal_entries')->where('id', $id)->value('total_debit'));

        $this->assertRollsBack('/^update `acc_journal_entries`/', 1, fn () => $ops->post($t->id, $id));
        $ops->post($t->id, $id);

        $this->assertRollsBack('/^update `acc_journal_entries`/', 1, fn () => $ops->reverse($t->id, $id, 'Rehearsal reversal'));
        $this->assertRollsBack('/^insert into `acc_journal_lines`/', 2, fn () => $ops->reverse($t->id, $id, 'Rehearsal reversal'));
        $ops->reverse($t->id, $id, 'Rehearsal reversal');
        $this->assertSame('reversed', DB::table('acc_journal_entries')->where('id', $id)->value('status'));
    }

    public function test_fiscal_year_creation_rolls_back_every_period(): void
    {
        $t = $this->tenant('FY');
        $ops = app(TenantAccountingOperationsService::class);
        $data = ['name' => 'FY2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31'];
        $this->assertRollsBack('/^insert into `acc_fiscal_periods`/', 7, fn () => $ops->year($t->id, $data));
        $ops->year($t->id, $data);
        $this->assertSame(12, DB::table('acc_fiscal_periods')->where('tenant_id', $t->id)->count());
    }

    public function test_penalty_assessment_and_waiver_roll_back_loan_and_schedule_balances(): void
    {
        [$t, $accounts] = $this->ledger('PEN');
        $loan = $this->loan($t);
        $schedule = $this->schedule($t, $loan);
        // Phase 6: the product rule assesses (fixed 1500.0001 per late installment); penalties are memo balances.
        DB::table('loan_products')->where('id', DB::table('loan_accounts')->where('id', $loan)->value('loan_product_id'))
            ->update(['penalty_method' => 'fixed', 'penalty_rate' => '1500.0001', 'grace_period_days' => 0]);
        DB::table('loan_schedules')->where('id', $schedule)->update(['due_date' => now()->subDays(3)->toDateString()]);
        $assess = fn () => app(LoanPenaltyService::class)->assessDue($loan);

        $this->assertRollsBack('/^update `loan_accounts`/', 1, $assess);
        $this->assertRollsBack('/^update `loan_schedules`/', 1, $assess);
        $this->assertRollsBack('/^insert into `audit_logs`/', 1, $assess);
        $penalty = $assess()[0];
        $this->assertSame([], $assess(), 'an installment is penalised once');
        $this->assertSame('1500.0001', DB::table('loan_accounts')->where('id', $loan)->value('penalty_outstanding'));
        $this->assertSame('1500.0001', DB::table('loan_schedules')->where('id', $schedule)->value('penalty_due'));

        $waiver = app(LoanPenaltyService::class)->requestWaiver($penalty->id, '0.0001', 'Rehearsal waiver request');
        $this->seedAccessCatalogue();
        $this->actingAs($checker = $this->staff($t, 'pen-checker', 'Branch Manager'));
        app(\App\Services\Access\PermissionResolver::class)->forget();
        $waive = fn () => app(LoanPenaltyService::class)->decideWaiver($waiver, 'approved');
        $this->assertRollsBack('/^update `loan_schedules`/', 1, $waive);
        $this->assertRollsBack('/^update `loan_penalty_waivers`/', 1, $waive);
        $waive();
        $this->assertSame('1500.0000', DB::table('loan_accounts')->where('id', $loan)->value('penalty_outstanding'));
        $this->assertSame('0.0001', DB::table('loan_penalties')->where('id', $penalty->id)->value('waived_amount'));
        $this->assertSame($checker->id, (int) DB::table('loan_penalty_waivers')->where('id', $waiver)->value('decided_by'));
    }

    public function test_repayment_capture_and_posting_roll_back_allocations_schedule_and_loan(): void
    {
        [$t, $accounts] = $this->ledger('REP');
        $loan = $this->loan($t);
        $schedule = $this->schedule($t, $loan);
        $service = app(\App\Services\Loans\LoanRepaymentService::class);
        $capture = fn () => $service->createPending(['loan_id' => $loan, 'amount' => '200000.0001', 'payment_method' => 'cash', 'idempotency_key' => 'rehearsal-1']);

        $this->assertRollsBack('/^update `loan_repayments`/', 1, $capture);
        $repayment = $capture();
        $this->assertSame('200000.0001', DB::table('loan_repayments')->where('id', $repayment->id)->value('amount'));

        $payment = DB::table('pay_transactions')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'transaction_number' => 'PT-1', 'direction' => 'inbound', 'purpose' => 'loan_repayment', 'source_type' => 'loan_repayment', 'source_id' => $repayment->id, 'amount' => '200000.0001', 'currency_code' => 'TZS',
            'fee_amount' => '0', 'status' => 'completed', 'initiated_at' => now(), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $journal = $this->postedJournal($t, $accounts, '200000.0001', 'loan_repayment', $repayment->id);
        $post = fn () => $service->postConfirmed($repayment->id, $payment, $journal);

        $this->assertRollsBack('/^insert into `loan_repayment_allocations`/', 1, $post);
        $this->assertRollsBack('/^update `loan_schedules`/', 1, $post);
        $this->assertRollsBack('/^update `loan_accounts`/', 1, $post);
        $this->assertRollsBack('/^update `loan_repayments`/', 1, $post);
        $this->assertRollsBack('/^insert into `audit_logs`/', 1, $post);
        $post();
        $this->assertSame('posted', DB::table('loan_repayments')->where('id', $repayment->id)->value('status'));
        $this->assertSame('299999.9999', DB::table('loan_accounts')->where('id', $loan)->value('principal_outstanding'));
        $this->assertSame('200000.0001', DB::table('loan_schedules')->where('id', $schedule)->value('principal_paid'));
        $this->assertSame('200000.0001', (string) DB::table('loan_repayment_allocations')->where('repayment_id', $repayment->id)->sum('amount'));
    }

    /** Runs $operation with a failure injected before the $nth statement matching $pattern and proves nothing changed. */
    private function assertRollsBack(string $pattern, int $nth, callable $operation): void
    {
        $before = app(DataFingerprint::class)->take();
        [$this->failOn, $this->failAt, $this->seen] = [$pattern, $nth, 0];
        try {
            $operation();
            $this->fail("No statement matched {$pattern} #{$nth}; the injection did not fire.");
        } catch (RuntimeException $e) {
            $this->assertStringStartsWith('Injected write failure', $e->getMessage(), $e->getMessage());
        } finally {
            $this->failOn = null;
        }
        $this->assertSame([], DataFingerprint::compare($before, app(DataFingerprint::class)->take()), "Partial write survived failure at {$pattern} #{$nth}");
    }

    /** Tenant with owner acting, open fiscal year/period for this month, two postable GL accounts. */
    private function ledger(string $code): array
    {
        $t = $this->tenant($code);
        $this->actingAs($t->owner);
        app(TenantContext::class)->set($t->id);
        $year = DB::table('acc_fiscal_years')->insertGetId(['tenant_id' => $t->id, 'name' => 'FY', 'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('acc_fiscal_periods')->insert(['tenant_id' => $t->id, 'fiscal_year_id' => $year, 'period_number' => 1,
            'start_date' => now()->startOfMonth()->toDateString(), 'end_date' => now()->endOfMonth()->toDateString(), 'status' => 'open',
            'created_at' => now(), 'updated_at' => now()]);
        $accounts = [];
        foreach ([['1000', 'Cash', 'asset', 'debit'], ['4000', 'Income', 'income', 'credit']] as [$no, $name, $type, $normal]) {
            $accounts[] = DB::table('acc_chart_of_accounts')->insertGetId(['tenant_id' => $t->id, 'account_code' => $no, 'account_name' => $name,
                'account_type' => $type, 'normal_balance' => $normal, 'status' => 'active', 'allow_manual_posting' => true,
                'is_control_account' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        return [$t, $accounts];
    }

    private function journal(object $t, array $accounts, string $amount, array $header): int
    {
        $maker = $this->user('maker-' . Str::lower(Str::random(6)));
        $id = DB::table('acc_journal_entries')->insertGetId(array_merge([
            'tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'journal_number' => 'JE-' . Str::upper(Str::random(8)),
            'posting_date' => now()->toDateString(), 'document_date' => now()->toDateString(), 'description' => 'Rehearsal',
            'source_module' => 'manual', 'currency_code' => 'TZS', 'exchange_rate' => '1', 'total_debit' => $amount, 'total_credit' => $amount,
            'created_by' => $maker->id, 'created_at' => now(), 'updated_at' => now(),
        ], $header));
        foreach ([[$accounts[0], $amount, '0'], [$accounts[1], '0', $amount]] as [$account, $d, $c]) {
            DB::table('acc_journal_lines')->insert(['tenant_id' => $t->id, 'journal_entry_id' => $id, 'account_id' => $account, 'debit' => $d,
                'credit' => $c, 'currency_code' => 'TZS', 'base_debit' => $d, 'base_credit' => $c, 'created_at' => now(), 'updated_at' => now()]);
        }
        return $id;
    }

    private function pendingJournal(object $t, array $accounts, string $amount): int
    {
        return $this->journal($t, $accounts, $amount, ['status' => 'pending_approval', 'workflow_mode' => 'standard', 'assigned_to' => $t->owner->id]);
    }

    private function postedJournal(object $t, array $accounts, string $amount, string $sourceType, int $sourceId): int
    {
        return $this->journal($t, $accounts, $amount, ['status' => 'posted', 'posted_at' => now(), 'source_module' => 'loans',
            'source_type' => $sourceType, 'source_id' => $sourceId]);
    }

    private function schedule(object $t, int $loan): int
    {
        return DB::table('loan_schedules')->insertGetId(['tenant_id' => $t->id, 'loan_id' => $loan, 'installment_number' => 1,
            'due_date' => now()->addMonth()->toDateString(), 'opening_principal' => '500000.0000', 'principal_due' => '500000.0000',
            'interest_due' => '0', 'fees_due' => '0', 'penalty_due' => '0', 'principal_paid' => '0', 'interest_paid' => '0', 'fees_paid' => '0',
            'penalty_paid' => '0', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function loan(object $t): int
    {
        $client = DB::table('client_profiles')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'client_number' => 'C-1', 'client_type' => 'individual', 'kyc_status' => 'verified', 'status' => 'active', 'registered_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('loan_products')->insertGetId(['tenant_id' => $t->id, 'code' => 'LP', 'name' => 'LP', 'currency_code' => 'TZS',
            'min_principal' => '1', 'max_principal' => '1000000', 'term_unit' => 'month', 'interest_method' => 'flat', 'annual_interest_rate' => '0',
            'repayment_frequency' => 'monthly', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $application = DB::table('loan_applications')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'application_number' => 'A-1', 'client_id' => $client, 'loan_product_id' => $product, 'requested_amount' => '500000',
            'term_unit' => 'month', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('loan_accounts')->insertGetId(['tenant_id' => $t->id, 'branch_id' => $t->branch_id, 'uuid' => (string) Str::uuid(),
            'loan_number' => 'L-1', 'application_id' => $application, 'client_id' => $client, 'loan_product_id' => $product, 'currency_code' => 'TZS',
            'principal_amount' => '500000', 'annual_interest_rate' => '0', 'interest_method' => 'flat', 'term_unit' => 'month',
            'repayment_frequency' => 'monthly', 'principal_outstanding' => '500000', 'interest_outstanding' => '0', 'fees_outstanding' => '0',
            'penalty_outstanding' => '0', 'total_paid' => '0', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }
}
