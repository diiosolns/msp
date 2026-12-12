<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7B: builds the synthetic staging dataset used for the interface screenshots, network traces and browser
 * acceptance runs (tools/v1/ui/). Skipped unless V1_UI_STAGING=1. Everything is created through the screens in the
 * disposable database msp_ui_staging_test, which is committed and left in place for `php artisan serve`; drop it
 * afterwards. Synthetic institution and people only; staff log in with the fixture password of MariaDbTestCase.
 *
 *   V1_UI_STAGING=1 vendor/bin/pest -c phpunit.mariadb.xml --filter=UiStagingDatasetTest
 */
final class UiStagingDatasetTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    public const DB = 'msp_ui_staging_test';

    protected function refreshDatabase(): void
    {
        if (config('database.default') !== 'mysql' || getenv('V1_UI_STAGING') !== '1') {
            $this->markTestSkipped('Builds the Phase 7B staging dataset only when V1_UI_STAGING=1 (MariaDB).');
        }
        DB::statement('DROP DATABASE IF EXISTS ' . self::DB);
        DB::statement('CREATE DATABASE ' . self::DB . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        config(['database.connections.mysql.database' => self::DB]);
        DB::purge('mysql');
        DB::reconnect('mysql');
        $this->assertSame(self::DB, DB::selectOne('select database() as db')->db);
        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_build_staging_dataset(): void
    {
        $this->bootPhase7();

        // Lending: one active loan with a settled receipt, one approved application awaiting disbursement.
        [, $loan] = $this->approvedLoan('300000', 3);
        $this->disburse($loan);
        $this->travelTo6('2026-03-05 10:00:00');
        $this->receipt($loan, '110000.0000', 'RCPT-STG-1');
        $this->approvedLoan('500000', 6);

        // Savings: active account with deposit, withdrawal (fee), a hold; one account awaiting approval.
        $this->travelTo6('2026-02-02 09:00:00');
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '250000.0000', 'SDEP-STG-1');
        $this->savingsMove('withdrawal', $account, '40000.0000', 'SWDR-STG-1');
        $this->as('saver')->post(route('savings.holds.store'), ['savings_account_id' => $account, 'amount' => '15000', 'reason' => 'Loan guarantee',
            'expires_at' => '2027-06-30 00:00'])->assertSessionHasNoErrors();
        $pending = $this->eligibleClient(['client_number' => 'S-PENDING']);
        $this->as('saver')->post(route('savings.accounts.store'), ['branch_id' => $this->t->branch_id, 'client_id' => $pending,
            'savings_product_id' => DB::table('savings_products')->where('tenant_id', $this->t->id)->value('id')])->assertSessionHasNoErrors();

        // Provider reconciliation with one matched line and one internal-only exception.
        $this->completedPayment('100.0000', 'TP-100', '2026-02-01 08:00:00');
        $this->completedPayment('50.0000', 'TP-050', '2026-02-01 09:00:00');
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-100', 'time' => '2026-02-01 11:00:00', 'gross' => '100.0000']]))->assertSessionHasNoErrors();
        // Phase 8: one more settled receipt on 3 February, left unreconciled for the browser preparer/checker run
        // (tools/v1/ui/reconciliation_acceptance.mjs prepares, submits and approves it through the screens).
        $this->completedPayment('200.0000', 'TP-200', '2026-02-03 08:00:00');

        // Bank reconciliation with a deposit matched and a cheque outstanding.
        $this->postJournal('2026-01-20', [['bank', '1000.0000', '0'], ['capital', '0', '1000.0000']], 'CAP-OPEN');
        $this->postJournal('2026-02-05', [['bank', '200.0000', '0'], ['capital', '0', '200.0000']], 'DEP-200');
        $this->postJournal('2026-02-20', [['office', '100.0000', '0'], ['bank', '0', '100.0000']], 'CHQ-100');
        $this->as('acc')->post(route('accounting.bank-reconciliations.store'), [
            'bank_account_id' => $this->bankAccount, 'period_start' => '2026-02-01', 'period_end' => '2026-02-28',
            'statement_opening' => '1000.0000', 'statement_closing' => '1200.0000', 'source_evidence' => 'February statement (staging)',
            'statement_lines' => "date,description,reference,debit,credit,type\n2026-02-06,Cash deposit,DEP-200,,200.0000,transaction\n",
        ])->assertSessionHasNoErrors();

        // Refund maker/checker as in SettlementHandoffTest: the accountant requests in the branch, the owner decides.
        $this->allow($this->u['acc'], 'payments.refunds.create', $this->t->branch_id);
        $this->user('platform-admin', true);
        $this->assertGreaterThan(0, DB::table('pay_reconciliations')->count());
        $this->assertGreaterThan(0, DB::table('acc_bank_reconciliations')->count());
        fwrite(STDERR, json_encode(['tenant' => $this->t->id, 'loan' => $loan, 'savings' => $account,
            'client' => (int) DB::table('loan_accounts')->where('id', $loan)->value('client_id'),
            'provider_reconciliation' => (int) DB::table('pay_reconciliations')->max('id'),
            'bank_reconciliation' => (int) DB::table('acc_bank_reconciliations')->max('id')]) . PHP_EOL);
    }
}
