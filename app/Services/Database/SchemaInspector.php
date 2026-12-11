<?php

declare(strict_types=1);

namespace App\Services\Database;

use Illuminate\Support\Facades\DB;

/**
 * Reads the live schema of the current MySQL-family database from information_schema
 * in a stable, comparable shape (tables, columns, indexes, foreign keys).
 */
final class SchemaInspector
{
    /** @return array{tables: array<string, array>, foreign_keys: array<string, array>} */
    public function snapshot(): array
    {
        $db = DB::getDatabaseName();
        $tables = [];
        foreach (DB::select(
            "SELECT TABLE_NAME n, ENGINE e, TABLE_COLLATION c, ROW_FORMAT r FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME", [$db]) as $t) {
            $tables[$t->n] = ['engine' => $t->e, 'collation' => $t->c, 'row_format' => $t->r, 'columns' => [], 'indexes' => []];
        }
        foreach (DB::select(
            'SELECT TABLE_NAME t, COLUMN_NAME c, COLUMN_TYPE ty, DATA_TYPE dt, IS_NULLABLE n, COLUMN_DEFAULT d, EXTRA x,
                    CHARACTER_SET_NAME cs, COLLATION_NAME co, CHARACTER_MAXIMUM_LENGTH len, NUMERIC_PRECISION p, NUMERIC_SCALE s
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION', [$db]) as $c) {
            if (!isset($tables[$c->t])) {
                continue;
            }
            $tables[$c->t]['columns'][$c->c] = [
                'type' => $c->ty, 'data_type' => $c->dt, 'nullable' => $c->n === 'YES', 'default' => $c->d,
                'extra' => $c->x, 'charset' => $c->cs, 'collation' => $c->co,
                'length' => $c->len === null ? null : (int) $c->len,
                'precision' => $c->p === null ? null : (int) $c->p, 'scale' => $c->s === null ? null : (int) $c->s,
            ];
        }
        foreach (DB::select(
            'SELECT TABLE_NAME t, INDEX_NAME i, NON_UNIQUE nu, INDEX_TYPE it, COLUMN_NAME c, SUB_PART sp
             FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX', [$db]) as $i) {
            if (!isset($tables[$i->t])) {
                continue;
            }
            $tables[$i->t]['indexes'][$i->i] ??= ['unique' => (int) $i->nu === 0, 'type' => $i->it, 'columns' => [], 'sub_parts' => []];
            $tables[$i->t]['indexes'][$i->i]['columns'][] = $i->c;
            $tables[$i->t]['indexes'][$i->i]['sub_parts'][] = $i->sp === null ? null : (int) $i->sp;
        }
        $fks = [];
        foreach (DB::select(
            'SELECT k.TABLE_NAME t, k.CONSTRAINT_NAME n, k.COLUMN_NAME c, k.REFERENCED_TABLE_NAME rt, k.REFERENCED_COLUMN_NAME rc,
                    r.DELETE_RULE dr, r.UPDATE_RULE ur
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
             WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION', [$db]) as $f) {
            $fks[$f->n] ??= ['table' => $f->t, 'columns' => [], 'references' => $f->rt, 'referenced_columns' => [],
                'on_delete' => $f->dr, 'on_update' => $f->ur];
            $fks[$f->n]['columns'][] = $f->c;
            $fks[$f->n]['referenced_columns'][] = $f->rc;
        }
        ksort($fks);

        return ['tables' => $tables, 'foreign_keys' => $fks];
    }

    /** Signature used to match an index regardless of its name. */
    public static function indexSignature(array $index): string
    {
        return ($index['unique'] ? 'U:' : 'I:') . implode(',', $index['columns']);
    }

    /** Signature used to match a foreign key regardless of its name. */
    public static function foreignKeySignature(array $fk): string
    {
        return $fk['table'] . '(' . implode(',', $fk['columns']) . ')->' . $fk['references'] . '(' . implode(',', $fk['referenced_columns']) . ')';
    }

    /** Maximum bytes per character for a character set (utf8mb4 = 4). */
    public static function bytesPerChar(?string $charset): int
    {
        return match ($charset) {
            'utf8mb4' => 4, 'utf8', 'utf8mb3' => 3, 'ucs2', 'utf16' => 4, 'utf32' => 4, default => 1,
        };
    }

    /** Index key length in bytes as InnoDB computes it (approximate for numeric/temporal types). */
    public static function indexBytes(array $table, array $index): int
    {
        $bytes = 0;
        foreach ($index['columns'] as $pos => $name) {
            $col = $table['columns'][$name] ?? null;
            if ($col === null) {
                continue;
            }
            $sub = $index['sub_parts'][$pos] ?? null;
            $per = self::bytesPerChar($col['charset']);
            $bytes += match (true) {
                in_array($col['data_type'], ['varchar', 'char', 'varbinary', 'binary'], true) => ($sub ?? (int) $col['length']) * $per,
                in_array($col['data_type'], ['text', 'mediumtext', 'longtext', 'tinytext', 'blob', 'mediumblob', 'longblob', 'json'], true) => ($sub ?? 65535) * $per,
                in_array($col['data_type'], ['bigint', 'double', 'datetime'], true) => 8,
                in_array($col['data_type'], ['int', 'float', 'timestamp', 'date'], true) => in_array($col['data_type'], ['date'], true) ? 3 : 4,
                in_array($col['data_type'], ['smallint'], true) => 2,
                in_array($col['data_type'], ['tinyint', 'enum'], true) => 1,
                $col['data_type'] === 'decimal' => (int) ceil(((int) $col['precision']) / 2) + 1,
                default => 8,
            };
        }
        return $bytes;
    }
}
