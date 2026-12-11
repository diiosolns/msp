<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Phase 7: savings operations racing in separate PHP processes with their own connections
 * (tools/v1/concurrent_savings.php). The fixture is built through the screens in a disposable database,
 * msp_p7_concurrency_test, and committed (no RefreshDatabase transaction) so the workers can see it.
 *
 *  - two tellers withdraw at the same moment amounts that each fit but not together: one is accepted;
 *  - the same posted deposit settlement is completed twice at once: the account is credited once;
 *  - two interest runs for the same day at once: one set of daily accruals.
 */
final class ConcurrentSavingsTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    private const DB = 'msp_p7_concurrency_test';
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
        $this->bootPhase7();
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
        $tool = base_path('tools/v1/concurrent_savings.php');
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

    public function test_concurrent_withdrawals_settlement_completion_and_accrual_apply_once(): void
    {
        // Withdrawable = 100 000 - 5 000 minimum = 95 000; each 60 000 + 500 fee fits alone, not together.
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '100000.0000', 'RACE-D1');
        $results = $this->race([['withdraw', 'cashier', [$account, '60000.0000']], ['withdraw', 'cashier', [$account, '60000.0000']]]);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']), json_encode($results));
        $this->assertStringContainsString('insufficient', strtolower(json_encode(array_values(array_filter($results, fn ($r) => !$r['ok']))[0]['error'])));
        $this->assertSame(1, DB::table('savings_transactions')->where('savings_account_id', $account)->where('transaction_type', 'withdrawal')->count());

        // The same posted deposit settlement completed twice at once.
        $other = $this->approvedSavings();
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $other, 'amount' => '50000.0001', 'value_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $deposit = $this->lastId('savings_transactions');
        $this->as('manager')->post(route('savings.transactions.approve', $deposit))->assertSessionHasNoErrors();
        $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'savings_deposit', 'source_id' => $deposit,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox])->assertSessionHasNoErrors();
        $p = DB::table('pay_transactions')->where('settlement_key', 'savings_deposit:' . $deposit)->first();
        $this->as('cashier')->post(route('payments.settlements.evidence', $p->id), ['reference' => 'RACE-D2'])->assertSessionHasNoErrors();
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'RACE-D2', 'amount' => '50000.0001'])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->approveAndPost((int) DB::table('pay_transactions')->where('id', $p->id)->value('journal_entry_id'));
        $this->assertSame('journal_posted', DB::table('pay_transactions')->where('id', $p->id)->value('settlement_status'));
        $results = $this->race([['complete', 'cashier', [$p->id]], ['complete', 'cashier', [$p->id]]]);
        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($results));
        }
        $this->assertSame(['active', '50000.0001'], [$this->savingsRow($other)->status, $this->savingsRow($other)->ledger_balance]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'savings.transaction.posted')->where('entity_id', $deposit)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'settlement.completed')->where('entity_id', $p->id)->count());
        $this->assertSavingsReconciled($other);

        // Two interest runs for the same day at once.
        $this->travelTo6('2026-02-05 10:00:00');
        $results = $this->race([['accrue', 'acc', [$account, now()->subDay()->toDateString()]], ['accrue', 'acc', [$account, now()->subDay()->toDateString()]]]);
        $this->assertSame(3, DB::table('savings_interest_accruals')->where('savings_account_id', $account)->count(), json_encode($results));
        $this->assertSame(3, array_sum(array_map(fn ($r) => $r['created'] ?? 0, $results)));
        $this->assertSame('60.0000', $this->savingsRow($account)->accrued_interest);
        $this->assertSavingsReconciled($account);
    }
}
