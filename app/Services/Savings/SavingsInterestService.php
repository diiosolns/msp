<?php
namespace App\Services\Savings;

use App\Models\Savings\{SavingsAccount, SavingsInterestAccrual, SavingsTransaction};
use App\Support\Money\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Interest (Phase 7), by the product terms in SavingsTerms.
 *
 * Accrual: one row per account and calendar day (unique tenant/account/date; a second run for the same day adds
 * nothing), interest = that day's closing ledger balance (posted transactions with value date <= day) x annual rate
 * / 365, rounded half-up to 4 decimals. Accruals are memo items: they raise accrued_interest, not the balance, and
 * post no journal.
 *
 * Capitalisation: the unposted accruals of completed posting periods (all of them when closing) become one
 * interest_credit transaction and a domain journal (savings.interest: Dr interest expense / Cr savings deposits)
 * drafted by an accounting maker. When an independent checker posts it, capitaliseConfirmed (posting hook) credits
 * the account, marks the accruals posted with the journal and clears accrued_interest by the same amount, once.
 */
final class SavingsInterestService
{
    private const MAX_DAYS = 400;

    public function __construct(private readonly SavingsAccess $scope) {}

    /** @return array{created:int,amount:string,from:?string,through:string} */
    public function accrue(int $accountId, string $throughDate): array
    {
        $this->scope->authorize('savings.interest.post');
        $through = \Carbon\CarbonImmutable::parse($throughDate)->startOfDay();
        if ($through->greaterThan(today())) {
            throw ValidationException::withMessages(['through_date' => 'Interest cannot be accrued for a future date.']);
        }
        return DB::transaction(function () use ($accountId, $through) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($accountId);
            SavingsBalances::assertBacked($account, 'through_date');
            abort_unless($account->status === 'active', 422, 'Interest accrues on active accounts only.');
            $terms = SavingsTerms::interest($account->savingsProduct);
            $rate = (string) $account->savingsProduct->annual_interest_rate;
            $result = ['created' => 0, 'amount' => '0.0000', 'from' => null, 'through' => $through->toDateString()];
            if ($terms['calculation'] === 'none' || !Decimal::isPositive($rate)) {
                return $result;
            }
            $last = DB::table('savings_interest_accruals')->where('tenant_id', $account->tenant_id)->where('savings_account_id', $account->id)->max('accrual_date');
            $start = $last ? \Carbon\CarbonImmutable::parse($last)->addDay() : $this->activationDate($account);
            if ($start->greaterThan($through)) {
                return $result;
            }
            abort_if($start->diffInDays($through) + 1 > self::MAX_DAYS, 422, 'Accrue at most ' . self::MAX_DAYS . ' days per run.');
            $result['from'] = $start->toDateString();
            $total = 0;
            for ($day = $start; $day->lessThanOrEqualTo($through); $day = $day->addDay()) {
                $balance = max(0, SavingsBalances::ledgerUnits((int) $account->tenant_id, (int) $account->id, $day->toDateString()));
                $interest = Decimal::div(Decimal::mul(SavingsMoney::format($balance), $rate, 12), '36500', 4);
                SavingsInterestAccrual::query()->create([
                    'tenant_id' => $account->tenant_id, 'savings_account_id' => $account->id, 'accrual_date' => $day->toDateString(),
                    'opening_balance' => SavingsMoney::format($balance), 'interest_amount' => Decimal::fmt($interest),
                    'annual_rate' => $rate, 'posted' => false, 'journal_entry_id' => null,
                ]);
                $total += SavingsMoney::units(Decimal::fmt($interest));
                $result['created']++;
            }
            $account->accrued_interest = SavingsMoney::format(SavingsMoney::units((string) $account->accrued_interest) + $total);
            $account->save();
            $result['amount'] = SavingsMoney::format($total);
            $this->scope->audit('savings.interest.accrued', 'savings_accounts', $account->id, null, $result);
            return $result;
        }, 3);
    }

    /** Accrues every accessible active account whose product earns interest; unsupported terms are listed, not guessed. */
    public function accrueAll(string $throughDate): array
    {
        $this->scope->authorize('savings.interest.post');
        $out = ['accounts' => 0, 'created' => 0, 'skipped' => []];
        foreach ($this->scope->accounts()->where('status', 'active')->orderBy('id')->pluck('id') as $id) {
            try {
                $r = $this->accrue((int) $id, $throughDate);
                $out['accounts'] += $r['created'] > 0 ? 1 : 0;
                $out['created'] += $r['created'];
            } catch (ValidationException $e) {
                $out['skipped'][(int) $id] = implode(' ', collect($e->errors())->flatten()->all());
            }
        }
        return $out;
    }

    /**
     * Accounting maker: draft the capitalisation journal. Retry-safe: an interest credit already awaiting its
     * journal is returned with that journal. Returns the journal id.
     */
    public function prepareCapitalisation(int $accountId, string $postingDate, bool $closing = false): int
    {
        $this->scope->authorize('savings.interest.post');
        return DB::transaction(function () use ($accountId, $postingDate, $closing) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($accountId);
            SavingsBalances::assertBacked($account, 'posting_date');
            abort_unless($account->status === 'active', 422, 'Interest is capitalised on active accounts only.');
            $pending = SavingsTransaction::query()->where('tenant_id', $account->tenant_id)->where('savings_account_id', $account->id)
                ->where('transaction_type', 'interest_credit')->where('status', 'approved')->first();
            if (!$pending) {
                $terms = SavingsTerms::interest($account->savingsProduct);
                $through = $closing ? $postingDate : SavingsTerms::capitalisableThrough($terms['frequency'], $postingDate);
                $accruals = DB::table('savings_interest_accruals')->where('tenant_id', $account->tenant_id)->where('savings_account_id', $account->id)
                    ->where('posted', false)->whereNull('capitalised_by_transaction_id')->where('accrual_date', '<=', $through)->lockForUpdate()->get();
                $sum = 0;
                foreach ($accruals as $a) {
                    $sum += SavingsMoney::units((string) $a->interest_amount);
                }
                if ($sum <= 0) {
                    throw ValidationException::withMessages(['interest' => "No unposted interest of a completed period (through {$through}) to capitalise."]);
                }
                $pending = SavingsTransaction::query()->create([
                    'tenant_id' => $account->tenant_id, 'branch_id' => $account->branch_id, 'savings_account_id' => $account->id,
                    'transaction_number' => 'PENDING-' . (string) \Illuminate\Support\Str::uuid(), 'transaction_type' => 'interest_credit',
                    'amount' => SavingsMoney::format($sum), 'balance_after' => $account->ledger_balance, 'value_date' => $postingDate,
                    'posted_at' => null, 'payment_transaction_id' => null, 'journal_entry_id' => null, 'reversed_by_id' => null,
                    'status' => 'approved', 'initiated_by' => auth()->id(), 'approved_by' => null,
                ]);
                $pending->forceFill(['transaction_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $pending->tenant_id, 'savings_transaction'), 'purpose' => $closing ? 'closing' : null])->save();
                DB::table('savings_interest_accruals')->whereIn('id', $accruals->pluck('id'))->update(['capitalised_by_transaction_id' => $pending->id, 'updated_at' => now()]);
                $this->scope->audit('savings.interest.capitalisation_prepared', 'savings_transactions', $pending->id, null,
                    ['amount' => SavingsMoney::format($sum), 'through' => $through, 'accruals' => $accruals->count()]);
            }
            return app(\App\Services\Accounting\DomainJournalService::class)->draft([
                'source_module' => 'savings', 'source_type' => 'savings_interest', 'source_id' => (int) $pending->id,
                'event' => 'savings.interest', 'branch_id' => (int) $account->branch_id, 'amount' => (string) $pending->amount,
                'currency' => (string) $account->currency_code, 'posting_date' => $postingDate,
                'description' => 'Interest capitalisation ' . $pending->transaction_number . ' on ' . $account->account_number,
                'product_type' => 'savings', 'product_id' => (int) $account->savings_product_id, 'client_id' => (int) $account->client_id, 'prefix' => 'SIN',
            ]);
        }, 3);
    }

    /** Posting hook: the capitalisation journal is posted. Exactly once. */
    public function capitaliseConfirmed(int $transactionId, int $journalId): SavingsTransaction
    {
        $this->scope->authorize('savings.interest.post');
        return DB::transaction(function () use ($transactionId, $journalId) {
            $tx = $this->scope->related(SavingsTransaction::class)->whereKey($transactionId)->firstOrFail();
            $account = $this->scope->accounts()->whereKey($tx->savings_account_id)->lockForUpdate()->firstOrFail();
            $tx = $this->scope->related(SavingsTransaction::class)->whereKey($transactionId)->lockForUpdate()->firstOrFail();
            abort_unless($tx->transaction_type === 'interest_credit', 422);
            if (in_array($tx->status, ['posted', 'reversed'], true)) {
                abort_unless((int) $tx->journal_entry_id === $journalId, 409, 'Capitalised with another journal.');
                return $tx;
            }
            abort_unless($tx->status === 'approved', 422, 'The interest credit is not awaiting its journal.');
            $journal = DB::table('acc_journal_entries')->where('tenant_id', $tx->tenant_id)->where('id', $journalId)->lockForUpdate()->first();
            $amount = SavingsMoney::units((string) $tx->amount);
            abort_unless($journal && $journal->status === 'posted' && $journal->reversed_by_id === null
                && $journal->source_module === 'savings' && $journal->source_type === 'savings_interest' && (int) $journal->source_id === (int) $tx->id
                && (int) $journal->branch_id === (int) $tx->branch_id
                && SavingsMoney::units((string) $journal->total_debit) === $amount && SavingsMoney::units((string) $journal->total_credit) === $amount, 422,
                'A posted interest journal of exactly this credit is required.');
            $accruals = DB::table('savings_interest_accruals')->where('tenant_id', $tx->tenant_id)->where('capitalised_by_transaction_id', $tx->id)->lockForUpdate()->get();
            $sum = 0;
            foreach ($accruals as $a) {
                abort_if((bool) $a->posted, 422, 'An accrual of this credit is already posted.');
                $sum += SavingsMoney::units((string) $a->interest_amount);
            }
            abort_unless($sum === $amount, 422, 'The accruals behind this credit changed; prepare it again.');
            $ledger = SavingsMoney::units((string) $account->ledger_balance) + $amount;
            $accrued = SavingsMoney::units((string) $account->accrued_interest) - $amount;
            abort_if($accrued < 0, 422, 'Accrued interest would become negative.');
            DB::table('savings_interest_accruals')->whereIn('id', $accruals->pluck('id'))->update(['posted' => true, 'journal_entry_id' => $journalId, 'updated_at' => now()]);
            $tx->update(['status' => 'posted', 'posted_at' => now(), 'journal_entry_id' => $journalId, 'balance_after' => SavingsMoney::format($ledger),
                'approved_by' => $journal->posted_by ?? null]);
            $account->forceFill(['ledger_balance' => SavingsMoney::format($ledger), 'accrued_interest' => SavingsMoney::format($accrued)])->save();
            SavingsBalances::refresh($account, $this->scope);
            $this->scope->audit('savings.interest.capitalised', 'savings_transactions', $tx->id, null,
                ['amount' => SavingsMoney::format($amount), 'journal_entry_id' => $journalId, 'accruals' => $accruals->count()]);
            return $tx;
        }, 3);
    }

    /**
     * Kept entry point: a single accrual is posted only through the posted capitalisation journal that covers it.
     * Verifies the evidence (journal posted, source, amount) by delegating to capitaliseConfirmed.
     */
    public function postConfirmed(int $id, int $journalId): SavingsInterestAccrual
    {
        $this->scope->authorize('savings.interest.post');
        $accrual = $this->scope->related(SavingsInterestAccrual::class)->findOrFail($id);
        if ($accrual->posted) {
            abort_unless((int) $accrual->journal_entry_id === $journalId, 409, 'Posted with another journal.');
            return $accrual;
        }
        $txId = (int) ($accrual->capitalised_by_transaction_id ?? 0);
        if ($txId === 0) {
            throw ValidationException::withMessages(['journal' => 'This accrual is not part of a capitalisation; prepare the capitalisation journal first.']);
        }
        $this->capitaliseConfirmed($txId, $journalId);
        return $accrual->fresh();
    }

    private function activationDate(SavingsAccount $account): \Carbon\CarbonImmutable
    {
        $first = DB::table('savings_transactions')->where('tenant_id', $account->tenant_id)->where('savings_account_id', $account->id)
            ->where('status', 'posted')->min('value_date');
        $date = $account->activated_at ?? $first ?? $account->opened_at;
        return \Carbon\CarbonImmutable::parse($date)->startOfDay();
    }
}
