<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Services\Loans\LoanDelinquency;
use App\Services\Savings\SavingsBalances;
use App\Services\Savings\SavingsMoney;
use App\Support\Money\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Decision D-44 (with D-7 and D-33): how pre-V1 journals and balances are brought into V1.
 *
 *  - Pre-V1 journals (a status outside the V1 workflow, e.g. `active`) are never posted, edited or deleted. They stay
 *    as historical rows and are in no V1 total (every total reads `posted` journals only).
 *  - A pre-V1 balance (an open loan's principal outstanding, a savings account's stored ledger balance that no V1
 *    transaction backs) is brought into the general ledger by ONE opening journal per account, built from the
 *    institution's GL mappings `legacy.opening.loan` (debit: the loan portfolio account of `loan.disbursement`) and
 *    `legacy.opening.savings` (credit: the savings account of `savings.deposit`); the other side is the account the
 *    institution chooses for opening balances (e.g. an opening-balance equity / suspense account).
 *  - The journal is created as a DRAFT by a named maker and goes through the normal submit / approve / post workflow,
 *    so a different user reviews the amount before anything reaches the ledger. Nothing is posted here.
 *  - When a savings opening journal is posted, one `opening_balance` savings transaction is added for the reviewed
 *    amount, linked to the journal (SavingsJournalHooks). The pre-V1 savings rows stay as they are; from then on the
 *    account balance is backed by V1 rows and the account can be used.
 */
final class LegacyOpeningService
{
    public const LOAN_EVENT = 'legacy.opening.loan';
    public const SAVINGS_EVENT = 'legacy.opening.savings';
    public const LOAN_SOURCE = 'legacy_opening_loan';
    public const SAVINGS_SOURCE = 'legacy_opening_savings';
    /** Journal statuses the V1 workflow writes; anything else predates V1. */
    public const V1_JOURNAL_STATUSES = ['draft', 'pending_approval', 'approved', 'rejected', 'posted', 'reversed'];

    /** Read-only inventory of one institution. */
    public function report(int $tenant): array
    {
        $mapping = fn (string $event, string $side) => DB::table('acc_gl_mappings')->where('tenant_id', $tenant)
            ->where('source_event', $event)->whereNull('product_id')->where('active', 1)->value($side . '_account_id');
        $mappings = [
            'loan.disbursement (debit: loan portfolio)' => $mapping('loan.disbursement', 'debit'),
            'savings.deposit (credit: savings deposits)' => $mapping('savings.deposit', 'credit'),
            self::LOAN_EVENT . ' (debit)' => $mapping(self::LOAN_EVENT, 'debit'),
            self::LOAN_EVENT . ' (credit: opening balances)' => $mapping(self::LOAN_EVENT, 'credit'),
            self::SAVINGS_EVENT . ' (debit: opening balances)' => $mapping(self::SAVINGS_EVENT, 'debit'),
            self::SAVINGS_EVENT . ' (credit)' => $mapping(self::SAVINGS_EVENT, 'credit'),
        ];
        $journals = DB::table('acc_journal_entries')->where('tenant_id', $tenant)->whereNotIn('status', self::V1_JOURNAL_STATUSES)
            ->orderBy('id')->get(['id', 'journal_number', 'status', 'posting_date', 'total_debit', 'total_credit', 'currency_code'])
            ->map(function ($j) use ($tenant) {
                $lines = DB::table('acc_journal_lines')->where('tenant_id', $tenant)->where('journal_entry_id', $j->id)->get(['debit', 'credit']);
                $malformed = $lines->contains(fn ($l) => Decimal::isPositive((string) $l->debit) && Decimal::isPositive((string) $l->credit));
                return ['id' => (int) $j->id, 'number' => $j->journal_number, 'status' => $j->status, 'date' => $j->posting_date,
                    'currency' => $j->currency_code, 'total' => Decimal::fmt($j->total_debit), 'lines' => $lines->count(),
                    'note' => $malformed ? 'a line carries both a debit and a credit: not a postable double entry' : 'pre-V1 status'];
            })->all();
        return ['tenant' => $tenant, 'mappings' => $mappings, 'legacy_journals' => $journals,
            'loans' => $this->loanCandidates($tenant), 'savings' => $this->savingsCandidates($tenant)];
    }

