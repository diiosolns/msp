<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Phase 6: receipts and closure racing in separate PHP processes with their own connections
 * (tools/v1/concurrent_receipt.php). The fixture is built through the screens in a disposable database,
 * msp_p6_concurrency_test, and committed (no RefreshDatabase transaction) so the workers can see it.
 *
 *  - two cashiers key the full balance at the same moment: one receipt is accepted, the other is denied;
 *  - the same posted final receipt is completed twice at once: one allocation set, the loan closes once;
 *  - a new receipt is keyed while the final receipt completes: the loan closes once and the new receipt is denied.
 */
final class ConcurrentLoanReceiptTest extends MariaDbTestCase
{
    use Phase6Fixtures;

    private const DB = 'msp_p6_concurrency_test';
    private string $original;

    protected function refreshDatabase(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires MariaDB (phpunit.mariadb.xml).');
        }
        $this->original = (string) config('database.connections.mysql.database');
        DB::statement('DROP DATABASE IF EXISTS ' . self::DB);
        DB::statement('CREATE DATABASE ' . self::DB . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        config(['database.connections.mysql.database' => self::DB]);
        DB::purge('mysql');
        DB::reconnect('mysql');
        $this->assertSame(self::DB, DB::selectOne('select database() as db')->db);
        Artisan::call('migrate', ['--force' => true]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase6();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        if (isset($this->original)) {
            DB::statement('DROP DATABASE IF EXISTS ' . self::DB);
            config(['database.connections.mysql.database' => $this->original]);
            DB::purge('mysql');
        }
        parent::tearDown();
    }

    /** Runs workers at the same instant; each is [mode, user handle, ...args]. */
    private function race(array $workers): array
    {
        $tool = base_path('tools/v1/concurrent_receipt.php');
        $startAt = (string) (microtime(true) + 3.0);
        $pool = Process::pool(function ($pool) use ($workers, $tool, $startAt) {
            foreach ($workers as [$mode, $who, $args]) {
                $pool->timeout(60)->command(array_merge([PHP_BINARY, $tool, $mode, self::DB, (string) $this->t->id, (string) $this->u[$who]->id],
                    array_map('strval', $args), [$startAt]));
            }
        })->start()->wait();
        $results = [];
        foreach ($pool as $result) {
            $this->assertTrue($result->successful(), $result->errorOutput() . $result->output());
            $results[] = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
        }
        return $results;
    }

    /** Final receipt keyed, settled and its journal posted, but not yet completed. Returns the settlement id. */
    private function postedNotCompleted(int $loan, string $amount, string $reference): int
    {
        $this->as('cashier')->post(route('loans.repayments.store'), ['loan_id' => $loan, 'amount' => $amount, 'payment_method' => 'cash',
            'value_date' => now()->toDateString(), 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()])->assertSessionHasNoErrors();
        $repayment = $this->lastId('loan_repayments');
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'loan_repayment', 'source_id' => $repayment,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox])->assertSessionHasNoErrors();
        $p = DB::table('pay_transactions')->where('settlement_key', 'loan_repayment:' . $repayment)->first();
        $this->as('cashier')->post(route('payments.settlements.evidence', $p->id), ['reference' => $reference])->assertSessionHasNoErrors();
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => $reference, 'amount' => $amount])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->approveAndPost((int) DB::table('pay_transactions')->where('id', $p->id)->value('journal_entry_id'));
        $this->assertSame('journal_posted', DB::table('pay_transactions')->where('id', $p->id)->value('settlement_status'),
            'the poster may not take receipts, so completion is left to the cashier');
        return (int) $p->id;
    }

    public function test_concurrent_receipts_and_closure_apply_exactly_once(): void
    {
        // Two cashiers key the full balance of the same loan at once.
        [, $loanA] = $this->approvedLoan();
        $this->disburse($loanA);
        $results = $this->race([['enter', 'cashier', [$loanA, '321000.0000']], ['enter', 'cashier', [$loanA, '321000.0000']]]);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']), json_encode($results));
        $this->assertStringContainsString('exceeds', strtolower(json_encode(array_values(array_filter($results, fn ($r) => !$r['ok']))[0]['error'])));
        $this->assertSame(1, DB::table('loan_repayments')->where('loan_id', $loanA)->count());

        // The same posted final receipt completed twice at once.
        [, $loanB] = $this->approvedLoan();
        $this->disburse($loanB);
        $settlement = $this->postedNotCompleted($loanB, '321000.0000', 'RACE-B');
        $results = $this->race([['complete', 'cashier', [$settlement]], ['complete', 'cashier', [$settlement]]]);
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($results));
        }
        $repayment = (int) DB::table('loan_repayments')->where('loan_id', $loanB)->value('id');
        $this->assertSame('posted', DB::table('loan_repayments')->where('id', $repayment)->value('status'));
        $this->assertSame('321000.0000', \App\Support\Money\Decimal::fmt((string) DB::table('loan_repayment_allocations')->where('repayment_id', $repayment)->sum('amount')));
        $this->assertSame('closed', $this->loanRow($loanB)->status);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'loan.account.closed')->where('entity_id', $loanB)->count());
        $this->assertSame(0, DB::table('loan_schedules')->where('loan_id', $loanB)->whereRaw('principal_paid > principal_due OR interest_paid > interest_due OR fees_paid > fees_due')->count());
        $this->assertReconciled($loanB);

        // A new receipt keyed while the final receipt completes.
        [, $loanC] = $this->approvedLoan();
        $this->disburse($loanC);
        $settlement = $this->postedNotCompleted($loanC, '321000.0000', 'RACE-C');
        $results = $this->race([['complete', 'cashier', [$settlement]], ['enter', 'cashier', [$loanC, '1000.0000']]]);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], 'no receipt may be accepted against a loan that is closing or closed');
        $this->assertSame(1, DB::table('loan_repayments')->where('loan_id', $loanC)->count());
        $this->assertSame('closed', $this->loanRow($loanC)->status);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'loan.account.closed')->where('entity_id', $loanC)->count());
        $this->assertReconciled($loanC);
    }
}
