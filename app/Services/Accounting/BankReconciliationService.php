<?php
namespace App\Services\Accounting;

use App\Models\Accounting\AccBankReconciliation;
use App\Services\Reconciliation\ReconciliationScope;
use App\Services\Reconciliation\StatementParser;
use App\Support\Money\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bank reconciliation, Phase 5 workflow ("v1").
 *
 * Sign conventions (all amounts exact, four decimals):
 *   Statement: credit = money into the account (deposit, interest), debit = money out (payment, fee).
 *              statement closing = statement opening + credits - debits (validated on import).
 *   Book:      the bank account's mapped GL account (an asset), posted journal lines of the account's branch and
 *              currency. book opening = sum(debit - credit) posted before the period; book closing = book opening
 *              + sum(debit - credit) posted in the period.
 *   A statement credit matches a book debit of the same amount; a statement debit matches a book credit.
 *   deposits in transit  = unmatched book debits (in the period or carried from earlier periods)
 *   outstanding payments = unmatched book credits (in the period or carried)
 *   unrecorded bank debits / credits = unmatched statement debits / credits (fees, interest, unknown items)
 *   adjusted bank closing = statement closing + deposits in transit - outstanding payments
 *   adjusted book closing = book closing - unrecorded bank debits + unrecorded bank credits
 *
 * Approval needs adjusted bank = adjusted book AND no exception: every statement line must be matched to a posted
 * book line. Fees and interest are booked by drafting an adjustment journal here, which then goes through the
 * normal maker/checker journal workflow; nothing is ever balanced by a plug. Deposits in transit and outstanding
 * payments are timing items: they are carried into the next period until a statement line clears them, and the
 * clearance index lets a journal line be cleared exactly once.
 */
final class BankReconciliationService
{
    public const WORKFLOW = 'bank';
    public const EDITABLE = ['draft', 'returned'];

    public function __construct(
        private readonly BankingAccess $access,
        private readonly ReconciliationScope $scope,
        private readonly DomainJournalService $journals,
    ) {}

    /* ---------------------------------------------------------------- reads */