    /** Open loans whose principal no posted V1 journal tagged with the loan carries on the portfolio account. */
    public function loanCandidates(int $tenant): array
    {
        $portfolio = DB::table('acc_gl_mappings')->where('tenant_id', $tenant)->where('source_event', 'loan.disbursement')
            ->whereNull('product_id')->where('active', 1)->value('debit_account_id');
        $out = [];
        $loans = DB::table('loan_accounts')->where('tenant_id', $tenant)->whereIn('status', LoanDelinquency::OPEN)->orderBy('id')
            ->get(['id', 'branch_id', 'loan_number', 'client_id', 'currency_code', 'principal_outstanding', 'interest_outstanding', 'status']);
        foreach ($loans as $loan) {
            // Opening journals of this loan, and their reversals, do not make it a V1 loan.
            $openingIds = DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('source_module', 'loans')
                ->where('source_type', self::LOAN_SOURCE)->where('source_id', $loan->id)->pluck('id')->all();
            $v1Journals = DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                ->where('j.tenant_id', $tenant)->where('l.loan_id', $loan->id)->whereIn('j.status', self::V1_JOURNAL_STATUSES)
                ->where('j.status', '!=', 'rejected')->whereNotIn('j.id', $openingIds ?: [0])
                ->where(fn ($q) => $q->whereNull('j.source_type')->orWhere('j.source_type', '!=', 'reversal_draft')
                    ->orWhereNull('j.source_id')->orWhereNotIn('j.source_id', $openingIds ?: [0]))
                ->exists();
            $gl = null;
            if ($portfolio) {
                $row = DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                    ->where('j.tenant_id', $tenant)->where('l.loan_id', $loan->id)->where('l.account_id', $portfolio)->where('j.status', 'posted')
                    ->selectRaw('COALESCE(SUM(l.debit),0) d, COALESCE(SUM(l.credit),0) c')->first();
                $gl = Decimal::fmt(Decimal::sub($row->d, $row->c));
            }
            if ($v1Journals || !Decimal::isPositive((string) $loan->principal_outstanding)) {
                continue; // carried by V1 journals (or nothing to bring in)
            }
            $out[] = ['account_id' => (int) $loan->id, 'number' => $loan->loan_number, 'branch_id' => (int) $loan->branch_id,
                'client_id' => (int) $loan->client_id, 'currency' => $loan->currency_code, 'amount' => Decimal::fmt($loan->principal_outstanding),
                'gl' => $gl, 'interest_outstanding' => Decimal::fmt($loan->interest_outstanding), 'opening_journal' => $this->openingJournal($tenant, self::LOAN_SOURCE, (int) $loan->id)];
        }
        return $out;
    }

    /** Savings accounts whose stored balance is not backed by V1 posted transactions. */
    public function savingsCandidates(int $tenant): array
    {
        $out = [];
        $accounts = DB::table('savings_accounts')->where('tenant_id', $tenant)->orderBy('id')
            ->get(['id', 'branch_id', 'account_number', 'client_id', 'currency_code', 'ledger_balance', 'accrued_interest', 'status']);
        foreach ($accounts as $a) {
            $legacy = SavingsBalances::legacyCount($tenant, (int) $a->id);
            $ledger = SavingsBalances::ledgerUnits($tenant, (int) $a->id);
            if ($legacy === 0 && $ledger === SavingsMoney::units((string) $a->ledger_balance)) {
                continue;
            }
            $out[] = ['account_id' => (int) $a->id, 'number' => $a->account_number, 'branch_id' => (int) $a->branch_id,
                'client_id' => (int) $a->client_id, 'currency' => $a->currency_code, 'amount' => Decimal::fmt($a->ledger_balance),
                'v1_ledger' => SavingsMoney::format($ledger), 'pre_v1_rows' => $legacy, 'accrued_interest' => Decimal::fmt($a->accrued_interest),
                'opening_journal' => $this->openingJournal($tenant, self::SAVINGS_SOURCE, (int) $a->id)];
        }
        return $out;
    }

