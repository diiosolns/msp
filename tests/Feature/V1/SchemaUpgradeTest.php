<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Database\DataFingerprint;
use App\Services\Database\SchemaAudit;
use App\Services\Database\SchemaUpgrader;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 2: the checkpointed upgrade turns a production-shaped database (MyISAM, USING HASH
 * uniques, no foreign keys) into the release schema without changing a row, resumes after
 * interruptions, and leaves suspect rows in place with findings instead of enforcing on them.
 *
 * Uses its own disposable database (DDL commits implicitly, so RefreshDatabase cannot isolate it).
 */
final class SchemaUpgradeTest extends TestCase
{
    private const PHASE5_PAY_TX_INDEXES = ['pay_tx_settlement_key_unique', 'pay_tx_evidence_unique', 'pay_tx_settlement_status_index',
        'pay_tx_source_index', 'pay_tx_provider_ref_index', 'pay_tx_recon_population_index'];

    private const DB = 'msp_upgrade_test';
    private string $originalDb;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires the mysql driver against MariaDB (phpunit.mariadb.xml).');
        }
        $this->originalDb = (string) config('database.connections.mysql.database');
        DB::statement('DROP DATABASE IF EXISTS `' . self::DB . '`');
        DB::statement('CREATE DATABASE `' . self::DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        config(['database.connections.mysql.database' => self::DB]);
        DB::purge('mysql');
        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        if (isset($this->originalDb)) {
            config(['database.connections.mysql.database' => $this->originalDb]);
            DB::purge('mysql');
            DB::statement('DROP DATABASE IF EXISTS `' . self::DB . '`');
        }
        parent::tearDown();
    }

    public function test_fresh_install_has_release_schema_plus_v1_indexes(): void
    {
        $findings = app(SchemaAudit::class)->run(null, true);
        $this->assertSame([], array_values(array_filter($findings, fn ($f) => in_array($f['severity'], ['blocker', 'warning'], true))));
        $this->assertSame(count(SchemaAudit::releaseSchema()['foreign_keys']), $this->fkCount());
        foreach (SchemaUpgrader::EXTRA_INDEXES as [$table, $name]) {
            $this->assertTrue($this->hasIndex($table, $name), "{$table}.{$name}");
        }
    }

    public function test_production_shaped_database_upgrades_resumably_without_changing_data(): void
    {
        $tenant = $this->seedRows();
        $this->degradeToProductionShape(['loan_products', 'loan_accounts', 'pay_transactions', 'savings_transactions']);
        $this->assertSame('HASH', $this->indexType('loan_products', 'loan_products_tenant_id_code_unique'));
        $before = app(DataFingerprint::class)->take();

        // 1. Stopped before the 3rd step: two tables converted, nothing else touched.
        config(['v1_upgrade.fail_after_steps' => 2, 'v1_upgrade.fail_point' => 'before']);
        $this->assertThrows(fn () => app(SchemaUpgrader::class)->run(), RuntimeException::class, 'Injected interruption before');
        $this->assertSame(2, DB::table('sys_db_upgrade_steps')->where('status', 'completed')->count());
        $this->assertSame([], DataFingerprint::compare($before, app(DataFingerprint::class)->take()));

        // 2. "Killed" after a DDL statement committed but before its checkpoint.
        config(['v1_upgrade.fail_after_steps' => 1, 'v1_upgrade.fail_point' => 'after_apply']);
        $this->assertThrows(fn () => app(SchemaUpgrader::class)->run(), RuntimeException::class, 'Injected interruption after applying');
        $this->assertSame(1, DB::table('sys_db_upgrade_steps')->where('status', 'started')->count());

        // 3. Resume to completion, then a re-run is a no-op.
        config(['v1_upgrade.fail_after_steps' => null]);
        app(SchemaUpgrader::class)->run();
        $this->assertSame([], app(SchemaUpgrader::class)->run());
        $this->assertSame(0, DB::table('sys_db_upgrade_steps')->whereNotIn('status', ['completed', 'skipped'])->count());

        $this->assertSame([], $this->nonInnoDb());
        $this->assertSame('BTREE', $this->indexType('loan_products', 'loan_products_tenant_id_code_unique'));
        $this->assertSame(count(SchemaAudit::releaseSchema()['foreign_keys']), $this->fkCount());
        $this->assertSame([], DataFingerprint::compare($before, app(DataFingerprint::class)->take()));
        $this->assertSame(1, DB::table('loan_products')->where('tenant_id', $tenant)->count());

        // 4. The later Phase 5 migration is resumable: it re-adds its indexes on the upgraded tables.
        (require database_path('migrations/2026_12_14_000001_v1_settlement_and_reconciliation.php'))->up();
        foreach (self::PHASE5_PAY_TX_INDEXES as $name) {
            $this->assertTrue($this->hasIndex('pay_transactions', $name), $name);
        }
        // The only additions are the default roles it provisions for tenants without them (additive, Phase 3 provisioner).
        $diff = DataFingerprint::compare($before, app(DataFingerprint::class)->take());
        $this->assertSame([], array_values(array_filter($diff, fn ($d) => !preg_match('/^sys_role(s|_permissions): /', $d))));
        $this->assertContains('sys_roles: rows 0 -> 13', $diff);

        // 5. The Phase 6 migration is resumable on the same upgraded tables: it restores the loan indexes and only
        //    touches catalogue/role rows; customer rows are unchanged.
        (require database_path('migrations/2026_12_15_000001_v1_loan_lifecycle.php'))->up();
        (require database_path('migrations/2026_12_15_000001_v1_loan_lifecycle.php'))->up();
        $this->assertTrue($this->hasIndex('loan_disbursements', 'loan_disb_loan_unique'));
        $this->assertTrue($this->hasIndex('loan_penalties', 'loan_pen_schedule_rule_unique'));
        $diff = DataFingerprint::compare($before, app(DataFingerprint::class)->take());
        $this->assertSame([], array_values(array_filter($diff, fn ($d) => !preg_match('/^sys_(roles|role_permissions|permissions): /', $d))));

        // 6. The Phase 7 savings migration is resumable as well: its indexes stay, the release foreign-key index on
        //    savings_holds is not displaced, and again only catalogue/role rows change.
        (require database_path('migrations/2026_12_16_000001_v1_savings_lifecycle.php'))->up();
        (require database_path('migrations/2026_12_16_000001_v1_savings_lifecycle.php'))->up();
        foreach (['savings_transactions' => ['savings_tx_payment_unique', 'savings_tx_related_index'],
            'savings_holds' => ['savings_holds_account_status_index', 'savings_holds_tenant_id_savings_account_id_foreign'],
            'savings_interest_accruals' => ['sia_tenant_account_date_unique']] as $table => $names) {
            foreach ($names as $name) {
                $this->assertTrue($this->hasIndex($table, $name), "{$table}.{$name}");
            }
        }
        $diff = DataFingerprint::compare($before, app(DataFingerprint::class)->take());
        $this->assertSame([], array_values(array_filter($diff, fn ($d) => !preg_match('/^sys_(roles|role_permissions|permissions): /', $d))));
    }

    public function test_suspect_rows_are_reported_and_kept_and_constraints_wait_for_review(): void
    {
        $tenant = $this->seedRows();
        $this->degradeToProductionShape(['loan_products']);
        // An orphan (tenant 999999 does not exist) and two expenses sharing one number.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $orphanId = DB::table('loan_products')->insertGetId($this->product(999999, 'ORPHAN'));
        DB::table('acc_expenses')->insert([$this->expense($tenant, 'EXP-1'), $this->expense($tenant, 'EXP-1')]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $before = app(DataFingerprint::class)->take();

        $log = app(SchemaUpgrader::class)->run();

        $skipped = array_column(array_filter($log, fn ($l) => $l['status'] === 'skipped'), 'step');
        $this->assertContains('fk:loan_products_tenant_id_foreign', $skipped);
        $this->assertContains('index:acc_expenses.acc_expenses_tenant_expense_number_unique', $skipped);
        $orphan = DB::table('sys_db_upgrade_findings')->where('check_name', 'orphan_rows')->where('subject', 'loan_products_tenant_id_foreign')->first();
        $this->assertNotNull($orphan);
        $this->assertContains($orphanId, json_decode($orphan->sample_ids, true));
        $this->assertSame(1, DB::table('sys_db_upgrade_findings')->where('check_name', 'duplicate_unique_key')->where('table_name', 'acc_expenses')->count());
        $this->assertSame([], DataFingerprint::compare($before, app(DataFingerprint::class)->take()), 'no suspect row may be changed or deleted');
        $this->assertSame([], $this->nonInnoDb());

        // After the owner resolves the rows (here: a reviewed correction), a re-run enforces both.
        DB::table('loan_products')->where('id', $orphanId)->update(['tenant_id' => $tenant]);
        DB::table('acc_expenses')->where('expense_number', 'EXP-1')->orderByDesc('id')->limit(1)->update(['expense_number' => 'EXP-2']);
        $changed = DataFingerprint::compare($before, app(DataFingerprint::class)->take());
        $this->assertContains('loan_products: content_hash', array_map(fn ($d) => substr($d, 0, 27), $changed), 'fingerprint must detect edits');
        app(SchemaUpgrader::class)->run();
        $this->assertTrue($this->hasIndex('acc_expenses', 'acc_expenses_tenant_expense_number_unique'));
        $this->assertSame(1, DB::table('information_schema.referential_constraints')->where('constraint_schema', self::DB)
            ->where('constraint_name', 'loan_products_tenant_id_foreign')->count());
    }

    public function test_audit_flags_float_money_hash_indexes_and_ledger_drift(): void
    {
        $this->degradeToProductionShape(['loan_products']);
        DB::statement('ALTER TABLE loan_products MODIFY annual_interest_rate DOUBLE NOT NULL');
        $checks = array_count_values(array_column(app(SchemaAudit::class)->run(null, false), 'check'));
        $this->assertSame(1, $checks['engine'] ?? 0);
        $this->assertGreaterThanOrEqual(1, $checks['hash_index'] ?? 0);
        $this->assertGreaterThanOrEqual(1, $checks['inexact_money_column'] ?? 0);
        $this->assertSame(1, $checks['migration_ledger'] ?? 0);
    }

    private function seedRows(): int
    {
        $tenant = DB::table('tenant_institutions')->insertGetId([
            'uuid' => (string) Str::uuid(), 'code' => 'UPG', 'slug' => 'upg', 'legal_name' => 'Upgrade Test', 'institution_type' => 'microfinance',
            'email' => 'upg@example.test', 'country_code' => 'TZ', 'currency_code' => 'TZS', 'timezone' => 'Africa/Dar_es_Salaam',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('branch_offices')->insert(['tenant_id' => $tenant, 'code' => 'UPG-HQ', 'name' => 'HQ', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('loan_products')->insert($this->product($tenant, 'P1'));
        return $tenant;
    }

    private function product(int $tenant, string $code): array
    {
        return ['tenant_id' => $tenant, 'code' => $code, 'name' => "Product {$code}", 'currency_code' => 'TZS', 'min_principal' => '1000.0001',
            'max_principal' => '99999999.9999', 'term_unit' => 'month', 'interest_method' => 'flat', 'annual_interest_rate' => '0.18500001',
            'repayment_frequency' => 'monthly', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()];
    }

    private function expense(int $tenant, string $number): array
    {
        return ['tenant_id' => $tenant, 'branch_id' => 1, 'expense_number' => $number, 'category_id' => 1, 'description' => 'x',
            'expense_date' => '2026-12-01', 'amount' => '10.0001', 'currency_code' => 'TZS', 'tax_amount' => '0', 'status' => 'draft',
            'requested_by' => 1, 'created_at' => now(), 'updated_at' => now()];
    }

    /** Production shape: no foreign keys, V1 indexes and ledger absent, named tables MyISAM (long uniques become HASH). */
    private function degradeToProductionShape(array $myisam): void
    {
        foreach (DB::table('information_schema.referential_constraints')->where('constraint_schema', self::DB)->get(['table_name', 'constraint_name']) as $fk) {
            DB::statement("ALTER TABLE `{$fk->table_name}` DROP FOREIGN KEY `{$fk->constraint_name}`");
        }
        foreach (SchemaUpgrader::EXTRA_INDEXES as [$table, $name]) {
            if ($this->hasIndex($table, $name)) {
                DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
            }
        }
        DB::statement('DROP TABLE sys_db_upgrade_steps, sys_db_upgrade_findings');
        // Production predates the Phase 5 settlement indexes, which are only ever created on InnoDB
        // (the Phase 5 migration runs after this upgrade). MyISAM cannot hold the long non-unique ones.
        foreach (self::PHASE5_PAY_TX_INDEXES as $name) {
            if (in_array('pay_transactions', $myisam, true) && $this->hasIndex('pay_transactions', $name)) {
                DB::statement("ALTER TABLE `pay_transactions` DROP INDEX `{$name}`");
            }
        }
        foreach ($myisam as $table) {
            DB::statement("ALTER TABLE `{$table}` ENGINE=MyISAM");
        }
    }

    private function fkCount(): int
    {
        return DB::table('information_schema.referential_constraints')->where('constraint_schema', self::DB)->count();
    }

    private function nonInnoDb(): array
    {
        return DB::table('information_schema.tables')->where('table_schema', self::DB)->where('table_type', 'BASE TABLE')
            ->whereRaw('UPPER(engine) <> ?', ['INNODB'])->pluck('table_name')->all();
    }

    private function hasIndex(string $table, string $name): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', self::DB)->where('table_name', $table)->where('index_name', $name)->exists();
    }

    private function indexType(string $table, string $name): ?string
    {
        return DB::table('information_schema.statistics')->where('table_schema', self::DB)->where('table_name', $table)->where('index_name', $name)->value('index_type');
    }
}
