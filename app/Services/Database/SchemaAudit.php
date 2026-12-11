<?php

declare(strict_types=1);

namespace App\Services\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Compares the live database with the committed release schema
 * (database/schema/v1_release_schema.json, generated from a fresh InnoDB install)
 * and audits the data each constraint depends on. It never changes data.
 *
 * Each finding: [check, severity, table, subject, detail, count, sample_ids].
 * severity: blocker (constraint/upgrade step must not be applied), warning (review), info.
 */
final class SchemaAudit
{
    public const RELEASE_SCHEMA = 'database/schema/v1_release_schema.json';
    public const INNODB_MAX_KEY_BYTES = 3072;
    private const SAMPLE = 50;

    /** Columns that hold external or business references which must not repeat inside a tenant. */
    private const REFERENCE_COLUMN = '/(^|_)(reference|number|idempotency_key|provider_event_id|receipt_number)$/';

    /** Money/rate columns that must be exact decimals, never binary floating point. */
    private const MONEY_COLUMN = '/(amount|balance|principal|interest|rate|fee|total|limit|price|debit|credit|penalty|charge|outstanding|paid|due)/';

    public function __construct(private readonly SchemaInspector $inspector) {}

    /** Indexes V1 adds on top of the release migrations (SchemaUpgrader::EXTRA_INDEXES). */
    private static function isV1Index(string $table, array $idx): bool
    {
        foreach (SchemaUpgrader::EXTRA_INDEXES as [$t, , $unique, $cols]) {
            if ($t === $table && SchemaInspector::indexSignature(['unique' => $unique, 'columns' => $cols]) === SchemaInspector::indexSignature($idx)) {
                return true;
            }
        }
        return false;
    }

