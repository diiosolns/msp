<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Phase 4: two decisions on the same application at the same moment, in separate PHP processes with
 * their own database connections (tools/v1/concurrent_decision.php). Exactly one may be recorded.
 * Uses its own disposable database, msp_p4_concurrency_test, because the processes cannot see the
 * uncommitted rows of a RefreshDatabase transaction.
 */
final class ConcurrentLoanDecisionTest extends TestCase
{
    private const DB = 'msp_p4_concurrency_test';

    private function mysql(string $sql): void
    {
        $c = config('database.connections.mysql');
        $result = Process::env(['MYSQL_PWD' => (string) $c['password']])->run(['mysql', '-h', (string) $c['host'], '-P', (string) $c['port'],
            '-u', (string) $c['username'], '-e', $sql]);
        $this->assertTrue($result->successful(), $result->errorOutput());
    }

    public function test_concurrent_decisions_record_exactly_one_outcome(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires MariaDB (phpunit.mariadb.xml).');
        }
        $this->mysql('DROP DATABASE IF EXISTS ' . self::DB . '; CREATE DATABASE ' . self::DB . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $tool = base_path('tools/v1/concurrent_decision.php');
        $setup = Process::timeout(300)->run([PHP_BINARY, $tool, 'setup', self::DB]);
        $this->assertTrue($setup->successful(), $setup->errorOutput() . $setup->output());
        $fixture = $setup->output();
        $ids = json_decode($fixture, true, 512, JSON_THROW_ON_ERROR);

        config(['database.connections.race' => ['database' => self::DB] + config('database.connections.mysql')]);
        $race = DB::connection('race');

        $scenarios = [
            'two_approvers' => [['approver1', 'two_approvers:register', 'approved', '500000'], ['approver2', 'two_approvers:queue', 'approved', '400000']],
            'two_entry_points' => [['approver1', 'two_entry_points:register', 'approved', '500000'], ['approver1', 'two_entry_points:queue', 'approved', '500000']],
            'approve_vs_reject' => [['approver1', 'approve_vs_reject:queue', 'approved', '500000'], ['approver2', 'approve_vs_reject:register', 'rejected', '-']],
        ];
        foreach ($scenarios as $scenario => $workers) {
            $startAt = (string) (microtime(true) + 3.0);
            $pool = Process::pool(function ($pool) use ($workers, $tool, $fixture, $startAt) {
                foreach ($workers as [$who, $entry, $decision, $amount]) {
                    $pool->timeout(60)->command([PHP_BINARY, $tool, 'decide', self::DB, $fixture, $who, $entry, $decision, $amount, $startAt]);
                }
            })->start()->wait();
            $results = [];
            foreach ($pool as $result) {
                $this->assertTrue($result->successful(), $result->errorOutput());
                $results[] = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
            }
            $applicationId = $ids['applications'][$scenario];
            $winners = array_values(array_filter($results, fn ($r) => $r['ok']));
            $this->assertCount(1, $winners, "{$scenario}: " . json_encode($results));
            $this->assertSame(1, $race->table('loan_approvals')->where('application_id', $applicationId)->count(), $scenario);
            // Both workers really overlapped: the loser started before the winner finished.
            $loser = array_values(array_filter($results, fn ($r) => !$r['ok']))[0];
            $this->assertLessThan($winners[0]['finished'], $loser['started'], "{$scenario}: workers did not overlap");
            $this->assertStringContainsString('changed after you opened it', json_encode($loser['error']), $scenario);
            $status = $race->table('loan_applications')->where('id', $applicationId)->value('status');
            $decision = $race->table('loan_approvals')->where('application_id', $applicationId)->value('decision');
            $this->assertSame($decision === 'approved' ? 'approved' : $decision, $status, $scenario);
            $this->assertSame(1, $race->table('audit_logs')->where('entity_type', 'loan_approvals')
                ->where('entity_id', $race->table('loan_approvals')->where('application_id', $applicationId)->value('id'))->count());
        }
        DB::purge('race');
        $this->mysql('DROP DATABASE IF EXISTS ' . self::DB);
    }
}
