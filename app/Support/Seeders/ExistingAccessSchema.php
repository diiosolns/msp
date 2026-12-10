<?php

declare(strict_types=1);

namespace App\Support\Seeders;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Inspects existing tables only; never creates or modifies schema. */
final class ExistingAccessSchema
{
    public static function check(array $tables): void
    {
        foreach ($tables as $table => $columns) {
            if (!Schema::hasTable($table)) {
                throw new RuntimeException("Missing existing table: {$table}. No new tables are created by this package.");
            }
            foreach ($columns as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    throw new RuntimeException("Missing required column: {$table}.{$column}.");
                }
            }
            if (in_array('id', $columns, true) && !in_array($table, ['tenant_institutions', 'sys_user_roles', 'sys_user_permissions'], true)) {
                self::requireAutoIncrement($table);
            }
        }
    }

    private static function requireAutoIncrement(string $table): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('The schema preflight is written for MySQL/MariaDB.');
        }
        $column = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', 'id')
            ->value('EXTRA');
        if (!str_contains(strtolower((string) $column), 'auto_increment')) {
            throw new RuntimeException("{$table}.id lacks AUTO_INCREMENT. See database/sql/EXISTING_TABLES_PREFLIGHT.sql; no new table is necessary.");
        }
    }

    public static function assertNoDuplicates(string $table, array $columns): void
    {
        $query = DB::table($table)->select($columns)->groupBy($columns)->havingRaw('COUNT(*) > 1');
        if ($query->exists()) {
            throw new RuntimeException("Duplicate natural keys exist in {$table} (" . implode(', ', $columns) . "). Resolve them before seeding.");
        }
    }
}