    public static function releaseSchema(): array
    {
        $path = base_path(self::RELEASE_SCHEMA);
        if (!is_file($path)) {
            throw new RuntimeException('Missing ' . self::RELEASE_SCHEMA . '; run php artisan v1:schema-snapshot on a fresh install.');
        }
        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> */
    public function run(?array $expected = null, bool $withData = true): array
    {
        $expected ??= self::releaseSchema();
        $live = $this->inspector->snapshot();
        $findings = [];
        $add = function (string $check, string $severity, string $table, string $subject, string $detail, int $count = 0, array $ids = []) use (&$findings): void {
            $findings[] = compact('check', 'severity', 'table', 'subject', 'detail', 'count') + ['sample_ids' => array_slice($ids, 0, self::SAMPLE)];
        };

        foreach ($expected['tables'] as $name => $exp) {
            $tbl = $live['tables'][$name] ?? null;
            if ($tbl === null) {
                $add('missing_table', 'blocker', $name, $name, 'Table defined by release migrations is absent.');
                continue;
            }
            if (strcasecmp((string) $tbl['engine'], 'InnoDB') !== 0) {
                $add('engine', 'blocker', $name, (string) $tbl['engine'], 'Not transactional: DB::transaction() and lockForUpdate() do not protect this table; foreign keys are ignored.');
            }
            if ($tbl['collation'] !== $exp['collation']) {
                $add('table_collation', 'warning', $name, (string) $tbl['collation'], "Expected {$exp['collation']}.");
            }
            foreach ($exp['columns'] as $col => $ec) {
                $lc = $tbl['columns'][$col] ?? null;
                if ($lc === null) {
                    $add('missing_column', 'blocker', $name, $col, "Expected {$ec['type']}.");
                    continue;
                }
                if ($lc['type'] !== $ec['type']) {
                    $add('column_type', 'warning', $name, $col, "Live {$lc['type']}, release {$ec['type']}.");
                }
                if ($lc['nullable'] !== (SchemaUpgrader::COLUMN_CHANGES[$name][$col]['nullable'] ?? $ec['nullable'])) {
                    $add('column_nullability', 'warning', $name, $col, 'Live ' . ($lc['nullable'] ? 'NULL' : 'NOT NULL') . ', release ' . ($ec['nullable'] ? 'NULL' : 'NOT NULL') . '.');
                }
                if ($lc['collation'] !== $ec['collation']) {
                    $add('column_collation', 'warning', $name, $col, "Live {$lc['collation']}, release {$ec['collation']}.");
                }
            }
            foreach ($tbl['columns'] as $col => $lc) {
                if (!isset($exp['columns'][$col])) {
                    $add('extra_column', 'info', $name, $col, "Present only in this database ({$lc['type']}).");
                }
                if (in_array($lc['data_type'], ['float', 'double', 'real'], true) && preg_match(self::MONEY_COLUMN, $col)) {
                    $add('inexact_money_column', 'blocker', $name, $col, "{$lc['type']} cannot hold exact money/rates.");
                }
            }
            $liveSigs = [];
            foreach ($tbl['indexes'] as $iname => $idx) {
                $liveSigs[SchemaInspector::indexSignature($idx)] = $iname;
                if ($idx['type'] === 'HASH') {
                    $add('hash_index', 'blocker', $name, $iname, 'Long unique key emulated with USING HASH (' . implode(',', $idx['columns']) . '); cannot back a foreign key and is rebuilt as BTREE on InnoDB.');
                }
                $bytes = SchemaInspector::indexBytes($tbl, $idx);
                if ($idx['type'] !== 'HASH' && $bytes > self::INNODB_MAX_KEY_BYTES) {
                    $add('index_too_long', 'blocker', $name, $iname, "{$bytes} bytes exceeds the InnoDB limit of " . self::INNODB_MAX_KEY_BYTES . '.');
                }
            }
            foreach ($exp['indexes'] as $iname => $idx) {
                if (!isset($liveSigs[SchemaInspector::indexSignature($idx)]) && !SchemaUpgrader::isRetired($name, (bool) $idx['unique'], $idx['columns'])) {
                    $add('missing_index', $idx['unique'] ? 'blocker' : 'warning', $name, $iname, ($idx['unique'] ? 'Unique ' : '') . 'index (' . implode(',', $idx['columns']) . ') is absent.');
                }
            }
            $expSigs = array_flip(array_map([SchemaInspector::class, 'indexSignature'], $exp['indexes']));
            foreach ($tbl['indexes'] as $iname => $idx) {
                if (!isset($expSigs[SchemaInspector::indexSignature($idx)]) && !self::isV1Index($name, $idx)) {
                    $add('extra_index', 'info', $name, $iname, 'Present only in this database (' . implode(',', $idx['columns']) . ').');
                }
            }
        }
        foreach (array_diff(array_keys($live['tables']), array_keys($expected['tables']), ['sys_db_upgrade_steps', 'sys_db_upgrade_findings']) as $extra) {
            $add('extra_table', 'info', $extra, $extra, 'Not created by release migrations.');
        }

        $liveFk = [];
        foreach ($live['foreign_keys'] as $fk) {
            $liveFk[SchemaInspector::foreignKeySignature($fk)] = true;
        }
        foreach ($expected['foreign_keys'] as $fname => $fk) {
            if (!isset($liveFk[SchemaInspector::foreignKeySignature($fk)])) {
                $add('missing_foreign_key', 'warning', $fk['table'], $fname, SchemaInspector::foreignKeySignature($fk));
            }
            foreach ($this->foreignKeyTypeIssues($live, $fk) as $issue) {
                $add('foreign_key_type', 'blocker', $fk['table'], $fname, $issue);
            }
            if ($withData && isset($live['tables'][$fk['table']], $live['tables'][$fk['references']])) {
                foreach ($this->foreignKeyDataIssues($live, $fk) as [$check, $detail, $ids]) {
                    $add($check, 'blocker', $fk['table'], $fname, $detail, count($ids), $ids);
                }
            }
        }

        if ($withData) {
            foreach ($expected['tables'] as $name => $exp) {
                if (!isset($live['tables'][$name])) {
                    continue;
                }
                foreach ($exp['indexes'] as $iname => $idx) {
                    if ($idx['unique'] && $iname !== 'PRIMARY') {
                        $dups = $this->duplicates($name, $idx['columns']);
                        if ($dups) {
                            $add('duplicate_unique_key', 'blocker', $name, $iname, count($dups) . ' duplicate groups on (' . implode(',', $idx['columns']) . ').', count($dups), array_merge(...array_values($dups)));
                        }
                    }
                }
                $cols = $live['tables'][$name]['columns'];
                foreach ($cols as $col => $c) {
                    if (preg_match(self::REFERENCE_COLUMN, $col) && in_array($c['data_type'], ['varchar', 'char'], true)) {
                        $scope = isset($cols['tenant_id']) ? ['tenant_id', $col] : [$col];
                        if ($this->coveredByUnique($exp, $scope)) {
                            continue;
                        }
                        $dups = $this->duplicates($name, $scope);
                        if (!$dups && !$this->coveredByUnique(['indexes' => $live['tables'][$name]['indexes']], $scope)) {
                            $add('unenforced_reference', 'info', $name, $col, 'No unique key on (' . implode(',', $scope) . '); concurrent writers could repeat a value.');
                        }
                        if ($dups) {
                            $add('duplicate_reference', 'warning', $name, $col, count($dups) . ' repeated values within ' . implode(',', $scope) . ' (no unique key enforces it).', count($dups), array_merge(...array_values($dups)));
                        }
                    }
                }
            }
        }

        if ($withData) {
            foreach ((array) config('v1_upgrade.domain_values', []) as $target => $allowed) {
                [$table, $col] = explode('.', $target, 2);
                if (!isset($live['tables'][$table]['columns'][$col])) {
                    continue;
                }
                $idCol = isset($live['tables'][$table]['columns']['id']) ? '`id`' : '0';
                $rows = DB::table($table)->selectRaw("{$idCol} AS id, `{$col}` AS v")->whereNotNull($col)->whereNotIn($col, $allowed)->limit(1000)->get();
                foreach ($rows->groupBy('v') as $value => $group) {
                    $add('unexpected_value', 'warning', $table, $col, "Value '{$value}' is never written by the application (allowed: " . implode(', ', $allowed) . '). Review; not changed by the upgrade.', $group->count(), $group->pluck('id')->map(fn ($i) => (int) $i)->all());
                }
            }
            $pattern = (string) config('v1_upgrade.seed_like_pattern');
            foreach ($live['tables'] as $table => $t) {
                if (!isset($t['columns']['id']) || !isset($expected['tables'][$table])) {
                    continue;
                }
                foreach ($t['columns'] as $col => $c) {
                    if (!in_array($c['data_type'], ['varchar', 'char'], true) || ($c['length'] ?? 0) > 255 || preg_match('/(^|_)(name|description|title|label|note|notes)$/', $col)) {
                        continue;
                    }
                    $rows = DB::table($table)->select(['id', $col])->whereRaw("`{$col}` REGEXP ?", [trim($pattern, '/')])->limit(200)->get();
                    if ($rows->isNotEmpty()) {
                        $add('seed_like_value', 'warning', $table, $col, 'Values look factory-generated (' . $rows->pluck($col)->unique()->take(5)->implode(', ') . '). Not re-linked or changed.', $rows->count(), $rows->pluck('id')->map(fn ($i) => (int) $i)->all());
                    }
                }
            }
        }

        foreach ($this->ledgerDrift($live) as [$severity, $subject, $detail]) {
            $add('migration_ledger', $severity, 'migrations', $subject, $detail);
        }

        return $findings;
    }

    /** @return list<string> */
    public function foreignKeyTypeIssues(array $live, array $fk): array
    {
        $issues = [];
        $child = $live['tables'][$fk['table']]['columns'] ?? [];
        $parent = $live['tables'][$fk['references']]['columns'] ?? [];
        foreach ($fk['columns'] as $i => $c) {
            $p = $fk['referenced_columns'][$i];
            if (!isset($child[$c], $parent[$p])) {
                $issues[] = "Column {$fk['table']}.{$c} or {$fk['references']}.{$p} missing.";
                continue;
            }
            $baseC = preg_replace('/\(\d+\)\s*/', ' ', strtolower($child[$c]['type']));
            $baseP = preg_replace('/\(\d+\)\s*/', ' ', strtolower($parent[$p]['type']));
            if (trim($baseC) !== trim($baseP)) {
                $issues[] = "{$fk['table']}.{$c} is {$child[$c]['type']} but {$fk['references']}.{$p} is {$parent[$p]['type']}.";
            }
            if ($child[$c]['collation'] !== $parent[$p]['collation']) {
                $issues[] = "{$fk['table']}.{$c} collation {$child[$c]['collation']} differs from {$fk['references']}.{$p} {$parent[$p]['collation']}.";
            }
        }
        // The referenced columns must be the leftmost columns of an index on the parent.
        $parentIdx = $live['tables'][$fk['references']]['indexes'] ?? [];
        $covered = false;
        foreach ($parentIdx as $idx) {
            if ($idx['type'] !== 'HASH' && array_slice($idx['columns'], 0, count($fk['referenced_columns'])) === $fk['referenced_columns']) {
                $covered = true;
            }
        }
        if (!$covered) {
            $issues[] = "{$fk['references']}(" . implode(',', $fk['referenced_columns']) . ') has no usable BTREE index for the reference.';
        }
        return $issues;
    }

    /** Orphans and cross-tenant parents. @return list<array{0:string,1:string,2:list<int>}> */
    public function foreignKeyDataIssues(array $live, array $fk): array
    {
        $out = [];
        $t = $fk['table'];
        $p = $fk['references'];
        $notNull = implode(' AND ', array_map(fn ($c) => "c.`{$c}` IS NOT NULL", $fk['columns']));
        $join = implode(' AND ', array_map(fn ($c, $r) => "p.`{$r}` = c.`{$c}`", $fk['columns'], $fk['referenced_columns']));
        $hasId = isset($live['tables'][$t]['columns']['id']);
        $idExpr = $hasId ? 'c.`id`' : '0';
        $orphans = array_map('intval', array_column(DB::select(
            "SELECT {$idExpr} AS id FROM `{$t}` c WHERE {$notNull} AND NOT EXISTS (SELECT 1 FROM `{$p}` p WHERE {$join}) LIMIT 1000"), 'id'));
        if ($orphans) {
            $out[] = ['orphan_rows', count($orphans) . " rows reference a missing {$p} row.", $orphans];
        }
        $childCols = $live['tables'][$t]['columns'];
        $parentCols = $live['tables'][$p]['columns'];
        if (isset($childCols['tenant_id'], $parentCols['tenant_id']) && !in_array('tenant_id', $fk['columns'], true) && $p !== 'tenant_institutions') {
            $cross = array_map('intval', array_column(DB::select(
                "SELECT {$idExpr} AS id FROM `{$t}` c JOIN `{$p}` p ON {$join} WHERE {$notNull} AND p.`tenant_id` <> c.`tenant_id` LIMIT 1000"), 'id'));
            if ($cross) {
                $out[] = ['cross_tenant_parent', count($cross) . " rows point at a {$p} row of another tenant.", $cross];
            }
        }
        return $out;
    }

    /** @return array<string, list<int>> duplicate value => ids */
    public function duplicates(string $table, array $columns): array
    {
        $cols = implode(', ', array_map(fn ($c) => "`{$c}`", $columns));
        $nn = implode(' AND ', array_map(fn ($c) => "`{$c}` IS NOT NULL", $columns));
        $hasId = DB::selectOne('SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, 'id'])->n > 0;
        $ids = $hasId ? 'GROUP_CONCAT(`id` ORDER BY `id`)' : "''";
        $rows = DB::select("SELECT CONCAT_WS('|', {$cols}) k, {$ids} ids FROM `{$table}` WHERE {$nn} GROUP BY {$cols} HAVING COUNT(*) > 1 LIMIT 200");
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->k] = $r->ids === '' ? [] : array_map('intval', explode(',', (string) $r->ids));
        }
        return $out;
    }

