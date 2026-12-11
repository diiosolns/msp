<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Database\DataFingerprint;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Phase 5 provider reconciliation through the real screens on MariaDB.
 *
 * Window: 2026-02-01 00:00 to 2026-02-02 00:00 Africa/Dar_es_Salaam (UTC+3) = 2026-01-31 21:00 to 2026-02-01 21:00 UTC.
 * Payment completed_at values are UTC; statement times are Dar es Salaam local time.
 */
final class ProviderReconciliationTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    private ?string $failOn = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase5();
        DB::beforeExecuting(function (string $sql): void {
            if ($this->failOn !== null && preg_match($this->failOn, $sql)) {
                throw new RuntimeException('Injected write failure: ' . $sql);
            }
        });
    }

    private function header(int $id): object
    {
        return DB::table('pay_reconciliations')->where('id', $id)->first();
    }

    /** @return list<string> "side ref gross/internal status" in a stable order */
    private function lineList(int $id): array
    {
        return DB::table('pay_reconciliation_lines')->where('reconciliation_id', $id)->orderBy('side', 'desc')->orderBy('line_no')->orderBy('payment_transaction_id')->get()
            ->map(fn ($l) => $l->side === 'statement'
                ? "S {$l->provider_reference} {$l->entry_type} {$l->gross_amount} {$l->match_status}"
                : "I {$l->provider_reference} {$l->internal_amount} {$l->match_status}")->all();
    }

    private function submit(string $who, int $id)
    {
        return $this->as($who)->post(route('payments.reconciliations.submit', $id), ['lock_version' => $this->lock('pay_reconciliations', $id)]);
    }

    private function approve(string $who, int $id)
    {
        return $this->as($who)->post(route('payments.reconciliations.approve', $id), ['lock_version' => $this->lock('pay_reconciliations', $id)]);
    }

    private function body(\Illuminate\Testing\TestResponse $r): string
    {
        return $r->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $r->streamedContent() : (string) $r->getContent();
    }

    public function test_missing_internal_receipt_is_exposed_and_blocks_submission_and_approval(): void
    {
        $this->completedPayment('100.0000', 'TP-100', '2026-02-01 08:00:00');
        $this->completedPayment('50.0000', 'TP-050', '2026-02-01 09:00:00');
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-100', 'time' => '2026-02-01 11:00:00', 'gross' => '100.0000']]))->assertSessionHasNoErrors();
        $id = $this->lastId('pay_reconciliations');

        $this->assertSame(['S TP-100 payment 100.0000 matched', 'I TP-050 50.0000 internal_only'], $this->lineList($id));
        $h = $this->header($id);
        $this->assertSame(['100.0000', '150.0000', '0.0000', '-50.0000', 1],
            [$h->statement_gross, $h->internal_total, $h->timing_total, $h->unexplained_difference, (int) $h->exception_count]);
        $this->as('acc')->get(route('payments.reconciliations.show', $id))->assertOk()->assertSee('TP-050')->assertSee('internal only')->assertSee('-50.0000');

        $this->submit('acc', $id)->assertSessionHasErrors('exceptions');
        $this->assertSame('draft', $this->header($id)->status);
        $this->approve('manager', $id)->assertStatus(422); // only a submitted reconciliation can be approved
        $this->assertSame(0, DB::table('reconciliation_clearances')->count());
    }

    public function test_provider_only_rows_replays_and_duplicates_across_imports(): void
    {
        $this->completedPayment('100.0000', 'TP-100', '2026-02-01 08:00:00');
        $text = $this->statement([
            ['ref' => 'TP-100', 'time' => '2026-02-01 11:00:00', 'gross' => '100.0000'],
            ['ref' => 'TP-999', 'time' => '2026-02-01 12:00:00', 'gross' => '75.0000'],
            ['ref' => 'TP-100', 'time' => '2026-02-01 11:00:00', 'gross' => '100.0000', 'ext' => 'dup'],
        ]);
        $this->prepareProvider('acc', $text)->assertSessionHasNoErrors();
        $id = $this->lastId('pay_reconciliations');
        $this->assertSame([
            'S TP-100 payment 100.0000 matched',
            'S TP-999 payment 75.0000 statement_only',
            'S TP-100 payment 100.0000 duplicate_in_import',
        ], $this->lineList($id));
        $this->assertSame('175.0000', $this->header($id)->unexplained_difference);

        // The same file again is a replay, refused whatever window it claims.
        $this->prepareProvider('acc', $text, ['window_start' => '2026-02-02 00:00:00', 'window_end' => '2026-02-03 00:00:00'])->assertSessionHasErrors('statement_lines');
        // An overlapping window for the same scope is refused.
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-777', 'time' => '2026-02-01 13:00:00', 'gross' => '1.0000']]))->assertSessionHasErrors('window_start');
        // A different file in the next window that repeats a reference already imported is flagged.
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-999', 'time' => '2026-02-02 10:00:00', 'gross' => '75.0000']]),
            ['window_start' => '2026-02-02 00:00:00', 'window_end' => '2026-02-03 00:00:00'])->assertSessionHasNoErrors();
        $this->assertSame(['S TP-999 payment 75.0000 duplicate_across_imports'], $this->lineList($this->lastId('pay_reconciliations')));
        $this->assertSame(2, DB::table('pay_reconciliation_imports')->where('tenant_id', $this->t->id)->count());
    }

    public function test_offsetting_exceptions_with_zero_net_still_block(): void
    {
        $this->completedPayment('50.0000', 'TP-A', '2026-02-01 08:00:00');
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-B', 'time' => '2026-02-01 11:00:00', 'gross' => '50.0000']]))->assertSessionHasNoErrors();
        $id = $this->lastId('pay_reconciliations');
        $this->assertSame(['S TP-B payment 50.0000 statement_only', 'I TP-A 50.0000 internal_only'], $this->lineList($id));
        $this->assertSame(['0.0000', 2], [$this->header($id)->unexplained_difference, (int) $this->header($id)->exception_count]);
        $this->submit('acc', $id)->assertSessionHasErrors('exceptions');

        // Rematch with a reason is the supported correction; the recompute re-applies every check.
        $line = (int) DB::table('pay_reconciliation_lines')->where('reconciliation_id', $id)->where('provider_reference', 'TP-B')->value('id');
        $paymentA = (int) DB::table('pay_transactions')->where('provider_reference', 'TP-A')->value('id');
        $this->as('acc')->post(route('payments.reconciliations.lines.rematch', [$id, $line]), ['payment_transaction_id' => $paymentA,
            'note' => 'Provider truncated reference', 'lock_version' => $this->lock('pay_reconciliations', $id) + 7])->assertStatus(409);
        $this->as('acc')->post(route('payments.reconciliations.lines.rematch', [$id, $line]), ['payment_transaction_id' => $paymentA,
            'note' => 'Provider truncated reference', 'lock_version' => $this->lock('pay_reconciliations', $id)])->assertSessionHasNoErrors();
        $this->assertSame(['S TP-B payment 50.0000 matched'], $this->lineList($id));
        $this->assertSame(0, (int) $this->header($id)->exception_count);
    }

    public function test_currency_direction_date_amount_and_sign_mismatches(): void
    {
        $this->completedPayment('10.0000', 'TP-CUR', '2026-02-01 08:00:00');
        $this->completedPayment('20.0000', 'TP-DIR', '2026-02-01 08:00:00');
        $this->completedPayment('30.0000', 'TP-DATE', '2026-02-03 08:00:00');
        $this->completedPayment('40.0000', 'TP-AMT', '2026-02-01 08:00:00');
        $this->prepareProvider('acc', $this->statement([
            ['ref' => 'TP-CUR', 'time' => '2026-02-01 11:00:00', 'gross' => '10.0000', 'currency' => 'USD'],
            ['ref' => 'TP-DIR', 'time' => '2026-02-01 11:00:00', 'gross' => '20.0000', 'direction' => 'outbound'],
            ['ref' => 'TP-DATE', 'time' => '2026-02-01 11:00:00', 'gross' => '30.0000'],
            ['ref' => 'TP-AMT', 'time' => '2026-02-01 11:00:00', 'gross' => '40.0001'],
        ]))->assertSessionHasNoErrors();
        $id = $this->lastId('pay_reconciliations');
        $this->assertSame([
            'S TP-CUR payment 10.0000 currency_mismatch',
            'S TP-DIR payment 20.0000 direction_mismatch',
            'S TP-DATE payment 30.0000 date_mismatch',
            'S TP-AMT payment 40.0001 amount_mismatch',
        ], $this->lineList($id), 'each payment is linked to its statement line and the line carries the exception');
        $this->assertSame(4, (int) $this->header($id)->exception_count);
        // Negative or 5-decimal amounts and malformed times are rejected at import.
        foreach ([['gross' => '-5.0000'], ['gross' => '5.00001'], ['time' => '2026-02-31 10:00:00']] as $i => $bad) {
            $this->prepareProvider('acc', $this->statement([$bad + ['ref' => 'TP-BAD' . $i, 'time' => '2026-02-05 10:00:00', 'gross' => '5.0000']]),
                ['window_start' => '2026-02-05 00:00:00', 'window_end' => '2026-02-06 00:00:00'])->assertSessionHasErrors('statement_lines');
        }
    }

    public function test_branch_segregation_and_cross_tenant_isolation(): void
    {
        $this->completedPayment('100.0000', 'TP-100', '2026-02-01 08:00:00');
        $this->completedPayment('70.0000', 'TP-B2', '2026-02-01 08:00:00', ['branch_id' => $this->branch2]);
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-100', 'time' => '2026-02-01 11:00:00', 'gross' => '100.0000'],
            ['ref' => 'TP-B2', 'time' => '2026-02-01 11:00:00', 'gross' => '70.0000']]))->assertSessionHasNoErrors();
        $id = $this->lastId('pay_reconciliations');
        // The other branch's payment is never pulled into branch 1's population, and its statement row is out of scope.
        $this->assertSame(['S TP-100 payment 100.0000 matched', 'S TP-B2 payment 70.0000 out_of_scope'], $this->lineList($id));
        $line = (int) DB::table('pay_reconciliation_lines')->where('reconciliation_id', $id)->value('id');

        foreach (['b2acc', 'b2manager', 'outsider'] as $who) {
            $this->as($who)->get(route('payments.reconciliations.show', $id))->assertNotFound();
            $this->as($who)->get(route('payments.reconciliations.index'))->assertDontSee('TP-100');
            $this->as($who)->get(route('payments.reconciliations.export', $id))->assertNotFound();
            $this->as($who)->post(route('payments.reconciliations.approve', $id), ['lock_version' => 0])->assertNotFound();
            $this->as($who)->post(route('payments.reconciliations.lines.investigate', [$id, $line]), ['note' => 'peek'])->assertNotFound();
        }
        // A branch-2 accountant cannot prepare for branch 1, and cannot assign branch-1 work to themselves.
        $this->prepareProvider('b2acc', $this->statement([['ref' => 'TP-X', 'time' => '2026-02-03 11:00:00', 'gross' => '1.0000']]),
            ['window_start' => '2026-02-03 00:00:00', 'window_end' => '2026-02-04 00:00:00'])->assertForbidden();
        $this->as('acc')->post(route('payments.reconciliations.assign', $id), ['assigned_to' => $this->u['b2acc']->id])->assertSessionHasErrors('assigned_to');
        // Institution-wide (branch NULL) headers are visible to institution-wide viewers only.
        $this->prepareProvider('owner', $this->statement([['ref' => 'TP-W', 'time' => '2026-02-07 11:00:00', 'gross' => '1.0000']]),
            ['branch_id' => null, 'window_start' => '2026-02-07 00:00:00', 'window_end' => '2026-02-08 00:00:00'])->assertSessionHasNoErrors();
        $wide = $this->lastId('pay_reconciliations');
        $this->as('acc')->get(route('payments.reconciliations.show', $wide))->assertNotFound();
        $this->as('owner')->get(route('payments.reconciliations.show', $wide))->assertOk();
        $this->as('manager')->get(route('payments.reconciliations.show', $wide))->assertNotFound();
    }

    public function test_independent_checker_stale_evidence_rollback_signed_export_and_supersession(): void
    {
        $p = $this->completedPayment('100.0000', 'TP-100', '2026-02-01 08:00:00');
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-100', 'time' => '2026-02-01 11:00:00', 'gross' => '100.0000']]))->assertSessionHasNoErrors();
        $id = $this->lastId('pay_reconciliations');
        $this->submit('acc', $id)->assertSessionHasNoErrors();
        $this->assertSame('submitted', $this->header($id)->status);

        // Segregation: the preparer cannot approve; nor can a user without the approve permission.
        $this->approve('acc', $id)->assertForbidden();
        $this->approve('acc2', $id)->assertForbidden();

        // Stale evidence: a payment changes after submission; approval is refused.
        DB::table('pay_transactions')->where('id', $p)->update(['completed_at' => '2026-02-01 08:30:00', 'updated_at' => now()]);
        $this->approve('manager', $id)->assertSessionHasErrors('evidence');
        $this->as('manager')->post(route('payments.reconciliations.return', $id), ['reason' => 'Payment record changed after submission', 'lock_version' => $this->lock('pay_reconciliations', $id)])->assertSessionHasNoErrors();
        $this->submit('acc', $id)->assertSessionHasNoErrors();

        // Rollback: a failure while writing clearances leaves the whole database unchanged.
        $before = app(DataFingerprint::class)->take();
        $this->failOn = '/^insert into `reconciliation_clearances`/';
        try {
            $this->approve('manager', $id);
        } finally {
            $this->failOn = null;
        }
        $this->assertSame([], DataFingerprint::compare($before, app(DataFingerprint::class)->take()));
        $this->assertSame('submitted', $this->header($id)->status);

        // Stale screen: an approval made from an out-of-date page is refused.
        $this->as('manager')->post(route('payments.reconciliations.approve', $id), ['lock_version' => $this->lock('pay_reconciliations', $id) - 1])->assertStatus(409);
        $this->approve('manager', $id)->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->header($id)->status);
        $this->assertSame(1, DB::table('reconciliation_clearances')->where('active_key', 'payment:' . $p)->count());
        // Approved versions are immutable.
        $this->as('acc')->post(route('payments.reconciliations.recompute', $id))->assertStatus(422);
        $this->submit('acc', $id)->assertStatus(422);

        // Signed export: header, signed totals, lines, audit history and a verifiable HMAC.
        $this->as('auditor')->get(route('payments.reconciliations.export', $id))->assertForbidden();
        $csv = $this->body($this->as('manager')->get(route('payments.reconciliations.export', $id))->assertOk());
        foreach (['"statement_gross","100.0000"', '"internal_total","100.0000"', '"unexplained_difference","0.0000"', '"TP-100"', '"approved"', '"Africa/Dar_es_Salaam"'] as $needle) {
            $this->assertStringContainsString($needle, $csv);
        }
        [$body, $tail] = explode('content_sha256,', $csv, 2);
        $this->assertStringContainsString('hmac_sha256,' . hash_hmac('sha256', $body, (string) config('app.key')), $tail);

        // Controlled supersession: a new version from the same import; the old one stays readable as superseded.
        $this->as('acc')->post(route('payments.reconciliations.supersede', $id), ['reason' => 'Provider re-issued the statement header'])->assertSessionHasNoErrors();
        $v2 = $this->lastId('pay_reconciliations');
        $this->assertSame([2, $id], [(int) $this->header($v2)->version, (int) $this->header($v2)->supersedes_id]);
        $this->assertSame('approved', $this->header($id)->status, 'the approved version stays in force until its successor is approved');
        $this->submit('acc', $v2)->assertSessionHasNoErrors();
        $this->approve('manager', $v2)->assertSessionHasNoErrors();
        $this->assertSame(['superseded', 'approved'], [$this->header($id)->status, $this->header($v2)->status]);
        $this->assertSame(1, DB::table('reconciliation_clearances')->where('active_key', 'payment:' . $p)->count(), 'the clearance moved, not doubled');
        $this->assertSame($v2, (int) DB::table('reconciliation_clearances')->where('active_key', 'payment:' . $p)->value('reconciliation_id'));
        $this->as('manager')->get(route('payments.reconciliations.export', $id))->assertOk();
        $this->assertGreaterThan(0, DB::table('reconciliation_events')->where('reconciliation_id', $id)->where('event', 'superseded')->count());
    }

    public function test_concurrent_and_overlapping_claims_clear_a_payment_once(): void
    {
        $p = $this->completedPayment('100.0000', 'TP-100', '2026-02-01 08:00:00');
        $row = [['ref' => 'TP-100', 'time' => '2026-02-01 11:00:00', 'gross' => '100.0000']];
        $this->prepareProvider('acc', $this->statement($row))->assertSessionHasNoErrors();
        $a = $this->lastId('pay_reconciliations');
        // A second, institution-wide reconciliation of the same provider line is flagged on both sides while both are live.
        $this->prepareProvider('owner', $this->statement($row + [1 => ['ref' => 'TP-XX', 'time' => '2026-02-01 11:00:00', 'gross' => '0.0001']]),
            ['branch_id' => null])->assertSessionHasNoErrors();
        $b = $this->lastId('pay_reconciliations');
        $this->assertSame('S TP-100 payment 100.0000 duplicate_across_imports', $this->lineList($b)[0]);
        $this->submit('owner', $b)->assertSessionHasErrors('exceptions');
        $this->submit('acc', $a)->assertSessionHasErrors('exceptions');

        // Once B is withdrawn (superseded by a corrected statement without the line), A can proceed.
        $this->as('owner')->post(route('payments.reconciliations.supersede', $b), ['reason' => 'Line belongs to branch reconciliation #' . $a,
            'statement_lines' => $this->statement([['ref' => 'TP-XX', 'time' => '2026-02-01 11:00:00', 'gross' => '0.0001']])])->assertSessionHasNoErrors();
        $this->submit('acc', $a)->assertSessionHasNoErrors();

        // Two checkers act on the same submitted page: exactly one approval is recorded, the other is refused as stale.
        $lock = $this->lock('pay_reconciliations', $a);
        $second = $this->staff($this->t, 'p5mgr2', 'Branch Manager');
        $this->as('manager')->post(route('payments.reconciliations.approve', $a), ['lock_version' => $lock])->assertSessionHasNoErrors();
        $this->asMember($second, $this->t->id)->post(route('payments.reconciliations.approve', $a), ['lock_version' => $lock])->assertStatus(409);
        $this->asMember($second, $this->t->id)->post(route('payments.reconciliations.approve', $a), ['lock_version' => $this->lock('pay_reconciliations', $a)])->assertStatus(422);
        $this->assertSame(1, DB::table('reconciliation_events')->where('reconciliation_id', $a)->where('workflow', 'provider')->where('event', 'approved')->count());
        // The database itself refuses a second active clearance of the same payment, whatever the application does.
        $this->assertSame(1, DB::table('reconciliation_clearances')->where('active_key', 'payment:' . $p)->count());
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('reconciliation_clearances')->insert(['tenant_id' => $this->t->id, 'workflow' => 'provider', 'reconciliation_id' => $b,
            'item_type' => 'payment', 'item_id' => $p, 'active_key' => 'payment:' . $p, 'created_at' => now()]);
    }

    public function test_timing_item_carries_into_next_window_and_clears_once_and_fees_need_a_posted_journal(): void
    {
        $late = $this->completedPayment('25.0000', 'TP-LATE', '2026-02-01 20:30:00'); // 23:30 local, inside the 60-minute grace
        $early = $this->completedPayment('100.0000', 'TP-100', '2026-02-01 08:00:00');
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-100', 'time' => '2026-02-01 11:00:00', 'gross' => '100.0000', 'fee' => '1.5000'],
            ['ref' => 'FEE-0201', 'time' => '2026-02-01 23:59:00', 'type' => 'fee', 'gross' => '0.2500']]))->assertSessionHasNoErrors();
        $id = $this->lastId('pay_reconciliations');
        $this->assertSame(['S TP-100 payment 100.0000 matched', 'S FEE-0201 fee 0.2500 fee', 'I TP-LATE 25.0000 internal_only'], $this->lineList($id));
        $h = $this->header($id);
        $this->assertSame(['100.0000', '1.7500', '98.5000', '-25.0000', 2], [$h->statement_gross, $h->statement_fees, $h->statement_net, $h->unexplained_difference, (int) $h->exception_count]);

        $lateLine = (int) DB::table('pay_reconciliation_lines')->where('reconciliation_id', $id)->where('payment_transaction_id', $late)->value('id');
        $this->as('acc')->post(route('payments.reconciliations.lines.timing', [$id, $lateLine]), ['timing' => 1, 'note' => 'Settles next business day', 'lock_version' => $this->lock('pay_reconciliations', $id)])->assertSessionHasNoErrors();
        $this->assertSame(['25.0000', '0.0000', 1], [$this->header($id)->timing_total, $this->header($id)->unexplained_difference, (int) $this->header($id)->exception_count]);
        // An early payment cannot be parked as a timing item.
        $this->as('acc')->post(route('payments.reconciliations.lines.timing', [$id, $lateLine]), ['timing' => 0, 'note' => 'undo test', 'lock_version' => $this->lock('pay_reconciliations', $id)]);
        $this->as('acc')->post(route('payments.reconciliations.lines.timing', [$id, $lateLine]), ['timing' => 1, 'note' => 'Settles next business day', 'lock_version' => $this->lock('pay_reconciliations', $id)]);

        // Fees: a draft fee journal is not enough; it must be posted through the journal workflow.
        $this->submit('acc', $id)->assertSessionHasErrors('exceptions');
        $this->as('acc')->post(route('payments.reconciliations.fee-journal', $id), ['posting_date' => '2026-02-01'])->assertRedirect();
        $journal = (int) DB::table('acc_journal_entries')->where('source_module', 'payment_reconciliation')->where('source_id', $id)->value('id');
        $this->assertSame('1.7500', DB::table('acc_journal_entries')->where('id', $journal)->value('total_debit'));
        $this->as('acc')->post(route('payments.reconciliations.recompute', $id));
        $this->assertSame(1, (int) $this->header($id)->exception_count);
        $this->approveAndPost($journal);
        $this->submit('acc', $id)->assertSessionHasNoErrors();
        $this->approve('manager', $id)->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('reconciliation_clearances')->where('active_key', 'payment:' . $late)->count(), 'timing item not cleared yet');
        $this->assertSame(1, DB::table('reconciliation_clearances')->where('active_key', 'payment:' . $early)->count());

        // Next window: the carried item settles and clears exactly once.
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-LATE', 'time' => '2026-02-02 09:00:00', 'gross' => '25.0000']]),
            ['window_start' => '2026-02-02 00:00:00', 'window_end' => '2026-02-03 00:00:00'])->assertSessionHasNoErrors();
        $next = $this->lastId('pay_reconciliations');
        $this->assertSame(['S TP-LATE payment 25.0000 matched_carried'], $this->lineList($next));
        $this->assertSame(['25.0000', '25.0000', '0.0000', 0], [$this->header($next)->statement_gross, $this->header($next)->internal_total, $this->header($next)->unexplained_difference, (int) $this->header($next)->exception_count]);
        $this->submit('acc', $next)->assertSessionHasNoErrors();
        $this->approve('manager', $next)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('reconciliation_clearances')->where('active_key', 'payment:' . $late)->count());

        // The following window cannot carry or clear it again.
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-LATE', 'time' => '2026-02-03 09:00:00', 'gross' => '25.0000', 'ext' => 'again']]),
            ['window_start' => '2026-02-03 00:00:00', 'window_end' => '2026-02-04 00:00:00'])->assertSessionHasNoErrors();
        $this->assertSame(['S TP-LATE payment 25.0000 duplicate_across_imports'], $this->lineList($this->lastId('pay_reconciliations')));
    }

    public function test_historical_rows_stay_readable_and_unchanged(): void
    {
        $legacy = DB::table('pay_reconciliations')->insertGetId(['tenant_id' => $this->t->id, 'provider' => 'legacy', 'reconciliation_date' => '2025-12-31',
            'expected_amount' => '10.0000', 'settled_amount' => '10.0000', 'difference' => '0.0000', 'status' => 'completed',
            'prepared_by' => $this->u['acc']->id, 'created_at' => now(), 'updated_at' => now()]);
        $line = DB::table('pay_reconciliation_lines')->insertGetId(['tenant_id' => $this->t->id, 'reconciliation_id' => $legacy, 'provider_reference' => 'OLD-1',
            'provider_amount' => '10.0000', 'internal_amount' => '10.0000', 'difference' => '0.0000', 'match_status' => 'matched', 'created_at' => now(), 'updated_at' => now()]);
        $before = [DB::table('pay_reconciliations')->where('id', $legacy)->first(), DB::table('pay_reconciliation_lines')->where('id', $line)->first()];
        $this->as('owner')->get(route('payments.reconciliations.index'))->assertOk()->assertSee('legacy');
        $this->as('owner')->get(route('payments.reconciliations.show', $legacy))->assertOk()->assertSee('OLD-1')->assertSee('Historical');
        $this->as('owner')->post(route('payments.reconciliations.recompute', $legacy))->assertStatus(422);
        $this->as('owner')->post(route('payments.reconciliations.submit', $legacy), ['lock_version' => 0])->assertStatus(422);
        $this->assertEquals($before, [DB::table('pay_reconciliations')->where('id', $legacy)->first(), DB::table('pay_reconciliation_lines')->where('id', $line)->first()]);
    }
}
