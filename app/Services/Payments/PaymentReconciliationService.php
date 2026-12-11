<?php

namespace App\Services\Payments;

use App\Services\Accounting\DomainJournalService;
use App\Services\Reconciliation\ReconciliationScope;
use App\Services\Reconciliation\StatementParser;
use App\Support\Money\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Provider (mobile money / card) settlement reconciliation, Phase 5 workflow ("v1").
 *
 * The internal side is computed independently of the statement: every completed payment of the institution in
 * the reconciliation's authorised scope (one branch, or institution-wide), provider account (integration),
 * currency and direction whose completion time falls in the settlement window, plus timing items carried from
 * the previous approved window. Both sides are compared: statement-only and internal-only items are listed, as
 * are amount, currency, direction, date, status, scope, duplicate and ambiguous-reference exceptions.
 *
 * Importing a statement never settles or posts anything. Match status is always computed, never edited. The only
 * operator decisions are: rematch a statement line to another payment (all checks still apply), carry an
 * internal payment completed inside the cut-off grace period as a timing item, and record investigation notes.
 * Provider fees need a posted fee journal (maker/checker) before approval. Submission and approval recompute
 * under a row lock; approval also requires the evidence hash taken at submission, a different user from the
 * preparer and submitter, no blocking exception and a zero unexplained difference — a net-zero total with
 * exceptions is still refused. Approved versions are immutable; correction is by a superseding version.
 *
 * Historical rows (workflow NULL) stay readable but cannot be acted on.
 */
final class PaymentReconciliationService
{
    public const WORKFLOW = 'provider';
    public const EDITABLE = ['draft', 'returned'];

    public function __construct(
        private readonly PaymentsAccess $a,
        private readonly ReconciliationScope $scope,
        private readonly DomainJournalService $journals,
    ) {}

    /* ------------------------------------------------------------------ reads */

    public function visible(string $code = 'payments.reconciliations.view')
    {
        $this->a->view('payments.reconciliations.view');
        return $this->scope->headers(DB::table('pay_reconciliations')->where('tenant_id', $this->a->tenant()), $code);
    }

    public function find(int $id, string $code = 'payments.reconciliations.view'): object
    {
        $record = $this->visible($code)->where('id', $id)->first();
        if (!$record && $code !== 'payments.reconciliations.view') {
            // Visible but not actionable with this permission: refuse rather than pretend it does not exist.
            abort_if($this->visible()->where('id', $id)->exists(), 403, 'Insufficient permission for this reconciliation scope.');
        }
        abort_unless($record, 404);
        return $record;
    }

    public function lines(object $record)
    {
        return DB::table('pay_reconciliation_lines as l')
            ->leftJoin('pay_transactions as p', fn ($j) => $j->on('p.id', '=', 'l.payment_transaction_id')->on('p.tenant_id', '=', 'l.tenant_id'))
            ->where('l.tenant_id', $this->a->tenant())->where('l.reconciliation_id', $record->id)
            ->select('l.*', 'p.transaction_number', 'p.branch_id as payment_branch_id', 'p.completed_at as payment_completed_at');
    }

    /* ----------------------------------------------------------- preparation */

