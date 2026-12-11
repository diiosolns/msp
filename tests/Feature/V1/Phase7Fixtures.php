<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fixtures for Phase 7 savings tests (disposable msp_test database only). Builds on Phase 6: institution, staff,
 * fiscal year, cash method and till. Adds a Savings Officer, the savings GL accounts and mappings, and a product
 * whose terms the tests can check by hand: 7.3 % a year on the daily balance (100 000.0000 earns 20.0000 a day),
 * monthly capitalisation, minimum opening deposit 10 000, minimum balance 5 000, withdrawal fee 500.
 *
 * Every balance change goes through the screens: teller (Cashier) instruction, checker (Branch Manager) approval,
 * settlement evidence and confirmation, accounting maker (acc) and independent checker (acc2).
 */
trait Phase7Fixtures
{
    use Phase6Fixtures;

    protected function bootPhase7(): void
    {
        $this->bootPhase6();
        $this->u['saver'] = $this->staff($this->t, 'p7-saver', 'Savings Officer');
        foreach ([
            'savingsInterest' => ['6400', 'Interest expense on savings', 'expense', 'debit'],
            'savingsFees' => ['4140', 'Savings fee income', 'income', 'credit'],
        ] as $key => [$code, $name, $type, $normal]) {
            $this->gl[$key] = DB::table('acc_chart_of_accounts')->insertGetId(['tenant_id' => $this->t->id, 'account_code' => $code,
                'account_name' => $name, 'account_type' => $type, 'normal_balance' => $normal, 'currency_code' => 'TZS',
                'is_control_account' => false, 'allow_manual_posting' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([
            ['savings.withdrawal', 'savings', 'cash', ['credit' => 'channel']],
            ['savings.withdrawal.fee', 'savings', 'savingsFees', []],
            ['savings.interest', 'savingsInterest', 'savings', []],
        ] as [$event, $debit, $credit, $config]) {
            DB::table('acc_gl_mappings')->insert(['tenant_id' => $this->t->id, 'source_event' => $event, 'product_type' => null, 'product_id' => null,
                'debit_account_id' => $this->gl[$debit], 'credit_account_id' => $this->gl[$credit], 'configuration' => json_encode($config),
                'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    protected function savingsProduct(array $extra = []): int
    {
        return DB::table('savings_products')->insertGetId($extra + ['tenant_id' => $this->t->id, 'code' => 'SAV-' . Str::upper(Str::random(5)),
            'name' => 'Daily savings', 'product_type' => 'voluntary', 'currency_code' => 'TZS', 'min_opening_balance' => '10000.0000',
            'min_balance' => '5000.0000', 'annual_interest_rate' => '7.30000000', 'interest_calculation' => 'daily_balance',
            'interest_posting_frequency' => 'monthly', 'withdrawal_limit' => 0, 'withdrawal_fee' => '500.0000', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** Savings officer opens, branch manager approves. Returns the account id (status approved, awaiting opening deposit). */
    protected function approvedSavings(?int $product = null): int
    {
        $product ??= $this->savingsProduct();
        $client = $this->eligibleClient(['client_number' => 'S-' . Str::upper(Str::random(8))]);
        $this->as('saver')->post(route('savings.accounts.store'), ['branch_id' => $this->t->branch_id, 'client_id' => $client,
            'savings_product_id' => $product])->assertSessionHasNoErrors();
        $account = $this->lastId('savings_accounts');
        $this->assertSame('pending_approval', $this->savingsRow($account)->status);
        $this->as('manager')->post(route('savings.accounts.decide', $account), ['decision' => 'approved'])->assertSessionHasNoErrors();
        return $account;
    }

    /** Teller instruction, checker approval, settlement. Returns the savings transaction id. */
    protected function savingsMove(string $type, int $account, string $amount, string $reference, bool $closing = false): int
    {
        $route = $type === 'deposit' ? 'savings.deposits.store' : 'savings.withdrawals.store';
        $this->as('cashier')->post(route($route), ['savings_account_id' => $account, 'amount' => $amount, 'value_date' => now()->toDateString()]
            + ($closing ? ['closing' => 1] : []))->assertSessionHasNoErrors();
        $tx = $this->lastId('savings_transactions');
        $this->as('manager')->post(route('savings.transactions.approve', $tx))->assertSessionHasNoErrors();
        $this->settle('savings_' . $type, $tx, $amount, $reference, 'cashier');
        $this->assertSame('posted', DB::table('savings_transactions')->where('id', $tx)->value('status'));
        return $tx;
    }

    protected function savingsRow(int $account): object
    {
        return DB::table('savings_accounts')->where('id', $account)->first();
    }

    protected function assertSavingsReconciled(int $account): void
    {
        $this->as('manager');
        app(\App\Support\TenantContext::class)->set($this->t->id);
        $record = \App\Models\Savings\SavingsAccount::query()->findOrFail($account);
        $failed = array_values(array_filter(app(\App\Services\Savings\SavingsLedgerReconciliation::class)->check($record), fn ($c) => !$c['ok']));
        $this->assertSame([], $failed, 'savings reconciliation');
    }
}
