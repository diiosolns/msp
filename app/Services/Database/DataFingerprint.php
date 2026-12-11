<?php

declare(strict_types=1);

namespace App\Services\Database;

use Illuminate\Support\Facades\DB;

/**
 * Read-only fingerprint of every table, used to prove an upgrade or a restore kept the data:
 * row count, id range, an order-independent hash of every row's content, totals of every
 * decimal column per tenant/branch/currency, and every column definition.
 */
final class DataFingerprint
{
    /** Tables written by the upgrade itself; excluded from comparisons. */
    public const IGNORE = ['sys_db_upgrade_steps', 'sys_db_upgrade_findings', 'migrations'];

    public function __construct(private readonly SchemaInspector $inspector) {}

    public function take(): array
    {
        $snap = $this->inspector->snapshot();
        $out = [];
        foreach ($snap['tables'] as $table => $t) {
            if (in_array($table, self::IGNORE, true)) {
                continue;
            }
            $cols = array_keys($t['columns']);
            $q = fn (string $c) => '`' . str_replace('`', '``', $c) . '`';
            // NULL and '' must hash differently, so each value is prefixed with its null flag.
            $row = 'CONCAT_WS(0x1F, ' . implode(', ', array_map(fn ($c) => "ISNULL({$q($c)}), {$q($c)}", $cols)) . ')';
            $hash = "BIT_XOR(CAST(CONV(SUBSTRING(MD5({$row}), 1, 16), 16, 10) AS UNSIGNED))";
            $hash2 = "BIT_XOR(CAST(CONV(SUBSTRING(MD5({$row}), 17, 16), 16, 10) AS UNSIGNED))";
            $idSel = isset($t['columns']['id']) ? ', MIN(`id`) AS min_id, MAX(`id`) AS max_id, SUM(CAST(`id` AS DECIMAL(65,0))) AS id_sum' : '';
            $r = (array) DB::selectOne("SELECT COUNT(*) AS n, {$hash} AS h1, {$hash2} AS h2{$idSel} FROM {$q($table)}");

            $groups = array_values(array_filter(['tenant_id', 'branch_id', 'currency'], fn ($g) => isset($t['columns'][$g])));
            $decimals = array_keys(array_filter($t['columns'], fn ($c) => $c['data_type'] === 'decimal'));
            $totals = [];
            if ($decimals !== []) {
                $gsel = $groups === [] ? "'all'" : 'CONCAT_WS(\'|\', ' . implode(', ', array_map(fn ($g) => "IFNULL({$q($g)}, 'NULL')", $groups)) . ')';
                $sums = implode(', ', array_map(fn ($c) => "CAST(SUM({$q($c)}) AS CHAR) AS {$q($c)}", $decimals));
                foreach (DB::select("SELECT {$gsel} AS g, {$sums} FROM {$q($table)} GROUP BY g ORDER BY g") as $s) {
                    $s = (array) $s;
                    $g = (string) array_shift($s);
                    $totals[$g] = array_map(fn ($v) => $v === null ? null : (string) $v, $s);
                }
            }
            $out[$table] = [
                'rows' => (int) $r['n'],
                'content_hash' => sprintf('%s-%s', (string) $r['h1'], (string) $r['h2']),
                'min_id' => isset($r['min_id']) ? (string) $r['min_id'] : null,
                'max_id' => isset($r['max_id']) ? (string) $r['max_id'] : null,
                'id_sum' => isset($r['id_sum']) ? (string) $r['id_sum'] : null,
                'group_by' => $groups,
                'decimal_totals' => $totals,
                'columns' => array_map(fn ($c) => $c['type'] . ($c['nullable'] ? ' NULL' : ' NOT NULL'), $t['columns']),
            ];
        }
        ksort($out);
        return $out;
    }

    /**
     * @param array<string,string> $allowedColumnChanges "table.column" => expected new definition
     * @return list<string> differences; empty means identical
     */
    public static function compare(array $before, array $after, array $allowedColumnChanges = []): array
    {
        $diff = [];
        foreach ($before as $table => $b) {
            $a = $after[$table] ?? null;
            if ($a === null) {
                $diff[] = "{$table}: missing after";
                continue;
            }
            foreach (['rows', 'content_hash', 'min_id', 'max_id', 'id_sum'] as $k) {
                if ($b[$k] !== $a[$k]) {
                    $diff[] = "{$table}: {$k} {$b[$k]} -> {$a[$k]}";
                }
            }
            if ($b['decimal_totals'] !== $a['decimal_totals']) {
                $diff[] = "{$table}: decimal totals by " . (implode('/', $b['group_by']) ?: 'all') . ' differ';
            }
            foreach ($b['columns'] as $col => $def) {
                $now = $a['columns'][$col] ?? 'missing';
                if ($now !== $def && ($allowedColumnChanges["{$table}.{$col}"] ?? null) !== $now) {
                    $diff[] = "{$table}.{$col}: {$def} -> {$now}";
                }
            }
        }
        foreach (array_diff_key($after, $before) as $table => $_) {
            $diff[] = "{$table}: new table";
        }
        return $diff;
    }
}
