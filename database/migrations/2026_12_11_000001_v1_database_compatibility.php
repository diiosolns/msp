<?php

declare(strict_types=1);

use App\Services\Database\SchemaUpgrader;
use App\Support\Database\MySqlFamily;
use Illuminate\Database\Migrations\Migration;

/*
 * V1 database compatibility (forward only, resumable).
 *
 * Existing installations: converts MyISAM tables to InnoDB (USING HASH uniques rebuilt as
 * BTREE), aligns report_exports.tenant_id, adds missing release/production indexes and the
 * release foreign keys whose data passes the audit. Fresh installations: adds the
 * production-only indexes and report_exports.tenant_id nullability.
 *
 * MariaDB commits each DDL statement on its own. Every operation is checkpointed in
 * sys_db_upgrade_steps; if this migration stops part way, run `php artisan migrate` again
 * and it resumes from the live schema. Run `php artisan v1:schema-audit` first and take a
 * backup (docs/V1_DATABASE_UPGRADE.md). No table rows are updated or deleted.
 */
return new class extends Migration {
    public $withinTransaction = false;

    public function up(): void
    {
        if (!MySqlFamily::is()) {
            return; // SQLite test runs: nothing to convert.
        }
        app(SchemaUpgrader::class)->run();
    }

    public function down(): void
    {
        // Intentionally irreversible: never downgrade to MyISAM or drop integrity constraints.
        // The ledger tables are kept for the audit trail.
    }
};