    /** The live (not rejected, not reversed) opening journal of an account, if any. */
    public function openingJournal(int $tenant, string $source, int $accountId): ?array
    {
        $module = $source === self::LOAN_SOURCE ? 'loans' : 'savings';
        $j = DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('source_module', $module)
            ->where('source_type', $source)->where('source_id', $accountId)->whereNull('reversed_by_id')
            ->orderByDesc('id')->first(['id', 'journal_number', 'status']);
        return $j ? ['id' => (int) $j->id, 'number' => $j->journal_number, 'status' => $j->status] : null;
    }

    /**
     * Draft the opening journal of one legacy account. Must run with the maker signed in and the institution context set
     * (the maker needs accounting.journals.create and access to the account's branch). Retry-safe: an account with a
     * live opening journal returns that journal. Refused when the mappings are missing or would not land on the
     * portfolio / savings control account, so the control totals agree once the journal is posted.
     */
    public function prepare(string $kind, int $accountId, string $postingDate, string $reference): int
    {
        $tenant = (int) app(\App\Support\TenantAccess::class)->id();
        $candidates = $kind === 'loan' ? $this->loanCandidates($tenant) : $this->savingsCandidates($tenant);
        $row = collect($candidates)->firstWhere('account_id', $accountId);
        if ($row === null) {
            throw ValidationException::withMessages(['account' => "The {$kind} account {$accountId} has no pre-V1 balance to bring in."]);
        }
        if ($row['opening_journal'] !== null) {
            if ($kind === 'savings' && $row['opening_journal']['status'] === 'posted') {
                // Posted, but the follow-up was refused or interrupted: apply it again (it is idempotent).
                $this->savingsOpeningPosted(DB::table('acc_journal_entries')->where('id', $row['opening_journal']['id'])->first());
            }
            return $row['opening_journal']['id']; // live journal (a rejected one is corrected and resubmitted in Accounting)
        }
        if (!Decimal::isPositive($row['amount'])) {
            throw ValidationException::withMessages(['amount' => "Account {$row['number']} has no positive balance; a zero or negative pre-V1 balance needs a manual journal."]);
        }
        $event = $kind === 'loan' ? self::LOAN_EVENT : self::SAVINGS_EVENT;
        [$control, $side, $controlEvent] = $kind === 'loan' ? ['debit', 'debit', 'loan.disbursement'] : ['credit', 'credit', 'savings.deposit'];
        $domain = app(DomainJournalService::class);
        $opening = $domain->mapping($tenant, $event, null, null);
        $controlMapping = $domain->mapping($tenant, $controlEvent, $kind === 'loan' ? 'loan' : 'savings', null);
        if ((int) $opening->{$side . '_account_id'} !== (int) $controlMapping->{$control . '_account_id'}) {
            throw ValidationException::withMessages(['mapping' => "The {$side} account of {$event} must be the {$control} account of {$controlEvent}, so the opening balance lands on the control account."]);
        }
        $label = $kind === 'loan' ? 'loan' : 'savings account';
        return $domain->draft([
            'source_module' => $kind === 'loan' ? 'loans' : 'savings',
            'source_type' => $kind === 'loan' ? self::LOAN_SOURCE : self::SAVINGS_SOURCE,
            'source_id' => $accountId, 'event' => $event, 'branch_id' => $row['branch_id'], 'amount' => $row['amount'],
            'currency' => $row['currency'], 'posting_date' => $postingDate, 'prefix' => 'OPEN',
            'description' => "Pre-V1 balance of {$label} {$row['number']} brought into V1 (D-44). {$reference}",
            'client_id' => $row['client_id'], 'loan_id' => $kind === 'loan' ? $accountId : null,
        ]);
    }

