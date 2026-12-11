<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 7 savings lifecycle on MariaDB, through the screens: opening, approval and activation by the opening deposit;
 * deposits and withdrawals through teller, checker and an independent settlement; holds with expiry and release;
 * minimum balance and withdrawal fee; daily interest accrual (same-day duplicates refused) and capitalisation through
 * the accounting maker/checker; reversal by compensating journal; closing. Every test ends with the per-account
 * reconciliation (ledger = posted transactions = GL, available = ledger - holds, accrued = unposted accruals).
 */
final class SavingsLifecycleTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase7();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_opening_approval_activation_four_decimals_and_duplicate_settlement(): void
    {
        $product = $this->savingsProduct();
        $client = $this->eligibleClient(['client_number' => 'S-OPEN']);
        $this->as('saver')->post(route('savings.accounts.store'), ['branch_id' => $this->t->branch_id, 'client_id' => $client,
            'savings_product_id' => $product])->assertSessionHasNoErrors();
        $account = $this->lastId('savings_accounts');
        $this->assertSame('pending_approval', $this->savingsRow($account)->status);
        // Nothing can be deposited before approval; the teller cannot approve; the opener cannot approve.
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $account, 'amount' => '20000', 'value_date' => now()->toDateString()])->assertStatus(422);
        $this->as('cashier')->post(route('savings.accounts.decide', $account), ['decision' => 'approved'])->assertForbidden();
        $this->allow($this->u['saver'], 'savings.accounts.approve');
        $this->as('saver')->post(route('savings.accounts.decide', $account), ['decision' => 'approved'])->assertForbidden();
        $this->as('manager')->get(route('savings.accounts.show', $account))->assertOk()->assertSee('Approve opening');
        $this->as('manager')->post(route('savings.accounts.decide', $account), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->savingsRow($account)->status, 'awaiting the opening deposit');

        // Opening deposit: at least the minimum, four decimals at most.
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $account, 'amount' => '9999.9999', 'value_date' => now()->toDateString()])->assertSessionHasErrors('amount');
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $account, 'amount' => '25000.12345', 'value_date' => now()->toDateString()])->assertSessionHasErrors('amount');
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $account, 'amount' => '25000.1234', 'value_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $deposit = $this->lastId('savings_transactions');
        $this->assertSame('opening', DB::table('savings_transactions')->where('id', $deposit)->value('purpose'));
        // The teller cannot approve their own instruction; the checker can.
        $this->allow($this->u['cashier'], 'savings.transactions.approve');
        $this->as('cashier')->post(route('savings.transactions.approve', $deposit))->assertStatus(422);
        $this->as('manager')->post(route('savings.transactions.approve', $deposit))->assertSessionHasNoErrors();

        // Settlement: one per record, completed once however often it is retried.
        $open = fn () => $this->as('cashier')->post(route('payments.settlements.store'), ['source_type' => 'savings_deposit', 'source_id' => $deposit,
            'method_id' => $this->cashMethod, 'cashbox_id' => $this->cashbox]);
        $open()->assertSessionHasNoErrors();
        $open();
        $this->assertSame(1, DB::table('pay_transactions')->where('source_type', 'savings_deposit')->where('source_id', $deposit)->count(), 'one settlement per deposit');
        $p = DB::table('pay_transactions')->where('settlement_key', 'savings_deposit:' . $deposit)->first();
        $this->as('cashier')->post(route('payments.settlements.evidence', $p->id), ['reference' => 'DEP-1'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->savingsRow($account)->status, 'evidence does not credit or activate');
        $this->as('manager')->post(route('payments.settlements.confirm', $p->id), ['reference' => 'DEP-1', 'amount' => '25000.1234'])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('payments.settlements.journal', $p->id), ['posting_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('0.0000', $this->savingsRow($account)->ledger_balance, 'nothing moves before the checker posts');
        $this->approveAndPost((int) DB::table('pay_transactions')->where('id', $p->id)->value('journal_entry_id'));
        $this->assertSame('journal_posted', DB::table('pay_transactions')->where('id', $p->id)->value('settlement_status'), 'the accounting checker may not post savings');
        $this->as('cashier')->post(route('payments.settlements.complete', $p->id))->assertSessionHasNoErrors();
        $this->as('cashier')->post(route('payments.settlements.complete', $p->id))->assertSessionHasNoErrors();
        $row = $this->savingsRow($account);
        $this->assertSame(['active', '25000.1234', '25000.1234'], [$row->status, $row->ledger_balance, $row->available_balance]);
        $this->assertNotNull($row->activated_at);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'savings.account.activated')->where('entity_id', $account)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'savings.transaction.posted')->where('entity_id', $deposit)->count());
        $this->assertSame('-25000.1234', $this->glNet('savings'));
        // The completed settlement's evidence cannot post another record.
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $account, 'amount' => '25000.1234', 'value_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $second = $this->lastId('savings_transactions');
        $this->as('manager')->post(route('savings.transactions.approve', $second))->assertSessionHasNoErrors();
        $this->as('cashier');
        app(\App\Support\TenantContext::class)->set($this->t->id);
        $this->assertThrows(fn () => app(\App\Services\Savings\SavingsTransactionService::class)->postConfirmed($second, (int) $p->id, (int) DB::table('pay_transactions')->where('id', $p->id)->value('journal_entry_id')),
            \Illuminate\Validation\ValidationException::class);
        $this->assertSame('approved', DB::table('savings_transactions')->where('id', $second)->value('status'));
        $this->assertSavingsReconciled($account);

        // Teller and checker screens.
        foreach (['cashier', 'manager'] as $who) {
            foreach ([route('savings.accounts.show', $account), route('savings.transactions.show', $deposit), route('savings.transactions.index'),
                route('payments.settlements.show', $p->id)] as $url) {
                $this->as($who)->get($url)->assertOk();
            }
        }
        $this->as('cashier')->get(route('savings.deposits.create', ['account_id' => $account]))->assertOk();
        $this->as('cashier')->get(route('savings.withdrawals.create', ['account_id' => $account]))->assertOk();
        $this->as('cashier')->get(route('savings.transactions.show', $second))->assertOk()->assertSee('Open settlement');
        $this->as('manager')->get(route('savings.transactions.show', $second))->assertOk()->assertDontSee('Open settlement');
        $this->as('manager')->get(route('savings.accounts.show', $account))->assertOk()->assertSee('Agrees')->assertDontSee('Differs');
    }

    public function test_withdrawals_respect_holds_expiry_release_minimum_balance_and_fee(): void
    {
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '100000.0000', 'DEP-W');

        // Hold 30 000 until tomorrow 09:00: withdrawable = 100 000 - 30 000 - 5 000 minimum = 65 000 including the 500 fee.
        $this->as('saver')->post(route('savings.holds.store'), ['savings_account_id' => $account, 'amount' => '30000', 'reason' => 'Court order 12/2026',
            'expires_at' => now()->addDay()->setTime(9, 0)->format('Y-m-d H:i:s')])->assertSessionHasNoErrors();
        $hold = $this->lastId('savings_holds');
        $this->assertSame('70000.0000', $this->savingsRow($account)->available_balance);
        $withdraw = fn (string $amount) => $this->as('cashier')->post(route('savings.withdrawals.store'), ['savings_account_id' => $account, 'amount' => $amount, 'value_date' => now()->toDateString()]);
        $withdraw('64500.0001')->assertSessionHasErrors('amount');
        $withdraw('64500.0000')->assertSessionHasNoErrors();
        $pending = $this->lastId('savings_transactions');
        $this->assertSame('500.0000', DB::table('savings_transactions')->where('id', $pending)->value('fee_amount'));
        $withdraw('0.0001')->assertSessionHasErrors('amount'); // the pending withdrawal and its fee are committed
        $this->as('manager')->post(route('savings.transactions.cancel', $pending))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('cancelled', DB::table('savings_transactions')->where('id', $pending)->value('status'));

        // Settled withdrawal with its fee in one journal.
        $w = $this->savingsMove('withdrawal', $account, '20000.0000', 'WD-1');
        $journal = (int) DB::table('savings_transactions')->where('id', $w)->value('journal_entry_id');
        $lines = DB::table('acc_journal_lines')->where('journal_entry_id', $journal)->get()->map(fn ($l) => [(int) $l->account_id, $l->debit, $l->credit])->all();
        $this->assertEqualsCanonicalizing([[$this->gl['savings'], '20500.0000', '0.0000'], [$this->gl['cash'], '0.0000', '20000.0000'],
            [$this->gl['savingsFees'], '0.0000', '500.0000']], $lines);
        $fee = DB::table('savings_transactions')->where('related_transaction_id', $w)->where('transaction_type', 'fee')->first();
        $this->assertSame(['posted', '500.0000', '79500.0000'], [$fee->status, $fee->amount, $fee->balance_after]);
        $row = $this->savingsRow($account);
        $this->assertSame(['79500.0000', '49500.0000'], [$row->ledger_balance, $row->available_balance]);
        $this->assertSame('-79500.0000', $this->glNet('savings'));
        $this->assertSame('-500.0000', $this->glNet('savingsFees'));
        $this->assertSavingsReconciled($account);

        // The hold placer cannot release; the checker releases with a note.
        $this->allow($this->u['saver'], 'savings.holds.release');
        $this->as('saver')->post(route('savings.holds.release', $hold), ['note' => 'self'])->assertForbidden();
        $this->as('manager')->post(route('savings.holds.release', $hold), ['note' => 'Order lifted'])->assertSessionHasNoErrors();
        $this->as('manager')->post(route('savings.holds.release', $hold))->assertStatus(422);
        $this->assertSame('79500.0000', $this->savingsRow($account)->available_balance);

        // A hold that expires stops restricting funds at the next use of the account.
        $this->as('saver')->post(route('savings.holds.store'), ['savings_account_id' => $account, 'amount' => '70000', 'reason' => 'Loan guarantee',
            'expires_at' => now()->addHour()->format('Y-m-d H:i:s')])->assertSessionHasNoErrors();
        $expiring = $this->lastId('savings_holds');
        $withdraw('5000')->assertSessionHasErrors('amount');
        $this->travelTo6(now()->addHours(2)->format('Y-m-d H:i:s'));
        $this->as('manager')->get(route('savings.accounts.show', $account))->assertOk();
        // Minimum balance: 79 500 - 5 000 - 500 fee = 74 000 is the most that can leave.
        $withdraw('74000.0001')->assertSessionHasErrors('amount');
        $withdraw('74000.0000')->assertSessionHasNoErrors();
        $this->assertSame('expired', DB::table('savings_holds')->where('id', $expiring)->value('status'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'savings.hold.expired')->where('entity_id', $expiring)->count());
        $big = $this->lastId('savings_transactions');
        $this->as('manager')->post(route('savings.transactions.approve', $big))->assertSessionHasNoErrors();
        $this->settle('savings_withdrawal', $big, '74000.0000', 'WD-2', 'cashier');
        $this->assertSame(['5000.0000', '5000.0000'], [$this->savingsRow($account)->ledger_balance, $this->savingsRow($account)->available_balance]);
        $this->assertSavingsReconciled($account);
        foreach ([route('savings.holds.show', $hold), route('savings.holds.index')] as $url) {
            $this->as('manager')->get($url)->assertOk();
        }
        $this->as('saver')->get(route('savings.holds.create', ['account_id' => $account]))->assertOk();
    }

    public function test_daily_interest_is_accrued_once_capitalised_by_checker_and_reversible(): void
    {
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '100000.0000', 'DEP-I');
        $this->travelTo6('2026-03-03 10:00:00');

        // 2 February - 2 March: 29 days x 20.0000.
        $this->as('acc')->post(route('savings.interest.accrue'), ['account_id' => $account, 'through_date' => '2026-03-02'])->assertSessionHasNoErrors();
        $this->assertSame(29, DB::table('savings_interest_accruals')->where('savings_account_id', $account)->count());
        $this->assertSame('580.0000', $this->savingsRow($account)->accrued_interest);
        // Same day again, by account and by the all-accounts run: nothing new.
        $this->as('acc')->post(route('savings.interest.accrue'), ['account_id' => $account, 'through_date' => '2026-03-02'])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('savings.interest.accrue'), ['through_date' => '2026-03-02'])->assertSessionHasNoErrors();
        $this->assertSame(29, DB::table('savings_interest_accruals')->where('savings_account_id', $account)->count());
        $this->assertSame('580.0000', $this->savingsRow($account)->accrued_interest);
        try {
            DB::table('savings_interest_accruals')->insert(['tenant_id' => $this->t->id, 'savings_account_id' => $account, 'accrual_date' => '2026-03-02',
                'opening_balance' => '100000', 'interest_amount' => '20', 'annual_rate' => '7.3', 'posted' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->fail('A second accrual for the same day was accepted by the database.');
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
        }
        $this->as('acc')->post(route('savings.interest.accrue'), ['account_id' => $account, 'through_date' => '2026-03-04'])->assertSessionHasErrors('through_date');
        $this->assertSame(0, DB::table('acc_journal_entries')->where('source_module', 'savings')->count(), 'accrual posts no journal');

        // Capitalisation on 3 March (monthly): February's 27 days = 540.0000; March stays accrued.
        $this->as('saver')->post(route('savings.interest.capitalise', $account), ['posting_date' => '2026-03-03'])->assertForbidden();
        $this->as('acc')->post(route('savings.interest.capitalise', $account), ['posting_date' => '2026-03-03'])->assertSessionHasNoErrors();
        $credit = (int) DB::table('savings_transactions')->where('savings_account_id', $account)->where('transaction_type', 'interest_credit')->value('id');
        $journal = (int) DB::table('acc_journal_entries')->where('source_module', 'savings')->where('source_id', $credit)->value('id');
        $this->as('acc')->post(route('savings.interest.capitalise', $account), ['posting_date' => '2026-03-03'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('acc_journal_entries')->where('source_module', 'savings')->count(), 'retry returns the same draft');
        $this->assertSame('100000.0000', $this->savingsRow($account)->ledger_balance, 'nothing moves before the checker posts');
        $this->approveAndPost($journal);
        $row = $this->savingsRow($account);
        $this->assertSame(['100540.0000', '100540.0000', '40.0000'], [$row->ledger_balance, $row->available_balance, $row->accrued_interest]);
        $this->assertSame(27, DB::table('savings_interest_accruals')->where('savings_account_id', $account)->where('posted', 1)->where('journal_entry_id', $journal)->count());
        $this->assertSame(['540.0000', '-100540.0000'], [$this->glNet('savingsInterest'), $this->glNet('savings')]);
        $this->as('acc')->post(route('savings.interest.capitalise', $account), ['posting_date' => '2026-03-03'])->assertSessionHasErrors('interest');
        $this->assertSavingsReconciled($account);

        // Reversal of the interest credit: maker drafts, independent checker posts; accruals become unposted again.
        $this->as('acc')->post(route('savings.transactions.reverse', $credit), ['reason' => 'Rate entered wrongly for February.'])->assertSessionHasNoErrors();
        $draft = (int) DB::table('acc_journal_entries')->where('source_type', 'reversal_draft')->where('source_id', $journal)->value('id');
        $this->assertSame('posted', DB::table('savings_transactions')->where('id', $credit)->value('status'));
        $this->as('acc')->post(route('savings.transactions.reverse', $credit), ['reason' => 'Rate entered wrongly for February.'])->assertSessionHasErrors('reason');
        $this->approveAndPost($draft);
        $row = $this->savingsRow($account);
        $this->assertSame(['reversed', '100000.0000', '580.0000'], [DB::table('savings_transactions')->where('id', $credit)->value('status'), $row->ledger_balance, $row->accrued_interest]);
        $this->assertSame(0, DB::table('savings_interest_accruals')->where('savings_account_id', $account)->where('posted', 1)->count());
        $this->assertSame(['0.0000', '-100000.0000'], [$this->glNet('savingsInterest'), $this->glNet('savings')]);
        $this->assertSavingsReconciled($account);

        // Deposit reversal: refused once the money is gone, applied once otherwise.
        $deposit = $this->savingsMove('deposit', $account, '0.0001', 'DEP-TINY');
        $this->as('acc')->post(route('savings.transactions.reverse', $deposit), ['reason' => 'Duplicate cash entry at the till.'])->assertSessionHasNoErrors();
        $this->approveAndPost((int) DB::table('acc_journal_entries')->where('source_type', 'reversal_draft')
            ->where('source_id', DB::table('savings_transactions')->where('id', $deposit)->value('journal_entry_id'))->value('id'));
        $this->assertSame(['reversed', '100000.0000'], [DB::table('savings_transactions')->where('id', $deposit)->value('status'), $this->savingsRow($account)->ledger_balance]);
        $this->assertSame(1, DB::table('savings_transactions')->where('related_transaction_id', $deposit)->where('transaction_type', 'reversal')->count());
        $this->assertSavingsReconciled($account);
        $this->as('manager')->get(route('savings.interest.index'))->assertOk();
        $this->as('acc')->get(route('savings.transactions.show', $credit))->assertOk();
    }

    public function test_closing_capitalises_pays_out_and_closes_once(): void
    {
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '33333.3333', 'DEP-C');
        $this->travelTo6('2026-02-12 10:00:00');
        // 2-11 February: 10 days on 33 333.3333 at 7.3 % / 365 = 6.66666666 -> 6.6667 a day.
        $this->as('acc')->post(route('savings.interest.accrue'), ['account_id' => $account, 'through_date' => '2026-02-11'])->assertSessionHasNoErrors();
        $this->assertSame('66.6670', $this->savingsRow($account)->accrued_interest);
        // A closing withdrawal needs interest capitalised first and must take everything.
        $this->as('cashier')->post(route('savings.withdrawals.store'), ['savings_account_id' => $account, 'amount' => '32833.3333', 'value_date' => now()->toDateString(), 'closing' => 1])
            ->assertSessionHasErrors('amount');
        $this->as('acc')->post(route('savings.interest.capitalise', $account), ['posting_date' => '2026-02-12'])->assertSessionHasErrors('interest');
        $this->as('acc')->post(route('savings.interest.capitalise', $account), ['posting_date' => '2026-02-12', 'closing' => 1])->assertSessionHasNoErrors();
        $this->approveAndPost((int) DB::table('acc_journal_entries')->where('source_module', 'savings')->value('id'));
        $this->assertSame(['33400.0003', '0.0000'], [$this->savingsRow($account)->ledger_balance, $this->savingsRow($account)->accrued_interest]);
        $this->as('cashier')->post(route('savings.withdrawals.store'), ['savings_account_id' => $account, 'amount' => '32900.0002', 'value_date' => now()->toDateString(), 'closing' => 1])
            ->assertSessionHasErrors('amount');
        $tx = $this->savingsMove('withdrawal', $account, '32900.0003', 'WD-CLOSE', true);
        $row = $this->savingsRow($account);
        $this->assertSame(['closed', '0.0000', '0.0000', '0.0000'], [$row->status, $row->ledger_balance, $row->available_balance, $row->accrued_interest]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'savings.account.closed')->where('entity_id', $account)->count());
        $this->assertSame('closing', DB::table('savings_transactions')->where('id', $tx)->value('purpose'));
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $account, 'amount' => '1', 'value_date' => now()->toDateString()])->assertStatus(422);
        $this->as('acc')->post(route('savings.transactions.reverse', $tx), ['reason' => 'Attempt after closure.'])->assertStatus(422);
        $this->assertSame('0.0000', $this->glNet('savings'));
        $this->assertSavingsReconciled($account);

        // close() for a zero-balance approved account that never received money.
        $empty = $this->approvedSavings();
        $this->as('manager')->post(route('savings.accounts.close', $empty))->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->savingsRow($empty)->status);
    }

    public function test_legacy_balances_not_backed_by_posted_transactions_are_refused_until_reconciled(): void
    {
        // Shaped like the production export (tenants 1-3): a pre-V1 'credit' row in status 'active' and stored balances
        // with no V1 posting behind them. V1 reports it and refuses to move money; it rewrites nothing.
        $product = $this->savingsProduct();
        $client = $this->eligibleClient(['client_number' => 'S-LEGACY']);
        $account = DB::table('savings_accounts')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'uuid' => (string) Str::uuid(),
            'account_number' => 'SAVING-LEGACY', 'client_id' => $client, 'savings_product_id' => $product, 'currency_code' => 'TZS',
            'ledger_balance' => '100000.0000', 'available_balance' => '100000.0000', 'accrued_interest' => '100000.0000', 'status' => 'active',
            'opened_at' => now()->subMonth(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('savings_transactions')->insert(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'savings_account_id' => $account,
            'transaction_number' => 'SAVING-LEGACY-1', 'transaction_type' => 'credit', 'amount' => '100000.0000', 'balance_after' => '100000.0000',
            'value_date' => now()->subMonth()->toDateString(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $before = [(array) $this->savingsRow($account), DB::table('savings_transactions')->count(), DB::table('savings_holds')->count()];

        $this->as('cashier')->post(route('savings.withdrawals.store'), ['savings_account_id' => $account, 'amount' => '1000', 'value_date' => now()->toDateString()])
            ->assertSessionHasErrors('savings_account_id');
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $account, 'amount' => '1000', 'value_date' => now()->toDateString()])
            ->assertSessionHasErrors('savings_account_id');
        $this->as('saver')->post(route('savings.holds.store'), ['savings_account_id' => $account, 'amount' => '1000', 'reason' => 'Court order'])
            ->assertSessionHasErrors('savings_account_id');
        $this->as('acc')->post(route('savings.interest.accrue'), ['account_id' => $account, 'through_date' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('through_date');
        $this->as('acc')->post(route('savings.interest.accrue'), ['through_date' => now()->subDay()->toDateString()])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('savings.interest.capitalise', $account), ['posting_date' => now()->toDateString()])->assertSessionHasErrors('posting_date');
        $this->as('manager')->post(route('savings.accounts.close', $account))->assertSessionHasErrors();
        $this->assertSame($before, [(array) $this->savingsRow($account), DB::table('savings_transactions')->count(), DB::table('savings_holds')->count()]);
        $this->assertSame(0, DB::table('savings_interest_accruals')->where('savings_account_id', $account)->count());

        $this->as('manager')->get(route('savings.accounts.show', $account))->assertOk()->assertSee('Legacy transactions')->assertSee('predate V1');
    }

    public function test_product_terms_v1_cannot_apply_are_refused_not_guessed(): void
    {
        $legacy = $this->savingsProduct(['interest_calculation' => 'SAV', 'interest_posting_frequency' => '12']);
        $client = $this->eligibleClient(['client_number' => 'S-LEG']);
        $this->as('saver')->post(route('savings.accounts.store'), ['branch_id' => $this->t->branch_id, 'client_id' => $client,
            'savings_product_id' => $legacy])->assertSessionHasErrors('interest');
        $this->allow($this->u['manager'], 'savings.products.update');
        $this->as('manager')->put(route('savings.products.update', $legacy), ['code' => 'SAV-LEG', 'name' => 'Legacy', 'product_type' => 'voluntary',
            'currency_code' => 'TZS', 'min_opening_balance' => '10000', 'min_balance' => '5000', 'annual_interest_rate' => '1',
            'interest_calculation' => 'compound_magic', 'interest_posting_frequency' => '12', 'withdrawal_limit' => 0, 'withdrawal_fee' => '0', 'status' => 'active'])
            ->assertSessionHasErrors('interest_calculation');
        $this->as('manager')->put(route('savings.products.update', $legacy), ['code' => 'SAV-LEG', 'name' => 'Legacy', 'product_type' => 'voluntary',
            'currency_code' => 'TZS', 'min_opening_balance' => '10000', 'min_balance' => '5000', 'annual_interest_rate' => '1',
            'interest_calculation' => 'daily_balance', 'interest_posting_frequency' => '12', 'withdrawal_limit' => 0, 'withdrawal_fee' => '0', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->as('saver')->post(route('savings.accounts.store'), ['branch_id' => $this->t->branch_id, 'client_id' => $client,
            'savings_product_id' => $legacy])->assertSessionHasNoErrors();
        $this->assertSame('daily_balance', DB::table('savings_products')->where('id', $legacy)->value('interest_calculation'));
    }
}
