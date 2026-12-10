<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Support\Seeders\PermissionCatalogue;
use Illuminate\Support\Facades\DB;

/** Phase 1: an empty install on MariaDB migrates and seeds reference data without money. */
final class FreshInstallTest extends MariaDbTestCase
{
    public function test_all_release_migrations_run_on_the_production_driver(): void
    {
        $files = glob(database_path('migrations/*.php'));
        $this->assertCount(count($files), DB::table('migrations')->get());
    }

    public function test_every_table_of_an_empty_install_is_innodb(): void
    {
        $nonInnoDb = DB::table('information_schema.tables')
            ->where('table_schema', DB::getDatabaseName())->where('table_type', 'BASE TABLE')
            ->whereRaw('UPPER(engine) <> ?', ['INNODB'])->pluck('table_name')->all();
        $this->assertSame([], $nonInnoDb);
    }

    public function test_bootstrap_seeders_install_the_catalogue_and_no_financial_rows(): void
    {
        $this->seed(\Database\Seeders\MicrofinanceBootstrapSeeder::class);

        $this->assertSame(count(PermissionCatalogue::all()), DB::table('sys_permissions')->count());

        $financial = ['loan_accounts', 'loan_applications', 'loan_disbursements', 'loan_repayments', 'loan_schedules',
            'savings_accounts', 'savings_transactions', 'pay_transactions', 'acc_journal_entries', 'acc_journal_lines',
            'acc_cash_movements', 'sub_invoices', 'sub_payments', 'client_profiles'];
        foreach ($financial as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} must stay empty after reference seeding");
        }
    }
}
