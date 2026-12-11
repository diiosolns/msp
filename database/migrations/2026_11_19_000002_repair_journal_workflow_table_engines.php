<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!\App\Support\Database\MySqlFamily::is()) {
            return;
        }

        // Existing installs may have created these tables using the server's
        // default engine. Altering the engine is DDL: take a backup and run
        // during a maintenance window when posting is stopped.
        foreach (['acc_journal_events', 'acc_journal_settings'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $record = DB::selectOne(
                'SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            );

            if ($record && strtoupper((string) $record->engine) !== 'INNODB') {
                // The table name is from the fixed allowlist above, not input.
                DB::statement('ALTER TABLE `'.$table.'` ENGINE=InnoDB');
            }
        }
    }

    public function down(): void
    {
        // Intentionally do not revert tables to a nontransactional engine.
    }
};
