<?php

declare(strict_types=1);

namespace App\Services\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Forward, resumable V1 schema upgrade for MySQL-family databases.
 *
 * MariaDB DDL commits implicitly, so every operation is a separate step that is
 * (1) decided from the live schema, not from history, (2) checkpointed in
 * sys_db_upgrade_steps before and after it runs, and (3) verified afterwards.
 * An interrupted run is resumed by running it again: completed work is detected
 * in information_schema and skipped. No step updates or deletes table rows.
 *
 * Order: engines (rebuilding USING HASH uniques as BTREE) -> column alignment ->
 * missing indexes -> foreign keys. A foreign key is only added when its audit
 * (types, parent index, orphans, cross-tenant parents) passes; otherwise the step is
 * recorded as skipped with findings in sys_db_upgrade_findings for review.
 */
final class SchemaUpgrader
{
    /**
     * Release indexes V1 deliberately removes: [table, unique, columns]. Never re-created by the upgrader,
     * never reported missing by SchemaAudit. Phase 4: a client may have several membership periods in a
     * group (migration 2026_12_13_000001_client_group_membership_periods).
     */
    public const RETIRED_INDEXES = [
        ['client_group_members', true, ['tenant_id', 'group_id', 'client_id']],
        // Phase 9G: one domain may serve several institutions (migration 2026_12_23_000001_v1_shared_tenant_domains).
        ['tenant_domains', true, ['domain']],
    ];

    public static function isRetired(string $table, bool $unique, array $columns): bool
    {
        $sig = SchemaInspector::indexSignature(['unique' => $unique, 'columns' => $columns]);
        foreach (self::RETIRED_INDEXES as [$t, $u, $c]) {
            if ($t === $table && SchemaInspector::indexSignature(['unique' => $u, 'columns' => $c]) === $sig) return true;
        }
        return false;
    }

    /** Indexes V1 adds beyond the release migrations: production-only indexes (kept and added to fresh installs) and concurrent-uniqueness keys. */
    public const EXTRA_INDEXES = [
        ['client_group_members', 'client_group_members_period_index', false, ['tenant_id', 'group_id', 'client_id', 'joined_at']],
        ['audit_logs', 'audit_logs_tenant_actor_idx', false, ['tenant_id', 'actor_user_id']],
        ['audit_logs', 'audit_logs_tenant_correlation_idx', false, ['tenant_id', 'correlation_id']],
        ['audit_logs', 'audit_logs_tenant_time_idx', false, ['tenant_id', 'occurred_at']],
        ['audit_security_events', 'audit_security_tenant_severity_idx', false, ['tenant_id', 'severity', 'occurred_at']],
        ['audit_security_events', 'audit_security_tenant_time_idx', false, ['tenant_id', 'occurred_at']],
        ['sub_invoices', 'idx_invoices_subscription', false, ['subscription_id']],
        ['sub_invoices', 'uq_invoice_number', true, ['invoice_number']],
        ['sub_payments', 'idx_payments_invoice', false, ['invoice_id']],
        ['sub_subscriptions', 'idx_subscriptions_tenant_status_dates', false, ['tenant_id', 'status', 'starts_at', 'ends_at']],
        // Concurrent uniqueness: the application already treats these as unique (validation /
        // generated from the row id) but nothing stopped two concurrent writers. Enforced only
        // when existing data has no duplicates; otherwise skipped with a finding.
        ['acc_expenses', 'acc_expenses_tenant_expense_number_unique', true, ['tenant_id', 'expense_number']],
        ['pay_refunds', 'pay_refunds_tenant_refund_reference_unique', true, ['tenant_id', 'refund_reference']],
        ['acc_expense_categories', 'acc_expense_categories_tenant_code_unique', true, ['tenant_id', 'code']],
        // Phase 9G: replaces the platform-wide unique domain; an institution lists a domain once.
        ['tenant_domains', 'tenant_domains_tenant_id_domain_unique', true, ['tenant_id', 'domain']],
    ];

    /** Release columns whose definition V1 changes: table => [column => [nullable]]. */
    public const COLUMN_CHANGES = [
        // Platform-wide report exports carry no tenant (production already allows NULL).
        'report_exports' => ['tenant_id' => ['nullable' => true]],
    ];

    private string $runId;
    private int $completedThisRun = 0;
    /** @var list<array{step:string,status:string,detail:string}> */
    private array $log = [];

