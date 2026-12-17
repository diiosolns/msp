<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Decision D-44 (with D-7, D-33): pre-V1 journals and unbacked balances are brought into V1 only through opening
 * journals that a maker drafts and a different user posts. No pre-V1 row is changed, nothing is posted automatically.
 */
final class LegacyLedgerTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    private int $loan;
    private int $savings;
    private int $legacyJournal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase7();
        $this->gl['opening'] = DB::table('acc_chart_of_accounts')->insertGetId(['tenant_id' => $this->t->id, 'account_code' => '3900',
            'account_name' => 'Opening balances (pre-V1)', 'account_type' => 'equity', 'normal_balance' => 'credit', 'currency_code' => 'TZS',
            'is_control_account' => false, 'allow_manual_posting' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        // Pre-V1 rows shaped like production tenants 1-3: an `active` loan with no journal, a savings account whose
        // balance rests on a `credit`/`active` row, and an `active` journal with one line carrying both sides.
        $client = $this->eligibleClient(['client_number' => 'L-' . Str::upper(Str::random(6))]);
        $product = $this->product();
        $application = DB::table('loan_applications')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id,
            'uuid' => (string) Str::uuid(), 'application_number' => 'OLD-APP-1', 'client_id' => $client, 'loan_product_id' => $product,
            'requested_amount' => '150000', 'term_unit' => 'month', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->loan = DB::table('loan_accounts')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id,
            'uuid' => (string) Str::uuid(), 'loan_number' => 'OLD-LOAN-1', 'application_id' => $application, 'client_id' => $client,
            'loan_product_id' => $product, 'currency_code' => 'TZS', 'principal_amount' => '200000', 'annual_interest_rate' => '24',
            'interest_method' => 'flat', 'term_unit' => 'month', 'repayment_frequency' => 'monthly', 'principal_outstanding' => '150000.0000',
            'interest_outstanding' => '9000', 'fees_outstanding' => '0', 'penalty_outstanding' => '0', 'total_paid' => '50000',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->legacyJournal = DB::table('acc_journal_entries')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id,
            'journal_number' => 'ACC_JO-OLD', 'posting_date' => '2025-10-12', 'document_date' => '2025-10-12', 'description' => 'pre-V1',
            'source_module' => 'Source Module 1', 'currency_code' => 'TZS', 'exchange_rate' => '1', 'total_debit' => '80000',
            'total_credit' => '80000', 'status' => 'active', 'posted_by' => $this->u['acc']->id, 'posted_at' => now()]);
        DB::table('acc_journal_lines')->insert(['tenant_id' => $this->t->id, 'journal_entry_id' => $this->legacyJournal,
            'account_id' => $this->gl['savings'], 'description' => 'pre-V1', 'debit' => '80000', 'credit' => '80000', 'currency_code' => 'TZS',
            'base_debit' => '80000', 'base_credit' => '80000']);
        $this->savings = DB::table('savings_accounts')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id,
            'uuid' => (string) Str::uuid(), 'account_number' => 'OLD-SAV-1', 'client_id' => $client, 'savings_product_id' => $this->savingsProduct(),
            'currency_code' => 'TZS', 'ledger_balance' => '80000.0000', 'available_balance' => '80000.0000', 'accrued_interest' => '0',
            'status' => 'active', 'opened_at' => '2025-10-12 10:00:00', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('savings_transactions')->insert(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'savings_account_id' => $this->savings,
            'transaction_number' => 'SAVING-OLD', 'transaction_type' => 'credit', 'amount' => '80000', 'balance_after' => '80000',
            'value_date' => '2025-10-12', 'journal_entry_id' => $this->legacyJournal, 'status' => 'active',
            'initiated_by' => $this->u['acc']->id, 'approved_by' => $this->u['acc']->id]);
    }

    private function snapshot(): array
    {
        return [
            'journal' => (array) DB::table('acc_journal_entries')->where('id', $this->legacyJournal)->first(),
            'lines' => DB::table('acc_journal_lines')->where('journal_entry_id', $this->legacyJournal)->get()->map(fn ($r) => (array) $r)->all(),
            'loan' => (array) DB::table('loan_accounts')->where('id', $this->loan)->first(),
            'savings' => (array) DB::table('savings_accounts')->where('id', $this->savings)->first(),
            'pre_v1' => DB::table('savings_transactions')->where('transaction_number', 'SAVING-OLD')->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    private function mapOpening(): void
    {
        foreach ([['legacy.opening.loan', 'loans', 'opening'], ['legacy.opening.savings', 'opening', 'savings']] as [$event, $debit, $credit]) {
            DB::table('acc_gl_mappings')->insert(['tenant_id' => $this->t->id, 'source_event' => $event, 'product_type' => null, 'product_id' => null,
                'debit_account_id' => $this->gl[$debit], 'credit_account_id' => $this->gl[$credit], 'configuration' => json_encode([]),
                'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function prepare(array $extra = []): int
    {
        return Artisan::call('v1:legacy-ledger', $extra + ['--tenant' => $this->t->id, '--prepare' => true, '--maker' => $this->u['acc']->email,
            '--date' => '2026-02-01', '--reference' => 'Board minute 12/2026']);
    }

    public function test_report_is_read_only_and_prepare_needs_mappings_maker_and_reference(): void
    {
        $before = $this->snapshot();
        $journals = DB::table('acc_journal_entries')->count();
        $this->assertSame(0, Artisan::call('v1:legacy-ledger', ['--tenant' => $this->t->id]));
        $out = Artisan::output();
        $this->assertStringContainsString('ACC_JO-OLD', $out);
        $this->assertStringContainsString('not a postable double entry', $out);
        $this->assertStringContainsString('OLD-LOAN-1', $out);
        $this->assertStringContainsString('OLD-SAV-1', $out);
        $this->assertStringContainsString('Nothing was changed', $out);

        // Refusals: no reference, no maker, no mapping, a maker without journal rights.
        $this->assertSame(1, Artisan::call('v1:legacy-ledger', ['--tenant' => $this->t->id, '--prepare' => true, '--maker' => $this->u['acc']->email, '--date' => '2026-02-01']), Artisan::output());
        $this->assertSame(1, $this->prepare(['--maker' => 'nobody@example.invalid']), Artisan::output());
        $this->assertSame(1, $this->prepare());
        $this->assertStringContainsString('No active GL mapping is configured for legacy.opening.loan', Artisan::output());
        $this->mapOpening();
        $this->assertSame(1, $this->prepare(['--maker' => $this->u['cashier']->email]));
        $this->assertStringContainsString('Insufficient permission', Artisan::output());
        // The opening mapping must land on the control account the control totals read.
        DB::table('acc_gl_mappings')->where('source_event', 'legacy.opening.savings')->update(['credit_account_id' => $this->gl['capital']]);
        $this->assertSame(1, $this->prepare(['--savings' => [$this->savings]]));
        $this->assertStringContainsString('must be the credit account of savings.deposit', Artisan::output());

        $this->assertSame($journals, DB::table('acc_journal_entries')->count(), 'nothing drafted by a refused run');
        $this->assertEquals($before, $this->snapshot(), 'pre-V1 rows unchanged');
    }

    public function test_opening_journals_are_drafted_reviewed_posted_and_reversible_without_touching_pre_v1_rows(): void
    {
        $before = $this->snapshot();
        $this->mapOpening();
        $this->assertSame(0, $this->prepare(), Artisan::output());
        $opening = DB::table('acc_journal_entries')->where('tenant_id', $this->t->id)->whereIn('source_type', ['legacy_opening_loan', 'legacy_opening_savings'])
            ->orderBy('id')->get()->keyBy('source_type');
        $this->assertCount(2, $opening);
        $loanJ = $opening['legacy_opening_loan'];
        $savJ = $opening['legacy_opening_savings'];
        $this->assertSame(['draft', 'draft'], [$loanJ->status, $savJ->status]);
        $this->assertSame([$this->u['acc']->id, $this->u['acc']->id], [(int) $loanJ->created_by, (int) $savJ->created_by]);
        $this->assertSame(['150000.0000', '80000.0000'], [$loanJ->total_debit, $savJ->total_debit]);
        $this->assertStringContainsString('Board minute 12/2026', $loanJ->description);
        $lines = DB::table('acc_journal_lines')->where('journal_entry_id', $loanJ->id)->get();
        $this->assertSame('150000.0000', $lines->firstWhere('account_id', $this->gl['loans'])->debit);
        $this->assertSame('150000.0000', $lines->firstWhere('account_id', $this->gl['opening'])->credit);
        $this->assertSame($this->loan, (int) $lines->first()->loan_id);
        // Retry-safe: a second run drafts nothing new.
        $this->assertSame(0, $this->prepare());
        $this->assertSame(2, DB::table('acc_journal_entries')->whereIn('source_type', ['legacy_opening_loan', 'legacy_opening_savings'])->count());

        // Until posted, nothing changes: the savings account is still refused.
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $this->savings, 'amount' => '10000',
            'value_date' => now()->toDateString()])->assertSessionHasErrors('savings_account_id');

        // The maker cannot post their own journal; a different accountant reviews and posts.
        $this->as('acc')->post(route('accounting.journals.submit', $savJ->id), ['assigned_to' => $this->u['acc']->id])->assertStatus(422);
        $this->approveAndPost((int) $loanJ->id);
        $this->approveAndPost((int) $savJ->id);

        $tx = DB::table('savings_transactions')->where('savings_account_id', $this->savings)->where('transaction_type', 'opening_balance')->first();
        $this->assertNotNull($tx);
        $this->assertSame(['posted', '80000.0000', (int) $savJ->id], [$tx->status, $tx->amount, (int) $tx->journal_entry_id]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'savings.opening_balance.recorded')->where('entity_id', $tx->id)->count());
        $this->assertEquals($before, $this->snapshot(), 'pre-V1 rows unchanged after posting');

        // The account is now backed by V1 rows and can be used; the reconciliation and control totals agree.
        $this->assertSavingsReconciled($this->savings);
        $this->savingsMove('deposit', $this->savings, '10000.0000', 'LEG-DEP-1');
        $this->assertSame('90000.0000', $this->savingsRow($this->savings)->ledger_balance);
        Artisan::call('v1:control-totals', ['--tenant' => $this->t->id, '--json' => $path = sys_get_temp_dir() . '/legacy-ct-' . getmypid() . '.json']);
        $totals = json_decode((string) file_get_contents($path), true)['institutions'][0];
        @unlink($path);
        $this->assertSame(['agrees'], array_values(array_unique(array_column($totals['savings'], 'state'))));
        $this->assertSame('150000.0000', collect($totals['loan_portfolio'])->firstWhere('accounts', '>', 0)['gl'] ?? null);
        $this->assertSame([['status' => 'active', 'journals' => 1, 'total_debit' => '80000.0000']], $totals['journals_not_posted'],
            'the pre-V1 journal stays outside every total');

        // Reversing the opening journal in Accounting returns the account to its pre-V1 (blocked) state without
        // changing the stored balance, and it can be prepared again.
        $this->savingsMove('withdrawal', $this->savings, '10000.0000', 'LEG-WDR-1');
        $this->as('acc')->post(route('accounting.journals.reverse', $savJ->id), ['reason' => 'Balance confirmed wrong by the auditor.',
            'posting_date' => '2026-02-02'])->assertSessionHasNoErrors();
        $reversal = (int) DB::table('acc_journal_entries')->where('source_type', 'reversal_draft')->where('source_id', $savJ->id)->value('id');
        $this->approveAndPost($reversal);
        $this->assertSame('reversed', DB::table('savings_transactions')->where('id', $tx->id)->value('status'));
        $this->assertSame(1, DB::table('savings_transactions')->where('related_transaction_id', $tx->id)->where('transaction_type', 'reversal')->count());
        $this->assertSame('79500.0000', $this->savingsRow($this->savings)->ledger_balance, 'stored balance kept (80 000 + 10 000 - 10 000 - 500 fee)');
        $this->as('cashier')->post(route('savings.deposits.store'), ['savings_account_id' => $this->savings, 'amount' => '10000',
            'value_date' => now()->toDateString()])->assertSessionHasErrors('savings_account_id');
        $this->assertSame(0, Artisan::call('v1:legacy-ledger', ['--tenant' => $this->t->id]));
        $this->assertStringContainsString('OLD-SAV-1', Artisan::output());
    }

    public function test_a_refused_savings_follow_up_leaves_the_journal_posted_and_is_applied_on_the_next_run(): void
    {
        $this->mapOpening();
        $this->assertSame(0, $this->prepare(['--savings' => [$this->savings]]));
        $journal = (int) DB::table('acc_journal_entries')->where('source_type', 'legacy_opening_savings')->value('id');
        // The stored balance differs from the reviewed amount when the journal is posted (e.g. changed by hand).
        DB::table('savings_accounts')->where('id', $this->savings)->update(['ledger_balance' => '80000.5000']);
        $this->approveAndPost($journal);
        $this->assertSame(0, DB::table('savings_transactions')->where('transaction_type', 'opening_balance')->count());
        $pending = DB::table('audit_logs')->where('action', 'savings.journal_follow_up.pending')->where('entity_id', $journal)->value('after_values');
        $this->assertStringContainsString('differs from the posted opening journal', (string) $pending);
        // Once the difference is resolved, the next run applies the follow-up; nothing is drafted twice.
        DB::table('savings_accounts')->where('id', $this->savings)->update(['ledger_balance' => '80000.0000']);
        $this->assertSame(0, $this->prepare(['--savings' => [$this->savings]]));
        $this->assertSame(1, DB::table('savings_transactions')->where('transaction_type', 'opening_balance')->where('status', 'posted')->count());
        $this->assertSame(1, DB::table('acc_journal_entries')->where('source_type', 'legacy_opening_savings')->count());
    }
}