    private function coveredByUnique(array $table, array $columns): bool
    {
        foreach ($table['indexes'] as $idx) {
            if ($idx['unique'] && array_diff($idx['columns'], $columns) === []) {
                return true;
            }
        }
        return false;
    }

    /** @return list<array{0:string,1:string,2:string}> */
    public function ledgerDrift(array $live): array
    {
        $out = [];
        if (!isset($live['tables']['migrations'])) {
            return [['blocker', 'migrations', 'Ledger table missing.']];
        }
        $files = array_map(fn ($f) => basename($f, '.php'), File::glob(database_path('migrations/*.php')));
        $ran = DB::table('migrations')->pluck('migration')->all();
        foreach (array_diff($ran, $files) as $m) {
            $out[] = ['warning', $m, 'Recorded as run but no migration file exists.'];
        }
        foreach (array_count_values($ran) as $m => $n) {
            if ($n > 1) {
                $out[] = ['warning', $m, "Recorded {$n} times."];
            }
        }
        $fkCount = count($live['foreign_keys']);
        if (in_array('2026_01_10_000000_add_foreign_keys', $ran, true) && $fkCount === 0) {
            $out[] = ['warning', '2026_01_10_000000_add_foreign_keys', 'Recorded as run but the database has no foreign keys (created on MyISAM, which ignores them).'];
        }
        return $out;
    }

    /** Persist findings for review (table created by the V1 compatibility migration). */
    public function persist(array $findings, string $runId): void
    {
        if (!DB::getSchemaBuilder()->hasTable('sys_db_upgrade_findings')) {
            return;
        }
        foreach (array_chunk($findings, 200) as $chunk) {
            DB::table('sys_db_upgrade_findings')->insert(array_map(fn ($f) => [
                'run_id' => $runId, 'check_name' => $f['check'], 'severity' => $f['severity'], 'table_name' => $f['table'],
                'subject' => mb_substr((string) $f['subject'], 0, 191), 'detail' => $f['detail'], 'row_count' => $f['count'],
                'sample_ids' => json_encode($f['sample_ids']), 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
            ], $chunk));
        }
    }
}
