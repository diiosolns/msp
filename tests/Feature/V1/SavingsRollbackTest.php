<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Access\PermissionResolver;
use App\Services\Database\DataFingerprint;
use App\Services\Savings\SavingsInterestService;
use App\Services\Settlement\SettlementService;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Phase 7: savings money operations are all-or-nothing. A write failure is injected just before a chosen statement;
 * afterwards the database must equal its fingerprint from before the call (the settlement attempt counter excepted:
 * it is incremented before the transaction on purpose, so a failed completion stays visible). Each scenario ends with
 * an uninjected run that applies the change exactly once and reconciles.
 */
final class SavingsRollbackTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    private ?string $failOn = null;
    private int $failAt = 1;
    private int $seen = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase7();
        DB::beforeExecuting(function (string $sql): void {
            if ($this->failOn !== null && preg_match($this->failOn, $sql) && ++$this->seen === $this->failAt) {
                throw new RuntimeException('Injected write failure: ' . $sql);
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_withdrawal_completion_rolls_back_transaction_fee_balances_settlement_and_audit(): void
    {
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '50000.0000', 'DEP-RB');
        $this->as('cashier')->post(route('savings.withdrawals.store'), ['savings_account_id' => $account, 'amount' => '10000.0001',
            'value_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $tx = $this->lastId('savings_transactions');
        $this->as('manager')->post(route('savings.transactions.approve', $tx))->assertSessionHasNoErrors();
        $p = $this->postedSettlement('savings_withdrawal', $tx, '10000.0001', 'WDR-RB');

        $this->actor('cashier');
        $complete = fn () => app(SettlementService::class)->complete($p);
        $this->assertRollsBack('/^insert into `savings_transactions`/', 1, $complete);
        $this->assertRollsBack('/^update `savings_transactions`/', 1, $complete);
        $this->assertRollsBack('/^update `savings_accounts`/', 1, $complete);
        $this->assertRollsBack('/^insert into `audit_logs`/', 1, $complete);
        $this->assertRollsBack('/^update `pay_transactions` set `settlement_status`/', 1, $complete);

        $complete();
        $complete();
        $row = $this->savingsRow($account);
        $this->assertSame(['39499.9999', '39499.9999'], [$row->ledger_balance, $row->available_balance], 'amount and fee taken once');
        $this->assertSame('posted', DB::table('savings_transactions')->where('id', $tx)->value('status'));
        $this->assertSame(1, DB::table('savings_transactions')->where('related_transaction_id', $tx)->where('transaction_type', 'fee')->count());
        $this->assertSame('completed', DB::table('pay_transactions')->where('id', $p)->value('settlement_status'));
        $this->assertSavingsReconciled($account);
    }

    public function test_accrual_and_capitalisation_roll_back_accruals_credit_and_balances(): void
    {
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '100000.0000', 'DEP-RBI');
        $this->travelTo6('2026-03-03 10:00:00');
        $this->actor('acc');
        $interest = app(SavingsInterestService::class);

        $accrue = fn () => $interest->accrue($account, '2026-03-02');
        $this->assertRollsBack('/^insert into `savings_interest_accruals`/', 5, $accrue);
        $this->assertRollsBack('/^update `savings_accounts`/', 1, $accrue);
        $accrue();
        $this->assertSame('580.0000', $this->savingsRow($account)->accrued_interest);

        $this->as('acc')->post(route('savings.interest.capitalise', $account), ['posting_date' => '2026-03-03'])->assertSessionHasNoErrors();
        $credit = (int) DB::table('savings_transactions')->where('savings_account_id', $account)->where('transaction_type', 'interest_credit')->value('id');
        $journal = (int) DB::table('acc_journal_entries')->where('source_module', 'savings')->where('source_id', $credit)->value('id');
        // The checker posts while the follow-up fails: the journal stands, the account waits, the failure is recorded.
        [$this->failOn, $this->failAt, $this->seen] = ['/^update `savings_interest_accruals`/', 1, 0];
        $this->approveAndPost($journal);
        $this->failOn = null;
        $this->assertSame('posted', DB::table('acc_journal_entries')->where('id', $journal)->value('status'));
        $this->assertSame(['100000.0000', '580.0000'], [$this->savingsRow($account)->ledger_balance, $this->savingsRow($account)->accrued_interest]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'savings.journal_follow_up.pending')->count());

        $this->actor('acc');
        $capitalise = fn () => app(SavingsInterestService::class)->capitaliseConfirmed($credit, $journal);
        $this->assertRollsBack('/^update `savings_interest_accruals`/', 1, $capitalise);
        $this->assertRollsBack('/^update `savings_transactions`/', 1, $capitalise);
        $this->assertRollsBack('/^update `savings_accounts`/', 1, $capitalise);
        $this->assertRollsBack('/^insert into `audit_logs`/', 1, $capitalise);
        $capitalise();
        $capitalise();
        $row = $this->savingsRow($account);
        $this->assertSame(['100540.0000', '40.0000'], [$row->ledger_balance, $row->accrued_interest]);
        $this->assertSame(27, DB::table('savings_interest_accruals')->where('savings_account_id', $account)->where('posted', 1)->count());
        $this->assertSavingsReconciled($account);
    }

    /** Settlement opened, evidenced, confirmed, journal drafted and posted by the checker; completion left to the test. */
    private function postedSettlement(string $type, int $id, string $amount, string $reference): int
    {
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => $type, 'source_id' => $id,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox])->assertSessionHasNoErrors();
        $p = (int) DB::table('pay_transactions')->where('settlement_key', $type . ':' . $id)->value('id');
        $this->as('cashier')->post(route('payments.settlements.evidence', $p), ['reference' => $reference])->assertSessionHasNoErrors();
        $this->as('manager')->post(route('payments.settlements.confirm', $p), ['reference' => $reference, 'amount' => $amount])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('payments.settlements.journal', $p), ['posting_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->approveAndPost((int) DB::table('pay_transactions')->where('id', $p)->value('journal_entry_id'));
        $this->assertSame('journal_posted', DB::table('pay_transactions')->where('id', $p)->value('settlement_status'));
        return $p;
    }

    /** Service calls outside a request: the acting user, the tenant and a fresh permission cache. */
    private function actor(string $who): void
    {
        $this->as($who);
        app(TenantContext::class)->set($this->t->id);
        app(PermissionResolver::class)->forget();
    }

    private function assertRollsBack(string $pattern, int $nth, callable $operation): void
    {
        $payments = fn () => DB::table('pay_transactions')->orderBy('id')->get()->map(fn ($r) => array_diff_key((array) $r, ['settlement_attempts' => 1]))->all();
        $before = app(DataFingerprint::class)->take();
        $paymentsBefore = $payments();
        [$this->failOn, $this->failAt, $this->seen] = [$pattern, $nth, 0];
        try {
            $operation();
            $this->fail("No statement matched {$pattern} #{$nth}; the injection did not fire.");
        } catch (RuntimeException $e) {
            $this->assertStringStartsWith('Injected write failure', $e->getMessage(), $e->getMessage());
        } finally {
            $this->failOn = null;
        }
        $after = app(DataFingerprint::class)->take();
        unset($before['pay_transactions'], $after['pay_transactions']);
        $this->assertSame([], DataFingerprint::compare($before, $after), "Partial write survived failure at {$pattern} #{$nth}");
        $this->assertSame($paymentsBefore, $payments(), "Payment changed after failure at {$pattern} #{$nth}");
    }
}