    public function __construct(private readonly SchemaInspector $inspector, private readonly SchemaAudit $audit) {}

    /** @return list<array{step:string,status:string,detail:string}> */
    public function run(?callable $progress = null): array
    {
        $this->runId = (string) Str::uuid();
        $this->completedThisRun = 0;
        $this->log = [];
        $this->ensureLedger();
        $expected = SchemaAudit::releaseSchema();

        $this->convertEngines($progress);
        $this->alignColumns($progress);
        $this->addIndexes($expected, $progress);
        $this->addForeignKeys($expected, $progress);

        // A step left 'started' by an interrupted run had already committed its DDL: every phase
        // above re-reads the live schema and only skips work that is present, so it is now verified.
        DB::table('sys_db_upgrade_steps')->where('status', 'started')->update([
            'status' => 'completed', 'finished_at' => now(), 'updated_at' => now(), 'run_id' => $this->runId,
            'detail' => 'Applied by an interrupted run; verified in the live schema on resume.',
        ]);

        return $this->log;
    }

    public function ensureLedger(): void
    {
        if (!Schema::hasTable('sys_db_upgrade_steps')) {
            Schema::create('sys_db_upgrade_steps', function ($t): void {
                $t->id();
                $t->string('step_key', 191)->unique();
                $t->string('status', 20);
                $t->unsignedInteger('attempts')->default(0);
                $t->text('statement')->nullable();
                $t->text('detail')->nullable();
                $t->uuid('run_id')->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('sys_db_upgrade_findings')) {
            Schema::create('sys_db_upgrade_findings', function ($t): void {
                $t->id();
                $t->uuid('run_id');
                $t->string('check_name', 60);
                $t->string('severity', 20);
                $t->string('table_name', 64);
                $t->string('subject', 191);
                $t->text('detail');
                $t->unsignedInteger('row_count')->default(0);
                $t->json('sample_ids')->nullable();
                $t->string('status', 20)->default('open');
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->timestamps();
                $t->index(['status', 'check_name']);
            });
        }
    }

    private function convertEngines(?callable $progress): void
    {
        $snap = $this->inspector->snapshot();
        foreach ($snap['tables'] as $table => $t) {
            $hash = array_filter($t['indexes'], fn ($i) => $i['type'] === 'HASH');
            if (strcasecmp((string) $t['engine'], 'InnoDB') === 0 && $hash === []) {
                continue;
            }
            $parts = [];
            $blocked = [];
            foreach ($hash as $name => $idx) {
                if ($idx['unique'] && $this->audit->duplicates($table, $idx['columns']) !== []) {
                    $blocked[] = $name;
                    continue;
                }
                $bytes = SchemaInspector::indexBytes($t, $idx);
                if ($bytes > SchemaAudit::INNODB_MAX_KEY_BYTES) {
                    $blocked[] = $name;
                    continue;
                }
                $cols = implode(', ', array_map(fn ($c) => "`{$c}`", $idx['columns']));
                $parts[] = "DROP INDEX `{$name}`";
                $parts[] = 'ADD ' . ($idx['unique'] ? 'UNIQUE ' : '') . "INDEX `{$name}` ({$cols}) USING BTREE";
            }
            if ($blocked !== []) {
                $this->skip("engine:{$table}", 'HASH index(es) ' . implode(', ', $blocked) . ' have duplicates or exceed the key limit; table left as is. See findings.');
                $this->audit->persist(array_map(fn ($n) => ['check' => 'hash_index', 'severity' => 'blocker', 'table' => $table, 'subject' => $n,
                    'detail' => 'Cannot rebuild as BTREE: duplicates or key too long.', 'count' => 0, 'sample_ids' => []], $blocked), $this->runId);
                continue;
            }
            $parts[] = 'ENGINE=InnoDB';
            $sql = "ALTER TABLE `{$table}` " . implode(', ', $parts);
            $this->step("engine:{$table}", $sql, function () use ($sql): void {
                DB::statement($sql);
            }, function () use ($table): bool {
                $t = $this->inspector->snapshot()['tables'][$table];
                return strcasecmp((string) $t['engine'], 'InnoDB') === 0
                    && array_filter($t['indexes'], fn ($i) => $i['type'] === 'HASH') === [];
            }, $progress);
        }
    }

    private function alignColumns(?callable $progress): void
    {
        $snap = $this->inspector->snapshot();
        foreach (self::COLUMN_CHANGES as $table => $cols) {
            foreach ($cols as $col => $change) {
                $live = $snap['tables'][$table]['columns'][$col] ?? null;
                if ($live === null || $live['nullable'] === $change['nullable']) {
                    continue;
                }
                $sql = "ALTER TABLE `{$table}` MODIFY `{$col}` {$live['type']} " . ($change['nullable'] ? 'NULL' : 'NOT NULL');
                $this->step("column:{$table}.{$col}", $sql, fn () => DB::statement($sql),
                    fn () => $this->inspector->snapshot()['tables'][$table]['columns'][$col]['nullable'] === $change['nullable'], $progress);
            }
        }
    }

    private function addIndexes(array $expected, ?callable $progress): void
    {
        $wanted = [];
        foreach ($expected['tables'] as $table => $t) {
            foreach ($t['indexes'] as $name => $idx) {
                if ($name !== 'PRIMARY' && !self::isRetired($table, (bool) $idx['unique'], $idx['columns'])) {
                    $wanted[] = [$table, $name, $idx['unique'], $idx['columns']];
                }
            }
        }
        $wanted = array_merge($wanted, self::EXTRA_INDEXES);
        $snap = $this->inspector->snapshot();
        foreach ($wanted as [$table, $name, $unique, $columns]) {
            if (!isset($snap['tables'][$table])) {
                continue;
            }
            $sig = SchemaInspector::indexSignature(['unique' => $unique, 'columns' => $columns]);
            $present = false;
            foreach ($snap['tables'][$table]['indexes'] as $live) {
                $present = $present || (SchemaInspector::indexSignature($live) === $sig && $live['type'] !== 'HASH');
            }
            if ($present) {
                continue;
            }
            if (isset($snap['tables'][$table]['indexes'][$name])) {
                $name = substr($name, 0, 56) . '_v1';
            }
            if ($unique && ($dups = $this->audit->duplicates($table, $columns)) !== []) {
                $this->skip("index:{$table}.{$name}", count($dups) . ' duplicate groups; unique index not created. See findings.');
                $this->audit->persist([['check' => 'duplicate_unique_key', 'severity' => 'blocker', 'table' => $table, 'subject' => $name,
                    'detail' => 'Unique index not created: duplicates on (' . implode(',', $columns) . ').', 'count' => count($dups),
                    'sample_ids' => array_merge(...array_values($dups))]], $this->runId);
                continue;
            }
            $cols = implode(', ', array_map(fn ($c) => "`{$c}`", $columns));
            $sql = "ALTER TABLE `{$table}` ADD " . ($unique ? 'UNIQUE ' : '') . "INDEX `{$name}` ({$cols})";
            $this->step("index:{$table}.{$name}", $sql, fn () => DB::statement($sql), function () use ($table, $sig): bool {
                foreach ($this->inspector->snapshot()['tables'][$table]['indexes'] as $live) {
                    if (SchemaInspector::indexSignature($live) === $sig) {
                        return true;
                    }
                }
                return false;
            }, $progress);
        }
    }

    private function addForeignKeys(array $expected, ?callable $progress): void
    {
        $live = $this->inspector->snapshot();
        $have = [];
        foreach ($live['foreign_keys'] as $fk) {
            $have[SchemaInspector::foreignKeySignature($fk)] = true;
        }
        foreach ($expected['foreign_keys'] as $name => $fk) {
            $sig = SchemaInspector::foreignKeySignature($fk);
            if (isset($have[$sig]) || !isset($live['tables'][$fk['table']], $live['tables'][$fk['references']])) {
                continue;
            }
            $problems = $this->audit->foreignKeyTypeIssues($live, $fk);
            foreach ([$fk['table'], $fk['references']] as $t) {
                if (strcasecmp((string) $live['tables'][$t]['engine'], 'InnoDB') !== 0) {
                    $problems[] = "{$t} is {$live['tables'][$t]['engine']}; foreign keys need InnoDB.";
                }
            }
            $data = $problems === [] ? $this->audit->foreignKeyDataIssues($live, $fk) : [];
            if ($problems !== [] || $data !== []) {
                $this->skip("fk:{$name}", implode(' ', array_merge($problems, array_column($data, 1))));
                $this->audit->persist(array_merge(
                    array_map(fn ($p) => ['check' => 'foreign_key_type', 'severity' => 'blocker', 'table' => $fk['table'], 'subject' => $name, 'detail' => $p, 'count' => 0, 'sample_ids' => []], $problems),
                    array_map(fn ($d) => ['check' => $d[0], 'severity' => 'blocker', 'table' => $fk['table'], 'subject' => $name, 'detail' => $d[1], 'count' => count($d[2]), 'sample_ids' => array_slice($d[2], 0, 50)], $data),
                ), $this->runId);
                continue;
            }
            if (isset($live['foreign_keys'][$name])) {
                $name = substr($name, 0, 56) . '_v1';
            }
            $cols = implode(', ', array_map(fn ($c) => "`{$c}`", $fk['columns']));
            $refs = implode(', ', array_map(fn ($c) => "`{$c}`", $fk['referenced_columns']));
            $sql = "ALTER TABLE `{$fk['table']}` ADD CONSTRAINT `{$name}` FOREIGN KEY ({$cols}) REFERENCES `{$fk['references']}` ({$refs})"
                . " ON DELETE {$fk['on_delete']} ON UPDATE {$fk['on_update']}";
            $this->step("fk:{$name}", $sql, fn () => DB::statement($sql), function () use ($sig): bool {
                foreach ($this->inspector->snapshot()['foreign_keys'] as $fk) {
                    if (SchemaInspector::foreignKeySignature($fk) === $sig) {
                        return true;
                    }
                }
                return false;
            }, $progress);
        }
    }

    private function step(string $key, string $sql, callable $apply, callable $verify, ?callable $progress): void
    {
        // Rehearsal-only fault injection: stop before a step, or after its DDL committed but
        // before the checkpoint (the process "dies" between the two, leaving status 'started').
        $limit = config('v1_upgrade.fail_after_steps');
        $inject = $limit !== null && $limit !== '' && $this->completedThisRun >= (int) $limit;
        $afterApply = config('v1_upgrade.fail_point') === 'after_apply';
        if ($inject && !$afterApply) {
            throw new RuntimeException("Injected interruption before step {$key} (V1_UPGRADE_FAIL_AFTER_STEPS={$limit}).");
        }
        $this->checkpoint($key, 'started', $sql, null);
        try {
            $apply();
        } catch (Throwable $e) {
            $this->checkpoint($key, 'failed', $sql, mb_substr($e->getMessage(), 0, 2000));
            throw $e;
        }
        if ($inject) {
            throw new RuntimeException("Injected interruption after applying step {$key} (V1_UPGRADE_FAIL_AFTER_STEPS={$limit}).");
        }
        if (!$verify()) {
            $this->checkpoint($key, 'failed', $sql, 'Post-condition not met after statement.');
            throw new RuntimeException("Upgrade step {$key} did not produce the expected schema.");
        }
        $this->checkpoint($key, 'completed', $sql, null);
        $this->completedThisRun++;
        $this->log[] = ['step' => $key, 'status' => 'completed', 'detail' => $sql];
        if ($progress) {
            $progress($key, 'completed');
        }
    }

    private function skip(string $key, string $detail): void
    {
        $this->checkpoint($key, 'skipped', null, $detail);
        $this->log[] = ['step' => $key, 'status' => 'skipped', 'detail' => $detail];
    }

    private function checkpoint(string $key, string $status, ?string $sql, ?string $detail): void
    {
        $now = now();
        $existing = DB::table('sys_db_upgrade_steps')->where('step_key', $key)->first();
        $row = ['status' => $status, 'statement' => $sql, 'detail' => $detail, 'run_id' => $this->runId, 'updated_at' => $now];
        if ($status === 'started') {
            $row['started_at'] = $now;
            $row['finished_at'] = null;
            $row['attempts'] = (int) ($existing->attempts ?? 0) + 1;
        } else {
            $row['finished_at'] = $now;
        }
        if ($existing) {
            DB::table('sys_db_upgrade_steps')->where('id', $existing->id)->update($row);
        } else {
            DB::table('sys_db_upgrade_steps')->insert($row + ['step_key' => $key, 'created_at' => $now, 'attempts' => $row['attempts'] ?? 0]);
        }
    }
}
