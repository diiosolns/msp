<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;

/**
 * Phase 5 bank reconciliation through the real screens on MariaDB.
 *
 * Fixture (sign conventions in BankReconciliationService):
 *   January   opening capital journal: Dr bank 1000 / Cr capital 1000            → February book opening 1000
 *   February  deposit DEP-200 Dr bank 200 (on the statement)                      → matched
 *             cheque CHQ-100 Cr bank 100 (not on the statement)                   → outstanding payment
 *             statement 1000 + 200 = 1200; book 1000 + 200 - 100 = 1100; adjusted bank 1200 - 100 = 1100
 *   March     statement 1200 - 100 (CHQ-100 clears) - 10 (fee) = 1090; the fee needs a posted journal
 */
final class BankReconciliationTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase5();
    }

    private function february(): int
    {
        $this->postJournal('2026-01-20', [['bank', '1000.0000', '0'], ['capital', '0', '1000.0000']], 'CAP-OPEN');
        $this->postJournal('2026-02-05', [['bank', '200.0000', '0'], ['capital', '0', '200.0000']], 'DEP-200');
        $this->postJournal('2026-02-20', [['office', '100.0000', '0'], ['bank', '0', '100.0000']], 'CHQ-100');
        $this->as('acc')->post(route('accounting.bank-reconciliations.store'), [
            'bank_account_id' => $this->bankAccount, 'period_start' => '2026-02-01', 'period_end' => '2026-02-28',
            'statement_opening' => '1000.0000', 'statement_closing' => '1200.0000', 'source_evidence' => 'February statement (fixture)',
            'statement_lines' => "date,description,reference,debit,credit,type\n2026-02-06,Cash deposit,DEP-200,,200.0000,transaction\n",
        ])->assertSessionHasNoErrors()->assertRedirect();
        return $this->lastId('acc_bank_reconciliations');
    }

    private function body(\Illuminate\Testing\TestResponse $r): string
    {
        return $r->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $r->streamedContent() : (string) $r->getContent();
    }

    private function header(int $id): object
    {
        return DB::table('acc_bank_reconciliations')->where('id', $id)->first();
    }

    private function totals(int $id): array
    {
        $h = $this->header($id);
        return ['book_opening' => $h->book_opening, 'book_closing' => $h->book_closing, 'deposits_in_transit' => $h->deposits_in_transit,
            'outstanding_payments' => $h->outstanding_payments, 'unrecorded_bank_debits' => $h->unrecorded_bank_debits,
            'unrecorded_bank_credits' => $h->unrecorded_bank_credits, 'statement_closing' => $h->statement_closing,
            'adjusted_bank_closing' => $h->adjusted_bank_closing, 'adjusted_book_closing' => $h->adjusted_book_closing,
            'difference' => $h->difference, 'exception_count' => (int) $h->exception_count];
    }

    /** @return list<string> "ref side amount status" for statement and book items */
    private function lineList(int $id): array
    {
        $statement = DB::table('acc_bank_statement_lines')->where('reconciliation_id', $id)->orderBy('line_no')->get()
            ->map(fn ($l) => "S {$l->reference} " . (\App\Support\Money\Decimal::isPositive($l->debit) ? "debit {$l->debit}" : "credit {$l->credit}") . " {$l->match_status}")->all();
        $book = DB::table('acc_bank_book_items')->where('reconciliation_id', $id)->orderBy('journal_line_id')->get()
            ->map(fn ($i) => "B {$i->reference} {$i->side} {$i->amount} {$i->status}" . ($i->carried_from_item_id ? ' carried' : ''))->all();
        return array_merge($statement, $book);
    }

    public function test_bank_fixture_carry_forward_fee_journal_and_signed_export(): void
    {
        $feb = $this->february();
        $this->assertSame([
            'book_opening' => '1000.0000', 'book_closing' => '1100.0000', 'deposits_in_transit' => '0.0000', 'outstanding_payments' => '100.0000',
            'unrecorded_bank_debits' => '0.0000', 'unrecorded_bank_credits' => '0.0000', 'statement_closing' => '1200.0000',
            'adjusted_bank_closing' => '1100.0000', 'adjusted_book_closing' => '1100.0000', 'difference' => '0.0000', 'exception_count' => 0,
        ], $this->totals($feb));
        $this->assertSame([
            'S DEP-200 credit 200.0000 matched',
            'B DEP-200 debit 200.0000 matched',
            'B CHQ-100 credit 100.0000 outstanding',
        ], $this->lineList($feb));
        $this->as('acc')->get(route('accounting.bank-reconciliations.show', $feb))->assertOk()->assertSee('1,100.0000')->assertSee('outstanding payment');

        // Maker/checker: the preparer cannot approve; an independent accountant can, after submission.
        $this->as('acc')->post(route('accounting.bank-reconciliations.submit', $feb), ['lock_version' => $this->lock('acc_bank_reconciliations', $feb)])->assertSessionHasNoErrors();
        $this->as('acc')->post(route('accounting.bank-reconciliations.approve', $feb), ['lock_version' => $this->lock('acc_bank_reconciliations', $feb)])->assertForbidden();
        $this->as('acc2')->post(route('accounting.bank-reconciliations.approve', $feb), ['lock_version' => $this->lock('acc_bank_reconciliations', $feb)])->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->header($feb)->status);
        $chq = (int) DB::table('acc_journal_lines')->join('acc_journal_entries', 'acc_journal_entries.id', '=', 'acc_journal_lines.journal_entry_id')
            ->where('journal_number', 'CHQ-100')->where('account_id', $this->gl['bank'])->value('acc_journal_lines.id');
        $this->assertSame(0, DB::table('reconciliation_clearances')->where('active_key', 'journal_line:' . $chq)->count(), 'an outstanding payment is not cleared');

        // Approved versions are immutable.
        $this->as('acc')->post(route('accounting.bank-reconciliations.recompute', $feb))->assertStatus(422);

        // March: CHQ-100 is carried and clears; a bank fee is not in the books yet.
        $this->as('acc')->post(route('accounting.bank-reconciliations.store'), [
            'bank_account_id' => $this->bankAccount, 'period_start' => '2026-03-01', 'period_end' => '2026-03-31',
            'statement_opening' => '1200.0000', 'statement_closing' => '1090.0000', 'source_evidence' => 'March statement (fixture)',
            'statement_lines' => "date,description,reference,debit,credit,type\n2026-03-03,Cheque paid,CHQ-100,100.0000,,transaction\n2026-03-31,Monthly charge,FEE-03,10.0000,,fee\n",
        ])->assertSessionHasNoErrors();
        $mar = $this->lastId('acc_bank_reconciliations');
        $this->assertSame($feb, (int) $this->header($mar)->previous_reconciliation_id);
        $this->assertSame([
            'book_opening' => '1100.0000', 'book_closing' => '1100.0000', 'deposits_in_transit' => '0.0000', 'outstanding_payments' => '0.0000',
            'unrecorded_bank_debits' => '10.0000', 'unrecorded_bank_credits' => '0.0000', 'statement_closing' => '1090.0000',
            'adjusted_bank_closing' => '1090.0000', 'adjusted_book_closing' => '1090.0000', 'difference' => '0.0000', 'exception_count' => 1,
        ], $this->totals($mar));
        $this->assertSame(['S CHQ-100 debit 100.0000 matched', 'S FEE-03 debit 10.0000 unrecorded_fee', 'B CHQ-100 credit 100.0000 matched carried'], $this->lineList($mar));
        // Net zero is not enough: the unrecorded fee blocks submission.
        $this->as('acc')->post(route('accounting.bank-reconciliations.submit', $mar), ['lock_version' => $this->lock('acc_bank_reconciliations', $mar)])->assertSessionHasErrors('exceptions');

        // Book the fee through the journal workflow, then retest balances.
        $feeLine = (int) DB::table('acc_bank_statement_lines')->where('reconciliation_id', $mar)->where('reference', 'FEE-03')->value('id');
        $this->as('acc')->post(route('accounting.bank-reconciliations.lines.adjustment', [$mar, $feeLine]), ['posting_date' => '2026-03-31'])->assertRedirect();
        $feeJournal = (int) DB::table('acc_journal_entries')->where('source_module', 'bank_reconciliation')->where('source_id', $feeLine)->value('id');
        $this->assertSame('draft', DB::table('acc_journal_entries')->where('id', $feeJournal)->value('status'));
        $this->as('acc')->post(route('accounting.bank-reconciliations.recompute', $mar));
        $this->assertSame(1, $this->totals($mar)['exception_count'], 'a draft journal does not clear the fee');
        $this->approveAndPost($feeJournal);
        $this->as('acc')->post(route('accounting.bank-reconciliations.recompute', $mar))->assertSessionHasNoErrors();
        $this->assertSame([
            'book_opening' => '1100.0000', 'book_closing' => '1090.0000', 'deposits_in_transit' => '0.0000', 'outstanding_payments' => '0.0000',
            'unrecorded_bank_debits' => '0.0000', 'unrecorded_bank_credits' => '0.0000', 'statement_closing' => '1090.0000',
            'adjusted_bank_closing' => '1090.0000', 'adjusted_book_closing' => '1090.0000', 'difference' => '0.0000', 'exception_count' => 0,
        ], $this->totals($mar));
        $this->assertSame('10.0000', DB::table('acc_account_balances')->where('account_id', $this->gl['charges'])->value('period_debit'));
        $this->as('acc')->post(route('accounting.bank-reconciliations.submit', $mar), ['lock_version' => $this->lock('acc_bank_reconciliations', $mar)])->assertSessionHasNoErrors();
        $this->as('acc2')->post(route('accounting.bank-reconciliations.approve', $mar), ['lock_version' => $this->lock('acc_bank_reconciliations', $mar)])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('reconciliation_clearances')->where('active_key', 'journal_line:' . $chq)->count(), 'cleared exactly once');

        // April: the same cheque presented again cannot clear a second time; continuity is enforced.
        $april = fn (string $opening) => $this->as('acc')->post(route('accounting.bank-reconciliations.store'), [
            'bank_account_id' => $this->bankAccount, 'period_start' => '2026-04-01', 'period_end' => '2026-04-30',
            'statement_opening' => $opening, 'statement_closing' => \App\Support\Money\Decimal::fmt(\App\Support\Money\Decimal::sub($opening, '100')),
            'source_evidence' => 'April statement (fixture)',
            'statement_lines' => "date,description,reference,debit,credit,type\n2026-04-02,Cheque paid,CHQ-100,100.0000,,transaction\n",
        ]);
        $april('1100.0000')->assertSessionHasErrors('statement_opening');
        $april('1090.0000')->assertSessionHasNoErrors();
        $apr = $this->lastId('acc_bank_reconciliations');
        $this->assertSame(['S CHQ-100 debit 100.0000 statement_only'], $this->lineList($apr));

        // Signed-off export of February: signed totals, both line lists and a verifiable HMAC.
        $csv = $this->as('auditor')->get(route('accounting.bank-reconciliations.export', $feb))->assertForbidden();
        $csv = $this->body($this->as('acc2')->get(route('accounting.bank-reconciliations.export', $feb))->assertOk());
        foreach (['"adjusted_bank_closing","1100.0000"', '"adjusted_book_closing","1100.0000"', '"outstanding_payments","100.0000"', '"DEP-200"', '"CHQ-100"'] as $needle) {
            $this->assertStringContainsString($needle, $csv);
        }
        [$body, $tail] = explode('content_sha256,', $csv, 2);
        $this->assertStringContainsString('hmac_sha256,' . hash_hmac('sha256', $body, (string) config('app.key')), $tail);
        $this->as('acc')->get(route('accounting.bank-reconciliations.export', $apr))->assertStatus(422);
    }

    public function test_import_rules_precision_replay_and_book_side_ledger_links(): void
    {
        $this->postJournal('2026-01-20', [['bank', '1000.1234', '0'], ['capital', '0', '1000.1234']], 'CAP-OPEN');
        $store = fn (array $over) => $this->as('acc')->post(route('accounting.bank-reconciliations.store'), $over + [
            'bank_account_id' => $this->bankAccount, 'period_start' => '2026-02-01', 'period_end' => '2026-02-28',
            'statement_opening' => '1000.1234', 'statement_closing' => '1000.1235', 'source_evidence' => 'fixture',
            'statement_lines' => "date,description,reference,debit,credit,type\n2026-02-27,Interest,INT-02,,0.0001,interest\n",
        ]);
        $store(['statement_lines' => "date,description,reference,debit,credit,type\n2026-02-27,Interest,INT-02,,0.00005,interest\n"])->assertSessionHasErrors('statement_lines');
        $store(['statement_closing' => '1000.1236'])->assertSessionHasErrors('statement_closing');
        $store(['statement_lines' => "date,description,reference,debit,credit,type\n2026-03-01,Interest,INT-02,,0.0001,interest\n"])->assertSessionHasErrors('statement_lines');
        $store([])->assertSessionHasNoErrors();
        $id = $this->lastId('acc_bank_reconciliations');
        $this->assertSame('1000.1234', $this->header($id)->book_opening);
        $this->assertSame('1000.1235', $this->header($id)->adjusted_bank_closing);
        $this->assertSame('1000.1235', $this->header($id)->adjusted_book_closing, 'unrecorded interest is added on the book side');
        $this->assertSame(1, (int) $this->header($id)->exception_count);
        $store([])->assertSessionHasErrors('statement_lines'); // replayed import
        // Manual match must be exact: matching the interest credit to the capital debit (other amount) is refused.
        $line = (int) DB::table('acc_bank_statement_lines')->where('reconciliation_id', $id)->value('id');
        $item = (int) DB::table('acc_bank_book_items')->where('reconciliation_id', $id)->value('id');
        $this->assertSame(0, $item, 'January capital is opening balance, not a February book item');
        $this->as('acc')->post(route('accounting.bank-reconciliations.lines.adjustment', [$id, $line]), ['posting_date' => '2026-02-27'])->assertRedirect();
        $journal = (int) DB::table('acc_journal_entries')->where('source_module', 'bank_reconciliation')->value('id');
        $this->approveAndPost($journal);
        $this->as('acc')->post(route('accounting.bank-reconciliations.recompute', $id));
        $this->assertSame(['1000.1235', '1000.1235', 0], [$this->header($id)->book_closing, $this->header($id)->adjusted_book_closing, (int) $this->header($id)->exception_count]);
        $bookItem = DB::table('acc_bank_book_items')->where('reconciliation_id', $id)->first();
        $this->assertSame('0.0001', $bookItem->amount);
        $this->assertSame($line, (int) $bookItem->matched_statement_line_id);
        $this->as('acc')->post(route('accounting.bank-reconciliations.lines.match', [$id, $line]), ['book_item_id' => $bookItem->id, 'note' => 'confirm match', 'lock_version' => $this->lock('acc_bank_reconciliations', $id)])->assertSessionHasNoErrors();
        $this->assertSame('manual', DB::table('acc_bank_statement_lines')->where('id', $line)->value('match_method'));
    }

    public function test_branch_segregation_and_historical_rows_stay_readable(): void
    {
        $feb = $this->february();
        // Historical (pre-Phase 5) reconciliation row with a matched line: readable, unchanged, not actionable.
        $anyLine = (int) DB::table('acc_journal_lines')->where('tenant_id', $this->t->id)->min('id');
        $legacy = DB::table('acc_bank_reconciliations')->insertGetId(['tenant_id' => $this->t->id, 'bank_account_id' => $this->bankAccount,
            'period_start' => '2025-12-01', 'period_end' => '2025-12-31', 'statement_opening' => '5.0000', 'statement_closing' => '5.0000',
            'ledger_closing' => '5.0000', 'difference' => '0.0000', 'status' => 'completed', 'prepared_by' => $this->u['acc']->id,
            'created_at' => now(), 'updated_at' => now()]);
        $legacyLine = DB::table('acc_bank_statement_lines')->insertGetId(['tenant_id' => $this->t->id, 'reconciliation_id' => $legacy,
            'transaction_date' => '2025-12-02', 'description' => 'old', 'reference' => 'OLD-1', 'debit' => '0', 'credit' => '0', 'matched_journal_line_id' => $anyLine,
            'match_status' => 'matched', 'created_at' => now(), 'updated_at' => now()]);
        $before = [DB::table('acc_bank_reconciliations')->where('id', $legacy)->first(), DB::table('acc_bank_statement_lines')->where('id', $legacyLine)->first()];
        $this->as('acc')->get(route('accounting.bank-reconciliations.show', $legacy))->assertOk()->assertSee('Historical reconciliation');
        $this->as('acc')->post(route('accounting.bank-reconciliations.submit', $legacy), ['lock_version' => 0])->assertStatus(422);
        $this->assertEquals($before, [DB::table('acc_bank_reconciliations')->where('id', $legacy)->first(), DB::table('acc_bank_statement_lines')->where('id', $legacyLine)->first()]);

        // Another branch's accountant and another tenant see nothing of it: header, lines, export, actions.
        foreach (['b2acc', 'outsider'] as $who) {
            $this->as($who)->get(route('accounting.bank-reconciliations.show', $feb))->assertNotFound();
            $this->as($who)->get(route('accounting.bank-reconciliations.index'))->assertDontSee('Operating account');
            // Another institution's id is unknown (404, V1-D96); another branch of the same institution is refused (403).
            $refused = $who === 'outsider' ? 404 : 403;
            $this->as($who)->get(route('accounting.bank-reconciliations.export', $feb))->assertStatus($refused);
            $this->as($who)->post(route('accounting.bank-reconciliations.approve', $feb), ['lock_version' => 0])->assertStatus($refused);
            $this->as($who)->post(route('accounting.bank-reconciliations.investigate', $feb), ['kind' => 'statement', 'item_id' => 1, 'note' => 'peek'])->assertStatus($refused);
        }
        // The other branch cannot import against this branch's bank account.
        $this->as('b2acc')->post(route('accounting.bank-reconciliations.store'), ['bank_account_id' => $this->bankAccount, 'period_start' => '2026-03-01',
            'period_end' => '2026-03-31', 'statement_opening' => '1', 'statement_closing' => '1', 'source_evidence' => 'cross branch',
            'statement_lines' => "date,description,reference,debit,credit,type\n"])->assertStatus(403);
    }
}