    /**
     * Imports a statement and prepares a draft reconciliation.
     *
     * @param array{integration_id:int,branch_id:?int,currency_code:string,direction:string,window_start:string,window_end:string,
     *   statement_timezone:string,cutoff_grace_minutes:int,source_evidence:string} $data
     */
    public function prepare(array $data, string $statement, ?string $fileName = null, ?int $supersedes = null): int
    {
        $this->a->transactionalTables(['pay_reconciliations', 'pay_reconciliation_lines', 'pay_reconciliation_imports', 'reconciliation_events', 'reconciliation_clearances']);
        $tenant = $this->a->tenant();
        $branch = $data['branch_id'] ?? null;
        $this->scope->authorize('payments.reconciliations.create', $branch);
        if ($branch !== null) {
            abort_unless(DB::table('branch_offices')->where('tenant_id', $tenant)->where('id', $branch)->exists(), 422, 'Unknown branch.');
        }
        $integration = DB::table('tenant_integrations')->where('tenant_id', $tenant)->where('id', (int) $data['integration_id'])->first();
        if (!$integration) {
            throw ValidationException::withMessages(['integration_id' => 'Select a provider account (integration) of this institution.']);
        }
        $tz = $data['statement_timezone'];
        $start = CarbonImmutable::parse($data['window_start'], $tz)->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::parse($data['window_end'], $tz)->setTimezone(config('app.timezone'));
        if ($end <= $start) {
            throw ValidationException::withMessages(['window_end' => 'The window must end after it starts.']);
        }
        $currency = strtoupper($data['currency_code']);
        $rows = StatementParser::provider($statement, $tz, $currency, $data['direction']);
        $hash = StatementParser::hash($statement);

        return DB::transaction(function () use ($data, $tenant, $branch, $integration, $tz, $start, $end, $currency, $rows, $hash, $fileName, $supersedes) {
            $replay = DB::table('pay_reconciliation_imports')->where('tenant_id', $tenant)->where('integration_id', $integration->id)
                ->where('content_sha256', $hash)->first();
            $previous = $supersedes ? DB::table('pay_reconciliations')->where('tenant_id', $tenant)->where('id', $supersedes)->lockForUpdate()->first() : null;
            if ($replay && (!$previous || (int) $previous->import_id !== (int) $replay->id)) {
                throw ValidationException::withMessages(['statement_lines' => "This statement was already imported (import #{$replay->id}, reconciliation #{$replay->reconciliation_id}). A replayed import is refused."]);
            }
            $overlap = DB::table('pay_reconciliations')->where('tenant_id', $tenant)->where('workflow', 'v1')
                ->where('integration_id', $integration->id)->where('currency_code', $currency)->where('direction', $data['direction'])
                ->where(fn ($q) => $branch === null ? $q->whereNull('branch_id') : $q->where('branch_id', $branch))
                ->whereNotIn('status', ['superseded'])->when($supersedes, fn ($q) => $q->where('id', '<>', $supersedes))
                ->where('window_start', '<', $end->format('Y-m-d H:i:s'))->where('window_end', '>', $start->format('Y-m-d H:i:s'))
                ->lockForUpdate()->value('id');
            if ($overlap) {
                throw ValidationException::withMessages(['window_start' => "Reconciliation #{$overlap} already covers part of this window for the same provider account, scope, currency and direction. Supersede it instead."]);
            }
            $importId = $replay ? (int) $replay->id : DB::table('pay_reconciliation_imports')->insertGetId([
                'tenant_id' => $tenant, 'reconciliation_id' => null, 'integration_id' => $integration->id, 'content_sha256' => $hash,
                'file_name' => $fileName ? mb_substr($fileName, 0, 255) : null, 'row_count' => count($rows),
                'source_evidence' => mb_substr($data['source_evidence'], 0, 500), 'statement_timezone' => $tz,
                'imported_by' => $this->scope->user(), 'imported_at' => now(),
            ]);
            $id = DB::table('pay_reconciliations')->insertGetId([
                'tenant_id' => $tenant, 'workflow' => 'v1', 'provider' => $integration->provider, 'reconciliation_date' => $end->setTimezone($tz)->toDateString(),
                'branch_id' => $branch, 'integration_id' => $integration->id, 'currency_code' => $currency, 'direction' => $data['direction'],
                'window_start' => $start->format('Y-m-d H:i:s'), 'window_end' => $end->format('Y-m-d H:i:s'), 'statement_timezone' => $tz,
                'cutoff_grace_minutes' => (int) $data['cutoff_grace_minutes'], 'import_id' => $importId,
                'version' => $previous ? (int) $previous->version + 1 : 1, 'supersedes_id' => $previous?->id,
                'expected_amount' => '0.0000', 'settled_amount' => '0.0000', 'difference' => '0.0000',
                'status' => 'draft', 'prepared_by' => $this->scope->user(), 'lock_version' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (!$replay) {
                DB::table('pay_reconciliation_imports')->where('id', $importId)->update(['reconciliation_id' => $id]);
            }
            $insert = [];
            foreach ($rows as $row) {
                $insert[] = ['tenant_id' => $tenant, 'reconciliation_id' => $id, 'import_id' => $importId, 'side' => 'statement',
                    'line_no' => $row['line_no'], 'provider_reference' => $row['reference'], 'external_id' => $row['external_id'],
                    'transaction_at' => $row['transaction_at'], 'entry_type' => $row['entry_type'], 'direction' => $row['direction'],
                    'currency_code' => $row['currency_code'], 'gross_amount' => $row['gross_amount'], 'fee_amount' => $row['fee_amount'],
                    'net_amount' => $row['net_amount'], 'provider_amount' => $row['gross_amount'], 'internal_amount' => '0.0000',
                    'difference' => $row['gross_amount'], 'match_status' => 'pending', 'row_sha256' => $row['row_sha256'],
                    'created_at' => now(), 'updated_at' => now()];
            }
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('pay_reconciliation_lines')->insert($chunk);
            }
            if ($previous) {
                // Rematch and timing decisions on the version being replaced are carried by line identity.
                $this->carryDecisions((int) $previous->id, $id);
                if (in_array($previous->status, self::EDITABLE, true) || $previous->status === 'submitted') {
                    DB::table('pay_reconciliations')->where('id', $previous->id)->update(['status' => 'superseded', 'superseded_by_id' => $id, 'updated_at' => now()]);
                    $this->scope->event(self::WORKFLOW, (int) $previous->id, 'superseded', 'Replaced by draft #' . $id);
                }
            }
            $this->scope->event(self::WORKFLOW, $id, $previous ? 'superseding_version_prepared' : 'prepared',
                'Import #' . $importId . ' (' . count($rows) . ' lines, sha256 ' . $hash . ')', ['supersedes' => $previous?->id]);
            $this->recompute($id);
            return $id;
        }, 3);
    }

    /** New version of an approved (or still open) reconciliation, from the same import or a corrected statement. */
    public function supersede(int $id, ?string $statement, ?string $fileName, string $reason): int
    {
        $record = $this->find($id, 'payments.reconciliations.create');
        abort_unless($record->workflow === 'v1', 422, 'Historical reconciliations cannot be superseded; prepare a new one.');
        abort_unless(in_array($record->status, ['approved', 'draft', 'returned'], true), 422, 'Only an approved, draft or returned reconciliation can be superseded.');
        abort_if($record->superseded_by_id && DB::table('pay_reconciliations')->where('id', $record->superseded_by_id)->where('status', '<>', 'superseded')->exists(),
            422, 'A superseding version already exists.');
        $import = DB::table('pay_reconciliation_imports')->where('tenant_id', $this->a->tenant())->where('id', $record->import_id)->first();
        $text = $statement ?? $this->importText($record);
        $data = ['integration_id' => (int) $record->integration_id, 'branch_id' => $record->branch_id === null ? null : (int) $record->branch_id,
            'currency_code' => $record->currency_code, 'direction' => $record->direction,
            'window_start' => CarbonImmutable::parse($record->window_start, config('app.timezone'))->setTimezone($record->statement_timezone)->format('Y-m-d H:i:s'),
            'window_end' => CarbonImmutable::parse($record->window_end, config('app.timezone'))->setTimezone($record->statement_timezone)->format('Y-m-d H:i:s'),
            'statement_timezone' => $record->statement_timezone, 'cutoff_grace_minutes' => (int) $record->cutoff_grace_minutes,
            'source_evidence' => ($import->source_evidence ?? 'statement') . ' — superseding: ' . $reason];
        $new = $this->prepare($data, $text, $fileName ?? $import?->file_name, $id);
        $this->scope->event(self::WORKFLOW, $id, 'supersession_started', $reason, ['new_version' => $new]);
        return $new;
    }

    /** Rebuilds the import text from its stored immutable lines (used when a version reuses the same import). */
    private function importText(object $record): string
    {
        $rows = DB::table('pay_reconciliation_lines')->where('tenant_id', $this->a->tenant())->where('reconciliation_id', $record->id)
            ->where('side', 'statement')->orderBy('line_no')->get();
        $tz = $record->statement_timezone;
        $out = "reference,transaction_time,type,direction,currency,gross_amount,fee_amount,net_amount,external_id\n";
        foreach ($rows as $r) {
            $time = $r->transaction_at ? CarbonImmutable::parse($r->transaction_at, config('app.timezone'))->setTimezone($tz)->format('Y-m-d H:i:s') : '';
            $out .= implode(',', [$r->provider_reference, $time, $r->entry_type, $r->direction, $r->currency_code, $r->gross_amount, $r->fee_amount, $r->net_amount, $r->external_id ?? '']) . "\n";
        }
        return $out;
    }

    private function carryDecisions(int $from, int $to): void
    {
        $tenant = $this->a->tenant();
        $old = DB::table('pay_reconciliation_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $from)->whereNotNull('resolution')->get();
        foreach ($old as $line) {
            if ($line->side === 'statement') {
                DB::table('pay_reconciliation_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $to)->where('side', 'statement')
                    ->where('row_sha256', $line->row_sha256)->where('line_no', $line->line_no)
                    ->update(['resolution' => $line->resolution, 'resolution_reference' => $line->resolution_reference, 'resolution_note' => $line->resolution_note,
                        'resolved_by' => $line->resolved_by, 'resolved_at' => $line->resolved_at, 'investigation_note' => $line->investigation_note]);
            } else {
                DB::table('pay_reconciliation_lines')->insert(['tenant_id' => $tenant, 'reconciliation_id' => $to, 'side' => 'internal',
                    'payment_transaction_id' => $line->payment_transaction_id, 'provider_reference' => $line->provider_reference,
                    'provider_amount' => '0.0000', 'internal_amount' => $line->internal_amount, 'difference' => '0.0000', 'match_status' => 'pending',
                    'resolution' => $line->resolution, 'resolution_note' => $line->resolution_note, 'resolved_by' => $line->resolved_by,
                    'resolved_at' => $line->resolved_at, 'investigation_note' => $line->investigation_note, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /* ------------------------------------------------------------- matching */

    /**
     * Recomputes every computed column and total from the immutable statement lines and the live internal
     * population. Callers hold (or this takes) the header lock.
     *
     * @return array{hash:string,exceptions:int,unexplained:string,fees:string}
     */
    public function recompute(int $id): array
    {
        $tenant = $this->a->tenant();
        return DB::transaction(function () use ($id, $tenant) {
            $h = DB::table('pay_reconciliations')->where('tenant_id', $tenant)->where('id', $id)->lockForUpdate()->first();
            abort_unless($h && $h->workflow === 'v1', 404);
            abort_unless(in_array($h->status, ['draft', 'returned', 'submitted'], true), 422, 'Approved and superseded reconciliations are immutable.');
            $grace = CarbonImmutable::parse($h->window_end)->subMinutes((int) $h->cutoff_grace_minutes);
            $branches = $h->branch_id !== null ? [(int) $h->branch_id] : DB::table('branch_offices')->where('tenant_id', $tenant)->pluck('id')->map(fn ($v) => (int) $v)->all();
            $inScope = fn (?int $b) => $b !== null && in_array($b, $branches, true);

            // Independent internal population: window + timing items carried from the previous approved window.
            $population = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('integration_id', $h->integration_id)
                ->where('currency_code', $h->currency_code)->where('direction', $h->direction)->where('status', 'completed')
                ->whereIn('branch_id', $branches ?: [0])
                ->where('completed_at', '>=', $h->window_start)->where('completed_at', '<', $h->window_end)
                ->lockForUpdate()->get()->keyBy('id');
            $carried = $this->carriedIn($h);
            foreach (DB::table('pay_transactions')->where('tenant_id', $tenant)->whereIn('id', array_keys($carried) ?: [0])->lockForUpdate()->get() as $p) {
                $population->put($p->id, $p);
            }

            $lines = DB::table('pay_reconciliation_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->orderBy('side')->orderBy('line_no')->orderBy('id')->get();
            $statement = $lines->where('side', 'statement');
            $used = [];
            $seenRefs = [];
            $otherRefs = $this->referencesElsewhere($h, $statement);
            $feeTotal = '0.0000';
            $stmtTotal = '0.0000';
            foreach ($statement as $line) {
                $status = 'matched';
                $paymentId = null;
                $internal = '0.0000';
                $refKey = $line->entry_type . '|' . $line->provider_reference;
                $feeTotal = Decimal::fmt(Decimal::add($feeTotal, $line->entry_type === 'fee' ? $line->gross_amount : $line->fee_amount));
                if ($line->entry_type !== 'fee') {
                    $stmtTotal = Decimal::fmt(Decimal::add($stmtTotal, $line->gross_amount));
                }
                if ($line->entry_type === 'fee') {
                    $status = 'fee';
                } elseif (isset($seenRefs[$refKey])) {
                    $status = 'duplicate_in_import';
                } elseif (isset($otherRefs[$refKey])) {
                    $status = 'duplicate_across_imports';
                } elseif (!Decimal::eq(Decimal::sub($line->gross_amount, $line->fee_amount), $line->net_amount) && !Decimal::eq($line->gross_amount, $line->net_amount)) {
                    $status = 'net_mismatch';
                } else {
                    if ($line->resolution === 'rematched') {
                        $candidates = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', (int) $line->resolution_reference)->get();
                    } else {
                        $candidates = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('integration_id', $h->integration_id)
                            ->where('provider_reference', $line->provider_reference)->limit(3)->get();
                    }
                    if ($candidates->count() > 1) {
                        $status = 'ambiguous_reference';
                    } elseif ($candidates->isEmpty()) {
                        $status = 'statement_only';
                    } else {
                        $p = $candidates->first();
                        if (!$inScope((int) $p->branch_id)) {
                            $status = 'out_of_scope';
                        } else {
                            $paymentId = (int) $p->id;
                            $internal = Decimal::fmt($p->amount);
                            if (isset($used[$p->id])) {
                                $status = 'duplicate_in_import';
                            } elseif (strtoupper($p->currency_code) !== strtoupper($line->currency_code) || strtoupper($line->currency_code) !== $h->currency_code) {
                                $status = 'currency_mismatch';
                            } elseif ($p->direction !== $line->direction || $line->direction !== $h->direction) {
                                $status = 'direction_mismatch';
                            } elseif ($line->entry_type === 'reversal') {
                                $status = $p->status === 'reversed' ? 'matched' : 'reversal_unrecorded';
                            } elseif ($line->entry_type === 'refund' && $p->purpose !== 'payment_refund') {
                                $status = 'type_mismatch';
                            } elseif ($p->status !== 'completed') {
                                $status = 'status_mismatch';
                            } elseif (!$population->has($p->id)) {
                                $status = 'date_mismatch';
                            } elseif ($line->transaction_at !== null && ($line->transaction_at < $h->window_start || $line->transaction_at >= $h->window_end)) {
                                $status = 'date_mismatch';
                            } elseif (!Decimal::eq($p->amount, $line->gross_amount)) {
                                $status = 'amount_mismatch';
                            } else {
                                $status = isset($carried[$p->id]) ? 'matched_carried' : 'matched';
                            }
                            $used[$p->id] = true;
                        }
                    }
                }
                $seenRefs[$refKey] = true;
                $exception = in_array($status, ['matched', 'matched_carried', 'fee'], true) ? null : $status;
                DB::table('pay_reconciliation_lines')->where('id', $line->id)->update([
                    'payment_transaction_id' => $paymentId, 'internal_amount' => $internal,
                    'difference' => Decimal::fmt(Decimal::sub($line->gross_amount, $internal)), 'match_status' => $status,
                    'exception' => $exception, 'updated_at' => now(),
                ]);
            }

            // Internal-only side, keyed by payment, keeping investigation notes and timing decisions.
            $existing = $lines->where('side', 'internal')->keyBy('payment_transaction_id');
            $timingTotal = '0.0000';
            $internalTotal = '0.0000';
            foreach ($population as $p) {
                $internalTotal = Decimal::fmt(Decimal::add($internalTotal, $p->amount));
                if (isset($used[$p->id])) {
                    if ($existing->has($p->id)) {
                        $row = $existing->get($p->id);
                        $this->scope->event(self::WORKFLOW, $id, 'internal_item_matched', $row->investigation_note, ['payment_id' => $p->id], (int) $row->id);
                        DB::table('pay_reconciliation_lines')->where('id', $row->id)->delete();
                    }
                    continue;
                }
                $row = $existing->get($p->id);
                $isCarried = isset($carried[$p->id]);
                $eligible = !$isCarried && CarbonImmutable::parse($p->completed_at) >= $grace;
                $timing = $row && $row->resolution === 'timing' && $eligible;
                $status = $isCarried ? 'carried_unsettled' : 'internal_only';
                if ($timing) {
                    $timingTotal = Decimal::fmt(Decimal::add($timingTotal, $p->amount));
                }
                $values = ['provider_reference' => $p->provider_reference, 'internal_amount' => Decimal::fmt($p->amount), 'provider_amount' => '0.0000',
                    'difference' => Decimal::fmt(Decimal::sub('0', $p->amount)), 'currency_code' => $p->currency_code, 'direction' => $p->direction,
                    'transaction_at' => $p->completed_at, 'match_status' => $timing ? 'timing' : $status, 'exception' => $timing ? null : $status,
                    'resolution' => $timing ? 'timing' : ($row && $row->resolution === 'timing' ? null : $row?->resolution),
                    'carried_from_line_id' => $carried[$p->id] ?? null, 'updated_at' => now()];
                if ($row) {
                    DB::table('pay_reconciliation_lines')->where('id', $row->id)->update($values);
                } else {
                    DB::table('pay_reconciliation_lines')->insert($values + ['tenant_id' => $tenant, 'reconciliation_id' => $id, 'side' => 'internal',
                        'payment_transaction_id' => $p->id, 'created_at' => now()]);
                }
            }
            foreach ($existing as $pid => $row) {
                if (!$population->has($pid)) {
                    $this->scope->event(self::WORKFLOW, $id, 'internal_item_left_population', $row->investigation_note, ['payment_id' => $pid], (int) $row->id);
                    DB::table('pay_reconciliation_lines')->where('id', $row->id)->delete();
                }
            }

            // Fees need a posted fee journal of exactly the total before approval.
            $feeJournal = $this->feeJournal($h);
            $feesBooked = Decimal::isZero($feeTotal) || ($feeJournal && $feeJournal->status === 'posted' && !$feeJournal->reversed_by_id && Decimal::eq($feeJournal->total_debit, $feeTotal));
            DB::table('pay_reconciliation_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->where('match_status', 'fee')
                ->update(['exception' => $feesBooked ? null : 'fee_unjournalled', 'journal_entry_id' => $feeJournal?->id]);

            $unexplained = Decimal::fmt(Decimal::sub($stmtTotal, Decimal::sub($internalTotal, $timingTotal)));
            $exceptions = DB::table('pay_reconciliation_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->whereNotNull('exception')->count();
            $statementNet = Decimal::fmt(Decimal::add('0', ...($statement->where('entry_type', '!=', 'fee')->pluck('net_amount')->all() ?: ['0'])));
            DB::table('pay_reconciliations')->where('id', $id)->update([
                'expected_amount' => $internalTotal, 'settled_amount' => $stmtTotal, 'difference' => $unexplained,
                'statement_gross' => $stmtTotal, 'statement_fees' => $feeTotal, 'statement_net' => $statementNet,
                'internal_total' => $internalTotal, 'timing_total' => $timingTotal, 'unexplained_difference' => $unexplained,
                'exception_count' => $exceptions, 'updated_at' => now(),
            ]);
            $hash = $this->evidenceHash($id, $population, $feeJournal);
            return ['hash' => $hash, 'exceptions' => $exceptions, 'unexplained' => $unexplained, 'fees' => $feeTotal];
        }, 3);
    }

    /** @return array<int,int> payment id => carried line id, from the previous approved window */
    private function carriedIn(object $h): array
    {
        $prev = DB::table('pay_reconciliations')->where('tenant_id', $h->tenant_id)->where('workflow', 'v1')->where('status', 'approved')
            ->where('integration_id', $h->integration_id)->where('currency_code', $h->currency_code)->where('direction', $h->direction)
            ->where(fn ($q) => $h->branch_id === null ? $q->whereNull('branch_id') : $q->where('branch_id', $h->branch_id))
            ->where('window_end', $h->window_start)->orderByDesc('id')->first();
        if (!$prev) {
            return [];
        }
        return DB::table('pay_reconciliation_lines')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $prev->id)
            ->where('side', 'internal')->where('resolution', 'timing')->pluck('id', 'payment_transaction_id')
            ->mapWithKeys(fn ($line, $pid) => [(int) $pid => (int) $line])->all();
    }

    /** Statement references already present in another live reconciliation of this provider account. */
    private function referencesElsewhere(object $h, $statement): array
    {
        $refs = $statement->pluck('provider_reference')->unique()->values()->all();
        if (!$refs) {
            return [];
        }
        $chain = $this->chain($h);
        $rows = DB::table('pay_reconciliation_lines as l')->join('pay_reconciliations as r', 'r.id', '=', 'l.reconciliation_id')
            ->where('l.tenant_id', $h->tenant_id)->where('r.tenant_id', $h->tenant_id)->where('r.workflow', 'v1')
            ->where('r.integration_id', $h->integration_id)->whereNotIn('r.id', $chain)->where('r.status', '<>', 'superseded')
            ->where('l.side', 'statement')->whereIn('l.provider_reference', $refs)->get(['l.entry_type', 'l.provider_reference']);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->entry_type . '|' . $r->provider_reference] = true;
        }
        return $out;
    }

    /** @return list<int> this reconciliation and every version it supersedes */
    private function chain(object $h): array
    {
        $ids = [(int) $h->id];
        $next = $h->supersedes_id;
        while ($next && !in_array((int) $next, $ids, true)) {
            $ids[] = (int) $next;
            $next = DB::table('pay_reconciliations')->where('tenant_id', $h->tenant_id)->where('id', $next)->value('supersedes_id');
        }
        return $ids;
    }

    private function feeJournal(object $h): ?object
    {
        return DB::table('acc_journal_entries')->where('tenant_id', $h->tenant_id)->where('source_module', 'payment_reconciliation')
            ->where('source_type', 'pay_reconciliation')->whereIn('source_id', $this->chain($h))->whereNull('reversed_by_id')
            ->orderByDesc('id')->first();
    }

    private function evidenceHash(int $id, $population, ?object $feeJournal): string
    {
        $tenant = $this->a->tenant();
        $h = DB::table('pay_reconciliations')->where('id', $id)->first();
        $lines = DB::table('pay_reconciliation_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $id)
            ->orderBy('side')->orderBy('line_no')->orderBy('payment_transaction_id')
            ->get(['side', 'line_no', 'provider_reference', 'row_sha256', 'payment_transaction_id', 'internal_amount', 'match_status', 'exception', 'resolution', 'resolution_reference']);
        $pop = $population->sortKeys()->map(fn ($p) => [$p->id, Decimal::fmt($p->amount), $p->status, (string) $p->completed_at, (string) $p->updated_at, $p->provider_reference, $p->branch_id])->values();
        return hash('sha256', json_encode([
            [$h->integration_id, $h->branch_id, $h->currency_code, $h->direction, $h->window_start, $h->window_end, $h->import_id, $h->cutoff_grace_minutes],
            $lines, $pop, $feeJournal ? [$feeJournal->id, $feeJournal->status, $feeJournal->total_debit] : null,
        ], JSON_THROW_ON_ERROR));
    }

    /* --------------------------------------------------- investigation steps */

    /** Locks an editable v1 header the caller may act on with $code; checks the screen's lock version. */
    private function editable(int $id, string $code, ?int $lockVersion = null, array $statuses = self::EDITABLE): object
    {
        $visible = $this->find($id, $code);
        $h = DB::table('pay_reconciliations')->where('tenant_id', $this->a->tenant())->where('id', $visible->id)->lockForUpdate()->first();
        abort_unless($h->workflow === 'v1', 422, 'Historical reconciliations are read-only.');
        if ($lockVersion !== null && (int) $h->lock_version !== $lockVersion) {
            abort(409, 'The reconciliation changed since you opened it. Reload and try again.');
        }
        abort_unless(in_array($h->status, $statuses, true), 422, 'This reconciliation is not in a state that allows this action.');
        return $h;
    }

    private function touch(int $id): void
    {
        DB::table('pay_reconciliations')->where('id', $id)->update(['lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
    }

    private function line(object $h, int $lineId): object
    {
        $line = DB::table('pay_reconciliation_lines')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)->where('id', $lineId)->lockForUpdate()->first();
        abort_unless($line, 404);
        return $line;
    }

    public function assign(int $id, int $userId, ?string $note): void
    {
        DB::transaction(function () use ($id, $userId, $note) {
            $h = $this->editable($id, 'payments.reconciliations.create', null, ['draft', 'returned', 'submitted']);
            $this->assertInvestigator($userId, $h);
            DB::table('pay_reconciliations')->where('id', $h->id)->update(['assigned_to' => $userId]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'assigned', $note, ['assigned_to' => $userId]);
        }, 3);
    }

    public function investigate(int $id, int $lineId, string $note, ?int $assignee): void
    {
        DB::transaction(function () use ($id, $lineId, $note, $assignee) {
            $h = $this->editable($id, 'payments.reconciliations.investigate', null, ['draft', 'returned', 'submitted']);
            $line = $this->line($h, $lineId);
            if ($assignee) {
                $this->assertInvestigator($assignee, $h);
            }
            $stamp = now()->format('Y-m-d H:i') . ' #' . $this->scope->user() . ': ' . trim($note);
            DB::table('pay_reconciliation_lines')->where('id', $line->id)->update([
                'investigation_note' => trim(($line->investigation_note ? $line->investigation_note . "\n" : '') . $stamp),
                'assigned_to' => $assignee ?? $line->assigned_to, 'updated_at' => now(),
            ]);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'investigation_note', $note, array_filter(['assigned_to' => $assignee]), (int) $line->id);
        }, 3);
    }

    /** Links a statement line to another payment; the recompute applies every check to the new pair. */
    public function rematch(int $id, int $lineId, ?int $paymentId, string $note, int $lockVersion): void
    {
        DB::transaction(function () use ($id, $lineId, $paymentId, $note, $lockVersion) {
            $h = $this->editable($id, 'payments.reconciliations.create', $lockVersion);
            $line = $this->line($h, $lineId);
            abort_unless($line->side === 'statement' && $line->entry_type !== 'fee', 422, 'Only statement payment lines can be rematched.');
            if ($paymentId !== null) {
                $p = DB::table('pay_transactions')->where('tenant_id', $h->tenant_id)->where('id', $paymentId)->first();
                abort_unless($p && (int) $p->integration_id === (int) $h->integration_id
                    && ($h->branch_id === null || (int) $p->branch_id === (int) $h->branch_id), 422, 'Select a payment of this provider account in the reconciliation scope.');
            }
            DB::table('pay_reconciliation_lines')->where('id', $line->id)->update([
                'resolution' => $paymentId ? 'rematched' : null, 'resolution_reference' => $paymentId ? (string) $paymentId : null,
                'resolution_note' => $note, 'resolved_by' => $this->scope->user(), 'resolved_at' => now(), 'updated_at' => now(),
            ]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, $paymentId ? 'rematched' : 'rematch_removed', $note, ['payment_id' => $paymentId], (int) $line->id);
            $this->recompute((int) $h->id);
        }, 3);
    }

    /** Carries an internal payment completed within the cut-off grace period to the next window. */
    public function markTiming(int $id, int $lineId, bool $timing, string $note, int $lockVersion): void
    {
        DB::transaction(function () use ($id, $lineId, $timing, $note, $lockVersion) {
            $h = $this->editable($id, 'payments.reconciliations.create', $lockVersion);
            $line = $this->line($h, $lineId);
            abort_unless($line->side === 'internal', 422, 'Only internal-only payments can be carried as timing items.');
            if ($timing) {
                $grace = CarbonImmutable::parse($h->window_end)->subMinutes((int) $h->cutoff_grace_minutes);
                abort_unless($line->carried_from_line_id === null && CarbonImmutable::parse($line->transaction_at) >= $grace, 422,
                    'Only a payment completed within the cut-off grace period before the window end can be carried, and only once.');
            }
            DB::table('pay_reconciliation_lines')->where('id', $line->id)->update([
                'resolution' => $timing ? 'timing' : null, 'resolution_note' => $note, 'resolved_by' => $this->scope->user(), 'resolved_at' => now(),
            ]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, $timing ? 'timing_item' : 'timing_removed', $note, ['payment_id' => $line->payment_transaction_id], (int) $line->id);
            $this->recompute((int) $h->id);
        }, 3);
    }

    /** Drafts the provider fee journal (maker); it must be approved and posted through the journal workflow. */
    public function draftFeeJournal(int $id, string $postingDate): int
    {
        $h = $this->find($id, 'payments.reconciliations.create');
        abort_unless($h->workflow === 'v1' && in_array($h->status, self::EDITABLE, true), 422, 'Fees are journalised while the reconciliation is open.');
        abort_unless(Decimal::isPositive($h->statement_fees ?? '0'), 422, 'This statement has no fees.');
        $branch = $h->branch_id ?? DB::table('pay_transactions')->where('tenant_id', $h->tenant_id)->where('integration_id', $h->integration_id)->value('branch_id');
        abort_unless($branch, 422, 'Choose a branch-scoped reconciliation to journalise fees.');
        $config = DB::table('tenant_integrations')->where('tenant_id', $h->tenant_id)->where('id', $h->integration_id)->value('configuration');
        $config = is_string($config) ? json_decode($config, true) : $config;
        $clearing = is_array($config) ? ($config['clearing_gl_account_id'] ?? null) : null;
        $journal = $this->journals->draft([
            'source_module' => 'payment_reconciliation', 'source_type' => 'pay_reconciliation', 'source_id' => (int) $h->id,
            'event' => 'payment.provider_fee', 'branch_id' => (int) $branch, 'amount' => (string) $h->statement_fees,
            'currency' => (string) $h->currency_code, 'posting_date' => $postingDate,
            'description' => 'Provider fees, ' . $h->provider . ' reconciliation #' . $h->id, 'overrides' => array_filter(['channel' => $clearing ? (int) $clearing : null]),
            'prefix' => 'PRF',
        ]);
        $this->scope->event(self::WORKFLOW, (int) $h->id, 'fee_journal_drafted', null, ['journal_entry_id' => $journal]);
        return $journal;
    }

    private function assertInvestigator(int $userId, object $h): void
    {
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        $ok = $h->branch_id === null
            ? $resolver->allowsInstitutionWide($h->tenant_id, $userId, 'payments.reconciliations.investigate')
            : $resolver->allows($h->tenant_id, $userId, 'payments.reconciliations.investigate', (int) $h->branch_id);
        if (!$ok) {
            throw ValidationException::withMessages(['assigned_to' => 'Assign an active user who may investigate reconciliations in this scope.']);
        }
    }

    /* ------------------------------------------------------- maker / checker */

    public function submit(int $id, int $lockVersion): void
    {
        DB::transaction(function () use ($id, $lockVersion) {
            $h = $this->editable($id, 'payments.reconciliations.create', $lockVersion);
            $result = $this->recompute((int) $h->id);
            $this->assertClean($result);
            DB::table('pay_reconciliations')->where('id', $h->id)->update([
                'status' => 'submitted', 'submitted_by' => $this->scope->user(), 'submitted_at' => now(), 'evidence_sha256' => $result['hash'],
                'returned_by' => null, 'returned_at' => null,
            ]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'submitted', null, ['evidence_sha256' => $result['hash']]);
        }, 3);
    }

    public function returnForCorrection(int $id, string $reason, int $lockVersion): void
    {
        DB::transaction(function () use ($id, $reason, $lockVersion) {
            $h = $this->editable($id, 'payments.reconciliations.approve', $lockVersion, ['submitted']);
            abort_if($this->scope->user() === (int) $h->submitted_by, 403, 'The submitter cannot return their own submission.');
            DB::table('pay_reconciliations')->where('id', $h->id)->update([
                'status' => 'returned', 'returned_by' => $this->scope->user(), 'returned_at' => now(), 'return_reason' => $reason, 'evidence_sha256' => null,
            ]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'returned', $reason);
        }, 3);
    }

    public function approve(int $id, int $lockVersion): void
    {
        $this->a->transactionalTables(['pay_reconciliations', 'pay_reconciliation_lines', 'reconciliation_clearances', 'reconciliation_events']);
        DB::transaction(function () use ($id, $lockVersion) {
            $h = $this->editable($id, 'payments.reconciliations.approve', $lockVersion, ['submitted']);
            $me = $this->scope->user();
            abort_if($me === (int) $h->prepared_by || $me === (int) $h->submitted_by, 403, 'Independent approval: the preparer or submitter cannot approve.');
            $result = $this->recompute((int) $h->id);
            if (!hash_equals((string) $h->evidence_sha256, $result['hash'])) {
                throw ValidationException::withMessages(['evidence' => 'The evidence changed after submission (payments, statement decisions or fee journal). Return it for correction and resubmit.']);
            }
            $this->assertClean($result);
            $lines = DB::table('pay_reconciliation_lines')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)->get();
            $items = [];
            foreach ($lines as $l) {
                if ($l->side === 'statement' && in_array($l->match_status, ['matched', 'matched_carried'], true)) {
                    $items[] = ['payment', (int) $l->payment_transaction_id];
                }
                if ($l->side === 'statement') {
                    $items[] = ['provider_line', $this->lineKey($h, $l)];
                }
            }
            if ($h->supersedes_id) {
                $old = DB::table('pay_reconciliations')->where('tenant_id', $h->tenant_id)->where('id', $h->supersedes_id)->lockForUpdate()->first();
                if ($old && $old->status === 'approved') {
                    DB::table('pay_reconciliations')->where('id', $old->id)->update(['status' => 'superseded', 'superseded_by_id' => $h->id, 'updated_at' => now()]);
                    $this->scope->release(self::WORKFLOW, (int) $old->id);
                    $this->scope->event(self::WORKFLOW, (int) $old->id, 'superseded', 'Replaced by approved version #' . $h->id);
                }
            }
            try {
                $this->scope->clear(self::WORKFLOW, (int) $h->id, $items);
            } catch (QueryException $e) {
                throw ValidationException::withMessages(['evidence' => 'A payment or statement line in this reconciliation is already cleared by another approved reconciliation.']);
            }
            DB::table('pay_reconciliations')->where('id', $h->id)->update(['status' => 'approved', 'approved_by' => $me, 'approved_at' => now()]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'approved', null, ['evidence_sha256' => $result['hash']]);
        }, 3);
    }

    /** Stable numeric identity for a statement line across imports: (integration, type, reference). */
    private function lineKey(object $h, object $l): int
    {
        return (int) hexdec(substr(hash('sha256', $h->integration_id . '|' . $l->entry_type . '|' . $l->provider_reference), 0, 15));
    }

    private function assertClean(array $result): void
    {
        if ($result['exceptions'] > 0 || !Decimal::isZero($result['unexplained'])) {
            throw ValidationException::withMessages(['exceptions' => "{$result['exceptions']} unresolved exception(s), unexplained difference {$result['unexplained']}. Every exception must be resolved by matching, correction or a supported timing item; a zero net total does not explain individual differences."]);
        }
    }

    /* --------------------------------------------------------------- export */

    public function export(int $id): string
    {
        $h = $this->find($id, 'payments.reconciliations.export');
        abort_unless($h->workflow === 'v1' && in_array($h->status, ['approved', 'superseded'], true), 422, 'Only signed-off (approved) reconciliations can be exported.');
        $users = DB::table('sys_users')->whereIn('id', array_filter([$h->prepared_by, $h->submitted_by, $h->approved_by]))->pluck('name', 'id');
        $import = DB::table('pay_reconciliation_imports')->where('tenant_id', $h->tenant_id)->where('id', $h->import_id)->first();
        $csv = ReconciliationScope::csvRow(['Provider reconciliation', $h->id, 'version', $h->version, 'status', $h->status]);
        foreach ([
            'provider' => $h->provider, 'integration_id' => $h->integration_id, 'branch_id' => $h->branch_id ?? 'institution-wide',
            'currency' => $h->currency_code, 'direction' => $h->direction, 'statement_timezone' => $h->statement_timezone,
            'window_start_utc' => $h->window_start, 'window_end_utc' => $h->window_end, 'cutoff_grace_minutes' => $h->cutoff_grace_minutes,
            'import_id' => $h->import_id, 'import_sha256' => $import?->content_sha256, 'source_evidence' => $import?->source_evidence,
            'statement_gross' => $h->statement_gross, 'statement_fees' => $h->statement_fees, 'statement_net' => $h->statement_net,
            'internal_total' => $h->internal_total, 'timing_total' => $h->timing_total, 'unexplained_difference' => $h->unexplained_difference,
            'prepared_by' => $users[$h->prepared_by] ?? $h->prepared_by, 'submitted_by' => $users[$h->submitted_by] ?? $h->submitted_by,
            'submitted_at' => $h->submitted_at, 'approved_by' => $users[$h->approved_by] ?? $h->approved_by, 'approved_at' => $h->approved_at,
            'evidence_sha256' => $h->evidence_sha256, 'supersedes' => $h->supersedes_id, 'superseded_by' => $h->superseded_by_id,
        ] as $k => $v) {
            $csv .= ReconciliationScope::csvRow([$k, $v]);
        }
        $csv .= ReconciliationScope::csvRow(['line_id', 'side', 'line_no', 'reference', 'external_id', 'type', 'direction', 'currency', 'transaction_at_utc',
            'gross', 'fee', 'net', 'payment_number', 'internal_amount', 'difference', 'match_status', 'exception', 'resolution', 'resolution_note', 'investigation_note']);
        foreach ($this->lines($h)->orderBy('l.side', 'desc')->orderBy('l.line_no')->orderBy('l.id')->get() as $l) {
            $csv .= ReconciliationScope::csvRow([$l->id, $l->side, $l->line_no, $l->provider_reference, $l->external_id, $l->entry_type, $l->direction, $l->currency_code,
                $l->transaction_at, $l->gross_amount, $l->fee_amount, $l->net_amount, $l->transaction_number, $l->internal_amount, $l->difference,
                $l->match_status, $l->exception, $l->resolution, $l->resolution_note, $l->investigation_note]);
        }
        $csv .= ReconciliationScope::csvRow(['event_id', 'event', 'actor_id', 'at', 'note']);
        foreach ($this->scope->events(self::WORKFLOW, (int) $h->id) as $e) {
            $csv .= ReconciliationScope::csvRow([$e->id, $e->event, $e->actor_id, $e->created_at, $e->note]);
        }
        return ReconciliationScope::sign($csv);
    }
}