    /**
     * After a savings opening journal is posted (called by SavingsJournalHooks outside the posting transaction): add one
     * `opening_balance` transaction for the reviewed amount. Refused, and left for follow-up, when the account's stored
     * balance changed since the journal was drafted or an opening balance already exists.
     */
    public function savingsOpeningPosted(object $journal): void
    {
        $tenant = (int) $journal->tenant_id;
        DB::transaction(function () use ($journal, $tenant) {
            $account = DB::table('savings_accounts')->where('tenant_id', $tenant)->where('id', (int) $journal->source_id)->lockForUpdate()->first();
            if ($account === null) {
                throw ValidationException::withMessages(['account' => 'The savings account of this opening journal no longer exists.']);
            }
            if (DB::table('savings_transactions')->where('tenant_id', $tenant)->where('savings_account_id', $account->id)
                ->where('transaction_type', 'opening_balance')->whereIn('status', ['posted', 'reversed'])->exists()) {
                return; // already applied
            }
            if (!Decimal::eq($account->ledger_balance, $journal->total_credit)) {
                throw ValidationException::withMessages(['amount' => "The stored balance of {$account->account_number} ({$account->ledger_balance}) differs from the posted opening journal ({$journal->total_credit}); reverse the journal and prepare it again."]);
            }
            $id = DB::table('savings_transactions')->insertGetId([
                'tenant_id' => $tenant, 'branch_id' => $account->branch_id, 'savings_account_id' => $account->id,
                'transaction_number' => 'OPEN-' . $account->id . '-' . $journal->id, 'transaction_type' => 'opening_balance',
                'amount' => Decimal::fmt($journal->total_credit), 'balance_after' => Decimal::fmt($journal->total_credit),
                'value_date' => $journal->posting_date, 'posted_at' => now(), 'journal_entry_id' => $journal->id, 'status' => 'posted',
                'initiated_by' => $journal->created_by, 'approved_by' => $journal->posted_by, 'purpose' => 'pre_v1_opening_balance',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            app(\App\Support\TenantAccess::class)->record('savings.opening_balance.recorded', 'savings_transactions', $id, null, [
                'journal_entry_id' => (int) $journal->id, 'amount' => Decimal::fmt($journal->total_credit),
                'pre_v1_rows_kept' => SavingsBalances::legacyRowCount($tenant, (int) $account->id)]);
        }, 3);
    }

    /**
     * The opening journal was reversed in Accounting: offset the opening transaction with a reversal row. The stored
     * balance is NOT changed, so the account is back to its pre-V1 state (blocked) and can be prepared again.
     */
    public function savingsOpeningReversed(object $original, object $reversal): void
    {
        $tenant = (int) $original->tenant_id;
        DB::transaction(function () use ($original, $reversal, $tenant) {
            DB::table('savings_accounts')->where('tenant_id', $tenant)->where('id', (int) $original->source_id)->lockForUpdate()->first(['id']);
            $tx = DB::table('savings_transactions')->where('tenant_id', $tenant)->where('journal_entry_id', $original->id)
                ->where('transaction_type', 'opening_balance')->lockForUpdate()->first();
            if ($tx === null || $tx->status !== 'posted') {
                return; // never applied, or already offset
            }
            $id = DB::table('savings_transactions')->insertGetId([
                'tenant_id' => $tenant, 'branch_id' => $tx->branch_id, 'savings_account_id' => $tx->savings_account_id,
                'transaction_number' => 'OPEN-REV-' . $tx->id, 'transaction_type' => 'reversal', 'amount' => $tx->amount,
                'balance_after' => '0.0000', 'value_date' => $reversal->posting_date, 'posted_at' => now(),
                'journal_entry_id' => $reversal->id, 'status' => 'posted', 'initiated_by' => $reversal->created_by,
                'approved_by' => $reversal->posted_by, 'related_transaction_id' => $tx->id,
                'reversal_reason' => mb_substr((string) ($reversal->reversal_reason ?: 'Opening journal reversed in Accounting'), 0, 1000),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('savings_transactions')->where('id', $tx->id)->update(['status' => 'reversed', 'reversed_by_id' => $id, 'updated_at' => now()]);
            app(\App\Support\TenantAccess::class)->record('savings.opening_balance.reversed', 'savings_transactions', (int) $tx->id,
                ['status' => 'posted'], ['status' => 'reversed', 'reversal_journal_id' => (int) $reversal->id]);
        }, 3);
    }
}