    public function query(Request $request)
    {
        $this->access->view('accounting.bank_reconciliations.view');
        $branches = $this->scope->branches('accounting.bank_reconciliations.view');
        $q = AccBankReconciliation::query()->where('tenant_id', $this->access->tenantId())
            ->whereHas('bankAccount', fn ($b) => $b->where('tenant_id', $this->access->tenantId())->whereIn('branch_id', $branches ?: [0]))
            ->with(['bankAccount:id,account_name,bank_name,branch_id,currency_code']);
        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $q->whereHas('bankAccount', fn ($b) => $b->where(fn ($x) => $x->where('bank_name', 'like', "%{$term}%")->orWhere('account_name', 'like', "%{$term}%")));
        }
        if ($request->filled('status')) $q->where('status', $request->query('status'));
        if ($request->filled('bank_account_id')) $q->where('bank_account_id', (int) $request->query('bank_account_id'));
        if ($request->filled('branch_id')) $q->whereHas('bankAccount', fn ($b) => $b->where('branch_id', (int) $request->query('branch_id')));
        return BankingDateFilter::overlap($q, 'period_start', 'period_end', BankingDateFilter::resolve($request));
    }

    /** Header visible to the user with $code in the bank account's branch. */
    public function header(int $id, string $code = 'accounting.bank_reconciliations.view', bool $lock = false): object
    {
        $this->access->view('accounting.bank_reconciliations.view');
        $q = DB::table('acc_bank_reconciliations as r')->join('acc_bank_accounts as b', fn ($j) => $j->on('b.id', '=', 'r.bank_account_id')->on('b.tenant_id', '=', 'r.tenant_id'))
            ->where('r.tenant_id', $this->access->tenantId())->where('r.id', $id)
            ->whereIn('b.branch_id', $this->scope->branches($code) ?: [0])
            ->select('r.*', 'b.branch_id as account_branch_id', 'b.gl_account_id', 'b.currency_code as account_currency', 'b.account_name', 'b.bank_name');
        $h = ($lock ? $q->lockForUpdate() : $q)->first();
        abort_unless($h, $code === 'accounting.bank_reconciliations.view' ? 404 : 403);
        return $h;
    }

    public function find(int $id): AccBankReconciliation
    {
        $this->header($id);
        return AccBankReconciliation::query()->where('tenant_id', $this->access->tenantId())->with(['bankAccount.branch', 'preparedBy', 'approvedBy'])->findOrFail($id);
    }

    public function lines(AccBankReconciliation $reconciliation, Request $request)
    {
        // Phase 7B: the reconciliation already bounds its lines to its own period. The register's default
        // "this month" filter hid every line of an earlier period, exceptions included; filter only on request.
        $dates = $request->filled('period') ? BankingDateFilter::resolve($request) : null;
        $q = $reconciliation->accBankStatementLines()->getQuery()->where('tenant_id', $this->access->tenantId())
            ->with(['matchedJournalLine:id,journal_entry_id,account_id,debit,credit']);
        if ($request->filled('line_status')) $q->where('match_status', $request->query('line_status'));
        if ($request->filled('line_q')) {
            $term = trim((string) $request->query('line_q'));
            $q->where(fn ($x) => $x->where('reference', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%"));
        }
        return ($dates ? BankingDateFilter::apply($q, 'transaction_date', $dates) : $q)->orderBy('transaction_date')->orderBy('line_no')->orderBy('id')->paginate(200)->withQueryString();
    }

    public function bookItems(int $id)
    {
        return DB::table('acc_bank_book_items as i')->join('acc_journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('i.tenant_id', $this->access->tenantId())->where('i.reconciliation_id', $id)
            ->orderBy('i.posting_date')->orderBy('i.id')->get(['i.*', 'j.journal_number', 'j.description as journal_description']);
    }

    /* ---------------------------------------------------------- preparation */

    /**
     * @param array{bank_account_id:int,period_start:string,period_end:string,statement_opening:string,statement_closing:string,source_evidence:string} $data
     */
    public function prepare(array $data, string $statement, ?string $fileName = null, ?int $supersedes = null): int
    {
        app(\App\Services\Payments\PaymentsAccess::class)->transactionalTables(['acc_bank_reconciliations', 'acc_bank_statement_lines', 'acc_bank_book_items', 'reconciliation_events', 'reconciliation_clearances']);
        $tenant = $this->access->tenantId();
        $bank = DB::table('acc_bank_accounts')->where('tenant_id', $tenant)->where('id', (int) $data['bank_account_id'])->first();
        abort_unless($bank, 404);
        $this->scope->authorize('accounting.bank_reconciliations.create', (int) $bank->branch_id);
        if (!$bank->gl_account_id) {
            throw ValidationException::withMessages(['bank_account_id' => 'Map the bank account to a GL account before reconciling it.']);
        }
        foreach (['statement_opening', 'statement_closing'] as $f) {
            if (!Decimal::isValid($data[$f], 4, true)) {
                throw ValidationException::withMessages([$f => 'Enter an amount with at most four decimal places.']);
            }
        }
        $start = $data['period_start'];
        $end = $data['period_end'];
        if ($end < $start) {
            throw ValidationException::withMessages(['period_end' => 'The period must end on or after its start.']);
        }
        $rows = StatementParser::bank($statement);
        $computed = Decimal::fmt(Decimal::sub(Decimal::add($data['statement_opening'], ...array_column($rows, 'credit')), Decimal::add('0', ...array_column($rows, 'debit'))));
        if (!Decimal::eq($computed, $data['statement_closing'])) {
            throw ValidationException::withMessages(['statement_closing' => "The statement does not add up: opening {$data['statement_opening']} + credits - debits = {$computed}, but the closing balance entered is {$data['statement_closing']}."]);
        }
        foreach ($rows as $row) {
            if ($row['transaction_date'] < $start || $row['transaction_date'] > $end) {
                throw ValidationException::withMessages(['statement_lines' => "Line {$row['line_no']} is dated {$row['transaction_date']}, outside the statement period."]);
            }
        }
        $period = DB::table('acc_fiscal_periods')->where('tenant_id', $tenant)->where('start_date', '<=', $start)->where('end_date', '>=', $end)->first();
        if (!$period) {
            throw ValidationException::withMessages(['period_start' => 'The statement period must fall inside one fiscal period.']);
        }
        $hash = StatementParser::hash($statement . "\n#opening=" . Decimal::fmt($data['statement_opening']) . ';closing=' . Decimal::fmt($data['statement_closing']) . ";{$start};{$end}");

        return DB::transaction(function () use ($data, $tenant, $bank, $rows, $hash, $period, $start, $end, $fileName, $supersedes) {
            DB::table('acc_bank_accounts')->where('id', $bank->id)->lockForUpdate()->first();
            $previousVersion = $supersedes ? DB::table('acc_bank_reconciliations')->where('tenant_id', $tenant)->where('id', $supersedes)->lockForUpdate()->first() : null;
            $replay = DB::table('acc_bank_reconciliations')->where('tenant_id', $tenant)->where('bank_account_id', $bank->id)->where('import_sha256', $hash)->first();
            if ($replay) {
                throw ValidationException::withMessages(['statement_lines' => "This statement was already imported as reconciliation #{$replay->id}. A replayed import is refused."]);
            }
            $overlap = DB::table('acc_bank_reconciliations')->where('tenant_id', $tenant)->where('bank_account_id', $bank->id)
                ->where('status', '<>', 'superseded')->when($supersedes, fn ($q) => $q->where('id', '<>', $supersedes))
                ->where('period_start', '<=', $end)->where('period_end', '>=', $start)->value('id');
            if ($overlap) {
                throw ValidationException::withMessages(['period_start' => "Reconciliation #{$overlap} already covers part of this period for the bank account. Supersede it instead."]);
            }
            // Opening balance continuity with the latest approved earlier period.
            $previous = DB::table('acc_bank_reconciliations')->where('tenant_id', $tenant)->where('bank_account_id', $bank->id)
                ->where('workflow', 'v1')->where('status', 'approved')->where('period_end', '<', $start)->orderByDesc('period_end')->first();
            if ($previous) {
                if (!Decimal::eq($previous->statement_closing, $data['statement_opening'])) {
                    throw ValidationException::withMessages(['statement_opening' => "Opening balance {$data['statement_opening']} does not continue from the approved closing balance {$previous->statement_closing} of reconciliation #{$previous->id}."]);
                }
                $expected = CarbonImmutable::parse($previous->period_end)->addDay()->toDateString();
                if ($expected !== $start) {
                    throw ValidationException::withMessages(['period_start' => "The period must start on {$expected}, the day after the last approved period."]);
                }
            }
            try {
                $id = DB::table('acc_bank_reconciliations')->insertGetId([
                    'tenant_id' => $tenant, 'workflow' => 'v1', 'bank_account_id' => $bank->id, 'branch_id' => $bank->branch_id,
                    'currency_code' => strtoupper($bank->currency_code), 'fiscal_period_id' => $period->id,
                    'period_start' => $start, 'period_end' => $end,
                    'statement_opening' => Decimal::fmt($data['statement_opening']), 'statement_closing' => Decimal::fmt($data['statement_closing']),
                    'ledger_closing' => '0.0000', 'difference' => '0.0000', 'status' => 'draft', 'prepared_by' => $this->scope->user(),
                    'import_sha256' => $hash, 'statement_file_name' => $fileName ? mb_substr($fileName, 0, 255) : null,
                    'source_evidence' => mb_substr($data['source_evidence'], 0, 500), 'previous_reconciliation_id' => $previous?->id,
                    'version' => $previousVersion ? (int) $previousVersion->version + 1 : 1, 'supersedes_id' => $previousVersion?->id,
                    'lock_version' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (QueryException $e) {
                throw ValidationException::withMessages(['statement_lines' => 'This statement was already imported for the bank account.']);
            }
            $insert = [];
            foreach ($rows as $row) {
                $insert[] = ['tenant_id' => $tenant, 'reconciliation_id' => $id, 'transaction_date' => $row['transaction_date'],
                    'description' => $row['description'], 'reference' => $row['reference'], 'debit' => $row['debit'], 'credit' => $row['credit'],
                    'line_type' => $row['line_type'], 'line_no' => $row['line_no'], 'row_sha256' => $row['row_sha256'],
                    'match_status' => 'pending', 'created_at' => now(), 'updated_at' => now()];
            }
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('acc_bank_statement_lines')->insert($chunk);
            }
            if ($previousVersion && in_array($previousVersion->status, ['draft', 'returned', 'submitted'], true)) {
                DB::table('acc_bank_reconciliations')->where('id', $previousVersion->id)->update(['status' => 'superseded', 'superseded_by_id' => $id, 'updated_at' => now()]);
                $this->scope->event(self::WORKFLOW, (int) $previousVersion->id, 'superseded', 'Replaced by draft #' . $id);
            }
            $this->scope->event(self::WORKFLOW, $id, $previousVersion ? 'superseding_version_prepared' : 'prepared',
                count($rows) . ' statement lines, sha256 ' . $hash . ($previous ? '; continues from #' . $previous->id : '; first reconciliation of this account'),
                ['supersedes' => $previousVersion?->id]);
            $this->recompute($id);
            return $id;
        }, 3);
    }

    public function supersede(int $id, string $statement, ?string $fileName, array $data, string $reason): int
    {
        $h = $this->header($id, 'accounting.bank_reconciliations.create');
        abort_unless($h->workflow === 'v1' && in_array($h->status, ['approved', 'draft', 'returned'], true), 422, 'Only an approved, draft or returned reconciliation can be superseded.');
        abort_if(DB::table('acc_bank_reconciliations')->where('tenant_id', $h->tenant_id)->where('supersedes_id', $id)->where('status', '<>', 'superseded')->exists(),
            422, 'A superseding version already exists.');
        if ($h->status === 'approved' && DB::table('acc_bank_reconciliations')->where('tenant_id', $h->tenant_id)->where('bank_account_id', $h->bank_account_id)
            ->where('status', 'approved')->where('period_start', '>', $h->period_end)->exists()) {
            abort(422, 'A later period is already approved; supersede the latest period first.');
        }
        $new = $this->prepare(['bank_account_id' => (int) $h->bank_account_id, 'period_start' => $h->period_start, 'period_end' => $h->period_end,
            'statement_opening' => $data['statement_opening'] ?? $h->statement_opening, 'statement_closing' => $data['statement_closing'] ?? $h->statement_closing,
            'source_evidence' => ($h->source_evidence ?? 'statement') . ' — superseding: ' . $reason], $statement, $fileName, $id);
        $this->scope->event(self::WORKFLOW, $id, 'supersession_started', $reason, ['new_version' => $new]);
        return $new;
    }

    /* --------------------------------------------------------------- compute */

    /** @return array{hash:string,exceptions:int,unexplained:string} */
    public function recompute(int $id): array
    {
        $tenant = $this->access->tenantId();
        return DB::transaction(function () use ($id, $tenant) {
            $h = DB::table('acc_bank_reconciliations as r')->join('acc_bank_accounts as b', 'b.id', '=', 'r.bank_account_id')
                ->where('r.tenant_id', $tenant)->where('r.id', $id)->lockForUpdate()
                ->select('r.*', 'b.branch_id as account_branch_id', 'b.gl_account_id', 'b.currency_code as account_currency')->first();
            abort_unless($h && $h->workflow === 'v1', 404);
            abort_unless(in_array($h->status, ['draft', 'returned', 'submitted'], true), 422, 'Approved and superseded reconciliations are immutable.');
            $gl = (int) $h->gl_account_id;
            $branch = (int) $h->account_branch_id;
            $currency = strtoupper($h->account_currency);
            $posted = fn () => DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', fn ($x) => $x->on('j.id', '=', 'l.journal_entry_id')->on('j.tenant_id', '=', 'l.tenant_id'))
                ->where('l.tenant_id', $tenant)->where('l.account_id', $gl)->where('j.branch_id', $branch)->where('j.status', 'posted')
                ->where('j.currency_code', $currency);

            $openingRow = $posted()->where('j.posting_date', '<', $h->period_start)->selectRaw('COALESCE(SUM(l.debit),0) d, COALESCE(SUM(l.credit),0) c')->first();
            $bookOpening = Decimal::fmt(Decimal::sub($openingRow->d, $openingRow->c));
            $periodLines = $posted()->whereBetween('j.posting_date', [$h->period_start, $h->period_end])
                ->lockForUpdate()->get(['l.id', 'l.journal_entry_id', 'l.debit', 'l.credit', 'j.posting_date', 'j.journal_number', 'j.source_module', 'j.source_type', 'j.source_id']);
            $periodNet = '0.0000';
            foreach ($periodLines as $l) {
                $periodNet = Decimal::fmt(Decimal::add($periodNet, Decimal::sub($l->debit, $l->credit)));
            }
            $bookClosing = Decimal::fmt(Decimal::add($bookOpening, $periodNet));

            // Book items: period lines plus timing items carried from the previous approved period.
            $carried = $h->previous_reconciliation_id ? DB::table('acc_bank_book_items')->where('tenant_id', $tenant)
                ->where('reconciliation_id', $h->previous_reconciliation_id)->where('status', 'outstanding')->get()->keyBy('journal_line_id') : collect();
            $carriedLines = $carried->isEmpty() ? collect() : DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                ->where('l.tenant_id', $tenant)->whereIn('l.id', $carried->keys()->all())
                ->get(['l.id', 'l.journal_entry_id', 'l.debit', 'l.credit', 'j.posting_date', 'j.journal_number', 'j.source_module', 'j.source_type', 'j.source_id', 'j.status']);
            $items = DB::table('acc_bank_book_items')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->get()->keyBy('journal_line_id');
            $wanted = [];
            foreach ($periodLines->concat($carriedLines) as $l) {
                if (isset($l->status) && $l->status !== 'posted') {
                    continue; // a carried line whose journal is no longer posted cannot be cleared
                }
                $side = Decimal::isPositive($l->debit) ? 'debit' : 'credit';
                $wanted[(int) $l->id] = true;
                $values = ['journal_entry_id' => $l->journal_entry_id, 'posting_date' => $l->posting_date, 'side' => $side,
                    'amount' => Decimal::fmt($side === 'debit' ? $l->debit : $l->credit), 'reference' => $l->journal_number,
                    'carried_from_item_id' => $carried->has($l->id) ? $carried->get($l->id)->id : null, 'updated_at' => now()];
                if ($items->has($l->id)) {
                    DB::table('acc_bank_book_items')->where('id', $items->get($l->id)->id)->update($values);
                } else {
                    DB::table('acc_bank_book_items')->insert($values + ['tenant_id' => $tenant, 'reconciliation_id' => $id, 'journal_line_id' => $l->id,
                        'status' => 'outstanding', 'created_at' => now()]);
                }
            }
            foreach ($items as $lineId => $item) {
                if (!isset($wanted[$lineId])) {
                    DB::table('acc_bank_statement_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->where('matched_journal_line_id', $lineId)
                        ->update(['matched_journal_line_id' => null, 'match_method' => null]);
                    $this->scope->event(self::WORKFLOW, $id, 'book_item_left_population', $item->investigation_note, ['journal_line_id' => $lineId]);
                    DB::table('acc_bank_book_items')->where('id', $item->id)->delete();
                }
            }
            $items = DB::table('acc_bank_book_items')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->get()->keyBy('journal_line_id');
            $sources = collect($periodLines->concat($carriedLines))->keyBy('id');

            // Matching. Manual matches are kept while still exact; "none" excludes a line from auto-matching.
            $statement = DB::table('acc_bank_statement_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->orderBy('transaction_date')->orderBy('line_no')->get();
            $taken = [];
            $matches = [];
            foreach ($statement as $s) {
                if ($s->match_method === 'manual' && $s->matched_journal_line_id && $items->has($s->matched_journal_line_id)
                    && $this->pairs($s, $items->get($s->matched_journal_line_id)) && !isset($taken[$s->matched_journal_line_id])) {
                    $taken[$s->matched_journal_line_id] = true;
                    $matches[$s->id] = [(int) $s->matched_journal_line_id, 'manual'];
                }
            }
            foreach ($statement as $s) {
                if (isset($matches[$s->id]) || $s->match_method === 'none') {
                    continue;
                }
                $candidates = $items->filter(fn ($i) => !isset($taken[$i->journal_line_id]) && $this->pairs($s, $i));
                // 1) an adjustment journal drafted for this very statement line
                $linked = $candidates->filter(fn ($i) => ($sources[$i->journal_line_id]->source_module ?? null) === 'bank_reconciliation'
                    && ($sources[$i->journal_line_id]->source_type ?? null) === 'bank_statement_line' && (int) $sources[$i->journal_line_id]->source_id === (int) $s->id);
                // 2) the statement reference equals the journal number or the settlement evidence reference
                $byRef = $s->reference === '' ? collect() : $candidates->filter(fn ($i) => $this->referenceMatches($s->reference, $i, $sources[$i->journal_line_id] ?? null));
                // 3) a single candidate dated within the tolerance (carried items: any date on or before the statement line)
                $byDate = $candidates->filter(fn ($i) => $i->carried_from_item_id
                    ? $i->posting_date <= $s->transaction_date
                    : abs(CarbonImmutable::parse($i->posting_date)->diffInDays(CarbonImmutable::parse($s->transaction_date))) <= (int) config('settlement.bank_match_days', 7));
                $pick = $linked->count() === 1 ? $linked->first() : ($byRef->count() === 1 ? $byRef->first() : ($byRef->isEmpty() && $byDate->count() === 1 ? $byDate->first() : null));
                if ($pick) {
                    $taken[$pick->journal_line_id] = true;
                    $matches[$s->id] = [(int) $pick->journal_line_id, 'auto'];
                } elseif ($byRef->count() > 1 || ($byRef->isEmpty() && $byDate->count() > 1)) {
                    $matches[$s->id] = [null, 'ambiguous'];
                }
            }
            $unrecordedDebits = '0.0000';
            $unrecordedCredits = '0.0000';
            foreach ($statement as $s) {
                [$jl, $method] = $matches[$s->id] ?? [null, null];
                if ($jl) {
                    $status = 'matched';
                    $exception = null;
                } else {
                    $status = $method === 'ambiguous' ? 'ambiguous' : ($s->line_type === 'fee' ? 'unrecorded_fee' : ($s->line_type === 'interest' ? 'unrecorded_interest' : 'statement_only'));
                    $exception = $status;
                    $unrecordedDebits = Decimal::fmt(Decimal::add($unrecordedDebits, $s->debit));
                    $unrecordedCredits = Decimal::fmt(Decimal::add($unrecordedCredits, $s->credit));
                }
                DB::table('acc_bank_statement_lines')->where('id', $s->id)->update([
                    'matched_journal_line_id' => $jl, 'match_method' => $jl ? $method : ($s->match_method === 'none' ? 'none' : null),
                    'match_status' => $status, 'exception' => $exception, 'updated_at' => now(),
                ]);
                if ($jl) {
                    DB::table('acc_bank_book_items')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->where('journal_line_id', $jl)
                        ->update(['status' => 'matched', 'matched_statement_line_id' => $s->id]);
                }
            }
            DB::table('acc_bank_book_items')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->whereNotIn('journal_line_id', array_keys($taken) ?: [0])
                ->update(['status' => 'outstanding', 'matched_statement_line_id' => null]);

            $outstanding = DB::table('acc_bank_book_items')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->where('status', 'outstanding')->get();
            $dit = Decimal::fmt(Decimal::add('0', ...($outstanding->where('side', 'debit')->pluck('amount')->all() ?: ['0'])));
            $op = Decimal::fmt(Decimal::add('0', ...($outstanding->where('side', 'credit')->pluck('amount')->all() ?: ['0'])));
            $stale = $outstanding->filter(fn ($i) => CarbonImmutable::parse($i->posting_date)->diffInDays(CarbonImmutable::parse($h->period_end)) > (int) config('settlement.bank_timing_max_days', 180))->count();
            $adjBank = Decimal::fmt(Decimal::sub(Decimal::add($h->statement_closing, $dit), $op));
            $adjBook = Decimal::fmt(Decimal::add(Decimal::sub($bookClosing, $unrecordedDebits), $unrecordedCredits));
            $exceptions = DB::table('acc_bank_statement_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->whereNotNull('exception')->count() + $stale;
            $unexplained = Decimal::fmt(Decimal::sub($adjBank, $adjBook));
            DB::table('acc_bank_reconciliations')->where('id', $id)->update([
                'book_opening' => $bookOpening, 'book_closing' => $bookClosing, 'ledger_closing' => $bookClosing,
                'deposits_in_transit' => $dit, 'outstanding_payments' => $op, 'unrecorded_bank_debits' => $unrecordedDebits,
                'unrecorded_bank_credits' => $unrecordedCredits, 'adjusted_bank_closing' => $adjBank, 'adjusted_book_closing' => $adjBook,
                'difference' => $unexplained, 'exception_count' => $exceptions, 'updated_at' => now(),
            ]);
            return ['hash' => $this->evidenceHash($id), 'exceptions' => $exceptions, 'unexplained' => $unexplained];
        }, 3);
    }

    private function pairs(object $s, object $item): bool
    {
        return (Decimal::isPositive($s->credit) && $item->side === 'debit' && Decimal::eq($s->credit, $item->amount))
            || (Decimal::isPositive($s->debit) && $item->side === 'credit' && Decimal::eq($s->debit, $item->amount));
    }

    private function referenceMatches(string $reference, object $item, ?object $source): bool
    {
        if (strcasecmp($reference, (string) $item->reference) === 0) {
            return true;
        }
        if ($source && $source->source_module === 'settlement') {
            $p = DB::table('pay_transactions')->where('tenant_id', $this->access->tenantId())->where('journal_entry_id', $item->journal_entry_id)->first(['transaction_number', 'evidence_reference', 'provider_reference']);
            return $p && in_array(strtolower($reference), array_map('strtolower', array_filter([$p->transaction_number, $p->evidence_reference, $p->provider_reference])), true);
        }
        return false;
    }

    private function evidenceHash(int $id): string
    {
        $tenant = $this->access->tenantId();
        $h = DB::table('acc_bank_reconciliations')->where('id', $id)->first();
        $lines = DB::table('acc_bank_statement_lines')->where('tenant_id', $tenant)->where('reconciliation_id', $id)->orderBy('line_no')
            ->get(['line_no', 'row_sha256', 'debit', 'credit', 'matched_journal_line_id', 'match_status', 'match_method']);
        $items = DB::table('acc_bank_book_items as i')->join('acc_journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('i.tenant_id', $tenant)->where('i.reconciliation_id', $id)->orderBy('i.journal_line_id')
            ->get(['i.journal_line_id', 'i.amount', 'i.side', 'i.status', 'j.status as journal_status', 'j.posted_at', 'j.reversed_by_id']);
        return hash('sha256', json_encode([
            [$h->bank_account_id, $h->period_start, $h->period_end, $h->statement_opening, $h->statement_closing, $h->import_sha256,
                $h->book_opening, $h->book_closing, $h->adjusted_bank_closing, $h->adjusted_book_closing],
            $lines, $items,
        ], JSON_THROW_ON_ERROR));
    }

    /* ---------------------------------------------------------- investigate */

    private function editable(int $id, string $code, ?int $lockVersion, array $statuses = self::EDITABLE): object
    {
        $h = $this->header($id, $code, true);
        abort_unless($h->workflow === 'v1', 422, 'Historical reconciliations are read-only.');
        if ($lockVersion !== null && (int) $h->lock_version !== $lockVersion) {
            abort(409, 'The reconciliation changed since you opened it. Reload and try again.');
        }
        abort_unless(in_array($h->status, $statuses, true), 422, 'This reconciliation is not in a state that allows this action.');
        return $h;
    }

    private function touch(int $id): void
    {
        DB::table('acc_bank_reconciliations')->where('id', $id)->update(['lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
    }

    public function assign(int $id, int $userId, ?string $note): void
    {
        DB::transaction(function () use ($id, $userId, $note) {
            $h = $this->editable($id, 'accounting.bank_reconciliations.create', null, ['draft', 'returned', 'submitted']);
            if (!app(\App\Services\Access\PermissionResolver::class)->allows($h->tenant_id, $userId, 'accounting.bank_reconciliations.investigate', (int) $h->account_branch_id)) {
                throw ValidationException::withMessages(['assigned_to' => 'Assign an active user who may investigate bank reconciliations in this branch.']);
            }
            DB::table('acc_bank_reconciliations')->where('id', $h->id)->update(['assigned_to' => $userId]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'assigned', $note, ['assigned_to' => $userId]);
        }, 3);
    }

    public function investigate(int $id, string $kind, int $itemId, string $note): void
    {
        DB::transaction(function () use ($id, $kind, $itemId, $note) {
            $h = $this->editable($id, 'accounting.bank_reconciliations.investigate', null, ['draft', 'returned', 'submitted']);
            $table = $kind === 'book' ? 'acc_bank_book_items' : 'acc_bank_statement_lines';
            $row = DB::table($table)->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)->where('id', $itemId)->lockForUpdate()->first();
            abort_unless($row, 404);
            $stamp = now()->format('Y-m-d H:i') . ' #' . $this->scope->user() . ': ' . trim($note);
            DB::table($table)->where('id', $row->id)->update(['investigation_note' => trim(($row->investigation_note ? $row->investigation_note . "\n" : '') . $stamp)]);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'investigation_note', $note, ['kind' => $kind], $kind === 'statement' ? (int) $row->id : null);
        }, 3);
    }

    /** Manual (re)match of a statement line to a book item; amounts and sides must be exactly equal. */
    public function match(int $id, int $lineId, ?int $bookItemId, string $note, int $lockVersion): void
    {
        DB::transaction(function () use ($id, $lineId, $bookItemId, $note, $lockVersion) {
            $h = $this->editable($id, 'accounting.bank_reconciliations.create', $lockVersion);
            $line = DB::table('acc_bank_statement_lines')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)->where('id', $lineId)->lockForUpdate()->first();
            abort_unless($line, 404);
            if ($bookItemId) {
                $item = DB::table('acc_bank_book_items')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)->where('id', $bookItemId)->first();
                abort_unless($item, 404);
                if (!$this->pairs($line, $item)) {
                    throw ValidationException::withMessages(['book_item_id' => 'A match needs the same amount on the opposite side (statement credit = book debit). Differences are never matched or plugged.']);
                }
                DB::table('acc_bank_statement_lines')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)
                    ->where('matched_journal_line_id', $item->journal_line_id)->where('id', '<>', $line->id)
                    ->update(['matched_journal_line_id' => null, 'match_method' => null]);
                DB::table('acc_bank_statement_lines')->where('id', $line->id)->update(['matched_journal_line_id' => $item->journal_line_id, 'match_method' => 'manual', 'matched_by' => $this->scope->user()]);
            } else {
                DB::table('acc_bank_statement_lines')->where('id', $line->id)->update(['matched_journal_line_id' => null, 'match_method' => 'none', 'matched_by' => $this->scope->user()]);
            }
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, $bookItemId ? 'manual_match' : 'unmatched', $note, ['book_item_id' => $bookItemId], (int) $line->id);
            $this->recompute((int) $h->id);
        }, 3);
    }

    /** Drafts a fee or interest adjustment journal for an unrecorded statement line; posting follows the journal workflow. */
    public function draftAdjustment(int $id, int $lineId, string $postingDate): int
    {
        $h = $this->header($id, 'accounting.bank_reconciliations.create');
        abort_unless($h->workflow === 'v1' && in_array($h->status, self::EDITABLE, true), 422, 'Adjustments are drafted while the reconciliation is open.');
        $line = DB::table('acc_bank_statement_lines')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)->where('id', $lineId)->first();
        abort_unless($line, 404);
        abort_unless(in_array($line->line_type, ['fee', 'interest'], true) && $line->exception, 422, 'Only an unrecorded bank fee or interest line can be booked from here. Record other items through their own workflow.');
        abort_unless($postingDate >= $h->period_start && $postingDate <= $h->period_end, 422, 'The adjustment must be dated inside the statement period.');
        $journal = $this->journals->draft([
            'source_module' => 'bank_reconciliation', 'source_type' => 'bank_statement_line', 'source_id' => (int) $line->id,
            'event' => $line->line_type === 'fee' ? 'bank.fee' : 'bank.interest', 'branch_id' => (int) $h->account_branch_id,
            'amount' => $line->line_type === 'fee' ? (string) $line->debit : (string) $line->credit, 'currency' => (string) $h->account_currency,
            'posting_date' => $postingDate, 'description' => 'Bank ' . $line->line_type . ' ' . $line->reference . ' ' . $line->description . ' (reconciliation #' . $h->id . ')',
            'overrides' => ['channel' => (int) $h->gl_account_id], 'prefix' => 'BRA',
        ]);
        DB::table('acc_bank_statement_lines')->where('id', $line->id)->update(['adjustment_journal_id' => $journal]);
        $this->scope->event(self::WORKFLOW, (int) $h->id, 'adjustment_drafted', null, ['journal_entry_id' => $journal], (int) $line->id);
        return $journal;
    }

    /* -------------------------------------------------------- maker/checker */

    public function submit(int $id, int $lockVersion): void
    {
        DB::transaction(function () use ($id, $lockVersion) {
            $h = $this->editable($id, 'accounting.bank_reconciliations.create', $lockVersion);
            $result = $this->recompute((int) $h->id);
            $this->assertClean($result);
            DB::table('acc_bank_reconciliations')->where('id', $h->id)->update(['status' => 'submitted', 'submitted_by' => $this->scope->user(),
                'submitted_at' => now(), 'evidence_sha256' => $result['hash'], 'returned_by' => null, 'returned_at' => null]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'submitted', null, ['evidence_sha256' => $result['hash']]);
        }, 3);
    }

    public function returnForCorrection(int $id, string $reason, int $lockVersion): void
    {
        DB::transaction(function () use ($id, $reason, $lockVersion) {
            $h = $this->editable($id, 'accounting.bank_reconciliations.approve', $lockVersion, ['submitted']);
            abort_if($this->scope->user() === (int) $h->submitted_by, 403, 'The submitter cannot return their own submission.');
            DB::table('acc_bank_reconciliations')->where('id', $h->id)->update(['status' => 'returned', 'returned_by' => $this->scope->user(),
                'returned_at' => now(), 'return_reason' => $reason, 'evidence_sha256' => null]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'returned', $reason);
        }, 3);
    }

    public function approve(int $id, int $lockVersion): void
    {
        app(\App\Services\Payments\PaymentsAccess::class)->transactionalTables(['acc_bank_reconciliations', 'acc_bank_statement_lines', 'acc_bank_book_items', 'reconciliation_clearances', 'reconciliation_events']);
        DB::transaction(function () use ($id, $lockVersion) {
            $h = $this->editable($id, 'accounting.bank_reconciliations.approve', $lockVersion, ['submitted']);
            $me = $this->scope->user();
            abort_if($me === (int) $h->prepared_by || $me === (int) $h->submitted_by, 403, 'Independent approval: the preparer or submitter cannot approve.');
            $result = $this->recompute((int) $h->id);
            if (!hash_equals((string) $h->evidence_sha256, $result['hash'])) {
                throw ValidationException::withMessages(['evidence' => 'The evidence changed after submission (journals posted or reversed, matches changed). Return it for correction and resubmit.']);
            }
            $this->assertClean($result);
            $cleared = DB::table('acc_bank_book_items')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)->where('status', 'matched')
                ->pluck('journal_line_id')->map(fn ($v) => ['journal_line', (int) $v])->all();
            if ($h->supersedes_id) {
                $old = DB::table('acc_bank_reconciliations')->where('tenant_id', $h->tenant_id)->where('id', $h->supersedes_id)->lockForUpdate()->first();
                if ($old && $old->status === 'approved') {
                    DB::table('acc_bank_reconciliations')->where('id', $old->id)->update(['status' => 'superseded', 'superseded_by_id' => $h->id, 'updated_at' => now()]);
                    $this->scope->release(self::WORKFLOW, (int) $old->id);
                    $this->scope->event(self::WORKFLOW, (int) $old->id, 'superseded', 'Replaced by approved version #' . $h->id);
                }
            }
            try {
                $this->scope->clear(self::WORKFLOW, (int) $h->id, $cleared);
            } catch (QueryException $e) {
                throw ValidationException::withMessages(['evidence' => 'A book line in this reconciliation is already cleared by another approved reconciliation.']);
            }
            DB::table('acc_bank_reconciliations')->where('id', $h->id)->update(['status' => 'approved', 'approved_by' => $me, 'approved_at' => now()]);
            $this->touch((int) $h->id);
            $this->scope->event(self::WORKFLOW, (int) $h->id, 'approved', null, ['evidence_sha256' => $result['hash']]);
        }, 3);
    }

    private function assertClean(array $result): void
    {
        if ($result['exceptions'] > 0 || !Decimal::isZero($result['unexplained'])) {
            throw ValidationException::withMessages(['exceptions' => "{$result['exceptions']} unresolved exception(s), unexplained difference {$result['unexplained']}. Match every statement line to a posted book line (book fees and interest through an approved adjustment journal); a zero net difference does not explain individual items."]);
        }
    }

    /* ---------------------------------------------------------------- export */

    public function export(int $id): string
    {
        $h = $this->header($id, 'accounting.bank_reconciliations.export');
        abort_unless($h->workflow === 'v1' && in_array($h->status, ['approved', 'superseded'], true), 422, 'Only signed-off (approved) reconciliations can be exported.');
        $users = DB::table('sys_users')->whereIn('id', array_filter([$h->prepared_by, $h->submitted_by, $h->approved_by]))->pluck('name', 'id');
        $csv = ReconciliationScope::csvRow(['Bank reconciliation', $h->id, 'version', $h->version, 'status', $h->status]);
        foreach ([
            'bank_account' => $h->bank_name . ' — ' . $h->account_name . ' #' . $h->bank_account_id, 'branch_id' => $h->account_branch_id,
            'gl_account_id' => $h->gl_account_id, 'currency' => $h->currency_code, 'period_start' => $h->period_start, 'period_end' => $h->period_end,
            'fiscal_period_id' => $h->fiscal_period_id, 'import_sha256' => $h->import_sha256, 'source_evidence' => $h->source_evidence,
            'sign_convention' => 'statement credit = into account; book = GL debit minus credit; adjusted bank = statement closing + deposits in transit - outstanding payments; adjusted book = book closing - unrecorded bank debits + unrecorded bank credits',
            'statement_opening' => $h->statement_opening, 'statement_closing' => $h->statement_closing, 'book_opening' => $h->book_opening,
            'book_closing' => $h->book_closing, 'deposits_in_transit' => $h->deposits_in_transit, 'outstanding_payments' => $h->outstanding_payments,
            'unrecorded_bank_debits' => $h->unrecorded_bank_debits, 'unrecorded_bank_credits' => $h->unrecorded_bank_credits,
            'adjusted_bank_closing' => $h->adjusted_bank_closing, 'adjusted_book_closing' => $h->adjusted_book_closing, 'difference' => $h->difference,
            'previous_reconciliation' => $h->previous_reconciliation_id, 'prepared_by' => $users[$h->prepared_by] ?? $h->prepared_by,
            'submitted_by' => $users[$h->submitted_by] ?? $h->submitted_by, 'submitted_at' => $h->submitted_at,
            'approved_by' => $users[$h->approved_by] ?? $h->approved_by, 'approved_at' => $h->approved_at, 'evidence_sha256' => $h->evidence_sha256,
            'supersedes' => $h->supersedes_id, 'superseded_by' => $h->superseded_by_id,
        ] as $k => $v) {
            $csv .= ReconciliationScope::csvRow([$k, $v]);
        }
        $csv .= ReconciliationScope::csvRow(['statement_line_id', 'line_no', 'date', 'reference', 'description', 'type', 'debit', 'credit', 'match_status', 'matched_journal_line_id', 'match_method', 'investigation_note']);
        foreach (DB::table('acc_bank_statement_lines')->where('tenant_id', $h->tenant_id)->where('reconciliation_id', $h->id)->orderBy('line_no')->get() as $l) {
            $csv .= ReconciliationScope::csvRow([$l->id, $l->line_no, $l->transaction_date, $l->reference, $l->description, $l->line_type, $l->debit, $l->credit, $l->match_status, $l->matched_journal_line_id, $l->match_method, $l->investigation_note]);
        }
        $csv .= ReconciliationScope::csvRow(['book_item_id', 'journal_line_id', 'journal', 'posting_date', 'side', 'amount', 'status', 'carried_from_item', 'matched_statement_line_id']);
        foreach ($this->bookItems((int) $h->id) as $i) {
            $csv .= ReconciliationScope::csvRow([$i->id, $i->journal_line_id, $i->journal_number, $i->posting_date, $i->side, $i->amount, $i->status, $i->carried_from_item_id, $i->matched_statement_line_id]);
        }
        $csv .= ReconciliationScope::csvRow(['event_id', 'event', 'actor_id', 'at', 'note']);
        foreach ($this->scope->events(self::WORKFLOW, (int) $h->id) as $e) {
            $csv .= ReconciliationScope::csvRow([$e->id, $e->event, $e->actor_id, $e->created_at, $e->note]);
        }
        return ReconciliationScope::sign($csv);
    }
}
