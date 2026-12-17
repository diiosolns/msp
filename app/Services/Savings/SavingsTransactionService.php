<?php
namespace App\Services\Savings;

use App\Models\Savings\{SavingsAccount, SavingsTransaction};
use App\Services\Accounting\DomainJournalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deposits and withdrawals: instruction (teller) -> approval (independent checker) -> settlement (cash/bank/provider
 * evidence, confirmation, domain journal, accounting checker) -> postConfirmed. Payment instructions and ledger posting
 * are deliberately separate: nothing changes a balance until the settlement journal is posted, and the posting
 * re-verifies the settlement evidence itself. A withdrawal's fixed product fee is charged in the same journal
 * (savings.withdrawal for the payout + savings.withdrawal.fee) and posted as its own 'fee' transaction.
 * Reversal: a maker drafts the compensating journal; posting it by an accounting checker applies reverseConfirmed.
 */
final class SavingsTransactionService
{
    public function __construct(private readonly SavingsAccess $scope) {}

    public function initiate(int $accountId, string $type, array $data): SavingsTransaction
    {
        abort_unless(in_array($type, ['deposit','withdrawal'], true), 422);
        $this->scope->authorize($type === 'deposit' ? 'savings.deposits.create' : 'savings.withdrawals.create');
        $amount = SavingsMoney::units((string) $data['amount']);
        abort_unless($amount > 0, 422, 'Amount must be positive.');
        $closing = $type === 'withdrawal' && !empty($data['closing']);
        return DB::transaction(function () use ($accountId, $type, $data, $amount, $closing) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($accountId);
            SavingsBalances::assertBacked($account);
            $product = $account->savingsProduct;
            $purpose = null;
            $fee = 0;
            if ($type === 'deposit' && $account->status === 'approved') {
                // Opening deposit: activates the account once posted.
                $minimum = SavingsMoney::units((string) $product->min_opening_balance);
                if ($amount < $minimum) {
                    throw ValidationException::withMessages(['amount' => 'The opening deposit must be at least ' . SavingsMoney::format($minimum) . '.']);
                }
                if ($account->savingsTransactions()->whereIn('status', ['pending', 'approved'])->exists()) {
                    throw ValidationException::withMessages(['amount' => 'An opening deposit is already awaiting settlement.']);
                }
                $purpose = 'opening';
            } else {
                abort_unless($account->status === 'active', 422, 'Account is not active.');
            }
            if ($type === 'withdrawal') {
                $available = SavingsBalances::refresh($account, $this->scope);
                $fee = SavingsTerms::withdrawalFee($product);
                if ($closing) {
                    $this->assertClosingWithdrawal($account, $amount, $fee);
                    $purpose = 'closing';
                } elseif ($amount + $fee > SavingsBalances::withdrawableUnits($account, $available)) {
                    throw ValidationException::withMessages(['amount' => 'Insufficient available funds after holds, the minimum balance ('
                        . SavingsMoney::format(SavingsMoney::units((string) $product->min_balance)) . '), pending withdrawals and the withdrawal fee ('
                        . SavingsMoney::format($fee) . '). Withdrawable now: ' . SavingsMoney::format(max(0, SavingsBalances::withdrawableUnits($account, $available) - $fee)) . '.']);
                }
                // withdrawal_limit is product-specific: enforce a daily count only when > 0.
                if ((int) $product->withdrawal_limit > 0) {
                    $count = $account->savingsTransactions()->where('transaction_type', 'withdrawal')
                        ->whereIn('status', ['pending','approved','posted'])
                        ->whereDate('value_date', $data['value_date'] ?? today()->toDateString())->count();
                    if ($count >= (int) $product->withdrawal_limit) {
                        throw ValidationException::withMessages(['amount' => 'Daily withdrawal limit reached.']);
                    }
                }
            }
            $transaction = SavingsTransaction::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'branch_id' => $account->branch_id,
                'savings_account_id' => $account->id,
                'transaction_number' => 'PENDING-' . (string) \Illuminate\Support\Str::uuid(),
                'transaction_type' => $type, 'amount' => SavingsMoney::format($amount),
                'balance_after' => $account->ledger_balance, 'value_date' => $data['value_date'] ?? today(),
                'posted_at' => null, 'payment_transaction_id' => null, 'journal_entry_id' => null,
                'reversed_by_id' => null, 'status' => 'pending', 'initiated_by' => auth()->id(), 'approved_by' => null,
            ]);
            $transaction->forceFill(['transaction_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $transaction->tenant_id, 'savings_transaction'),
                'purpose' => $purpose, 'fee_amount' => $type === 'withdrawal' ? SavingsMoney::format($fee) : null])->save();
            $this->scope->audit('savings.transaction.initiated', 'savings_transactions', $transaction->id, null, $transaction->fresh()->toArray());
            return $transaction->fresh();
        }, 3);
    }

    public function approve(int $id): SavingsTransaction
    {
        $this->scope->authorize('savings.transactions.approve');
        return DB::transaction(function () use ($id) {
            $tx = $this->scope->related(SavingsTransaction::class)->findOrFail($id);
            $account = $this->scope->accounts()->whereKey($tx->savings_account_id)->lockForUpdate()->firstOrFail();
            $tx = $this->scope->related(SavingsTransaction::class)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($tx->status === 'pending', 422, 'Only pending transactions can be approved.');
            abort_unless((int) $tx->initiated_by !== (int) auth()->id(), 422, 'Maker-checker approval is required.');
            if ($tx->transaction_type === 'withdrawal') {
                // Holds placed after the instruction count: re-check before money can leave.
                $available = SavingsBalances::refresh($account, $this->scope);
                $need = SavingsMoney::units((string) $tx->amount) + SavingsMoney::units((string) ($tx->fee_amount ?? '0'));
                if ($tx->purpose === 'closing') {
                    $this->assertClosingWithdrawal($account, SavingsMoney::units((string) $tx->amount), SavingsMoney::units((string) ($tx->fee_amount ?? '0')), $tx->id);
                } elseif ($need > SavingsBalances::withdrawableUnits($account, $available, $tx->id)) {
                    throw ValidationException::withMessages(['amount' => 'The balance no longer covers this withdrawal (holds, minimum balance or other withdrawals).']);
                }
            }
            $tx->update(['status' => 'approved', 'approved_by' => auth()->id()]);
            $this->scope->audit('savings.transaction.approved', 'savings_transactions', $tx->id);
            return $tx;
        }, 3);
    }

    public function cancel(int $id): SavingsTransaction
    {
        $this->scope->authorize('savings.transactions.cancel');
        return DB::transaction(function () use ($id) {
            $tx = $this->scope->related(SavingsTransaction::class)->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($tx->status, ['pending','approved'], true), 422, 'Posted transactions cannot be cancelled.');
            $inFlight = DB::table('pay_transactions')->where('tenant_id', $this->scope->tenantId())->where('source_type', 'savings_' . $tx->transaction_type)
                ->where('source_id', $tx->id)->whereNotIn('settlement_status', ['cancelled', 'failed'])->exists();
            abort_if($inFlight, 422, 'A settlement is open for this instruction; cancel or fail the settlement first.');
            $tx->update(['status' => 'cancelled']);
            $this->scope->audit('savings.transaction.cancelled', 'savings_transactions', $tx->id);
            return $tx;
        }, 3);
    }

    /** Call only from a trusted settlement integration after verifying external evidence. */
    public function postConfirmed(int $id, int $paymentTransactionId, int $journalEntryId): SavingsTransaction
    {
        $this->scope->authorize('savings.transactions.post');
        return DB::transaction(function () use ($id, $paymentTransactionId, $journalEntryId) {
            $tx = $this->scope->related(SavingsTransaction::class)->whereKey($id)->firstOrFail();
            $account = $this->scope->accounts()->whereKey($tx->savings_account_id)->lockForUpdate()->firstOrFail();
            $tx = $this->scope->related(SavingsTransaction::class)->whereKey($id)->lockForUpdate()->firstOrFail();
            if (in_array($tx->status, ['posted', 'reversed'], true)) {
                abort_unless((int) $tx->payment_transaction_id === $paymentTransactionId
                    && (int) $tx->journal_entry_id === $journalEntryId, 409, 'Posting evidence does not match.');
                return $tx;
            }
            abort_unless($tx->status === 'approved', 422, 'Approval is required before posting.');
            abort_unless($paymentTransactionId > 0 && $journalEntryId > 0, 422, 'Payment and journal evidence required.');
            $this->assertConfirmedEvidence($tx, $paymentTransactionId, $journalEntryId);
            $amount = SavingsMoney::units((string) $tx->amount);
            $fee = SavingsMoney::units((string) ($tx->fee_amount ?? '0'));
            $available = SavingsBalances::refresh($account, $this->scope);
            $ledger = SavingsMoney::units((string) $account->ledger_balance);
            $delta = $tx->transaction_type === 'deposit' ? $amount : -($amount + $fee);
            if ($tx->transaction_type === 'withdrawal') {
                $minimum = $tx->purpose === 'closing' ? 0 : SavingsMoney::units((string) $account->savingsProduct->min_balance);
                if ($available + $delta < $minimum) {
                    throw ValidationException::withMessages(['amount' => 'Insufficient available funds or minimum balance breached at posting.']);
                }
            }
            abort_unless($ledger + $delta >= 0, 422, 'The ledger balance cannot become negative.');
            $afterAmount = $tx->transaction_type === 'deposit' ? $ledger + $amount : $ledger - $amount;
            $tx->update(['balance_after' => SavingsMoney::format($afterAmount), 'payment_transaction_id' => $paymentTransactionId,
                'journal_entry_id' => $journalEntryId, 'posted_at' => now(), 'status' => 'posted']);
            if ($fee > 0) {
                $feeTx = SavingsTransaction::query()->create([
                    'tenant_id' => $tx->tenant_id, 'branch_id' => $tx->branch_id, 'savings_account_id' => $account->id,
                    'transaction_number' => 'PENDING-' . (string) \Illuminate\Support\Str::uuid(), 'transaction_type' => 'fee',
                    'amount' => SavingsMoney::format($fee), 'balance_after' => SavingsMoney::format($ledger + $delta), 'value_date' => $tx->value_date,
                    'posted_at' => now(), 'payment_transaction_id' => null, 'journal_entry_id' => $journalEntryId, 'reversed_by_id' => null,
                    'status' => 'posted', 'initiated_by' => $tx->initiated_by, 'approved_by' => $tx->approved_by,
                ]);
                $feeTx->forceFill(['transaction_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $feeTx->tenant_id, 'savings_transaction'), 'related_transaction_id' => $tx->id])->save();
                $this->scope->audit('savings.fee.posted', 'savings_transactions', $feeTx->id, null, $feeTx->fresh()->toArray());
            }
            $account->ledger_balance = SavingsMoney::format($ledger + $delta);
            $account->save();
            SavingsBalances::refresh($account, $this->scope);
            if ($tx->purpose === 'opening' && $account->status === 'approved') {
                $account->forceFill(['status' => 'active', 'activated_at' => now()])->save();
                $this->scope->audit('savings.account.activated', 'savings_accounts', $account->id, ['status' => 'approved'], ['status' => 'active', 'opening_transaction_id' => $tx->id]);
            }
            if ($tx->purpose === 'closing') {
                $account->refresh();
                app(SavingsAccountService::class)->assertClosable($account);
                $account->update(['status' => 'closed', 'closed_at' => now()]);
                $this->scope->audit('savings.account.closed', 'savings_accounts', $account->id, ['status' => 'active'], ['status' => 'closed', 'closing_transaction_id' => $tx->id]);
            }
            $this->scope->audit('savings.transaction.posted', 'savings_transactions', $tx->id, null, $tx->fresh()->toArray());
            return $tx;
        }, 3);
    }

    /**
     * Maker drafts the compensating journal of a posted deposit, withdrawal (with its fee) or interest credit. The
     * account changes only when an accounting checker posts that journal (SavingsJournalHooks -> reverseConfirmed).
     */
    public function requestReversal(int $id, string $reason): int
    {
        $this->scope->authorize('savings.transactions.reverse');
        $tx = $this->scope->related(SavingsTransaction::class)->findOrFail($id);
        abort_unless(in_array($tx->transaction_type, ['deposit', 'withdrawal', 'interest_credit'], true), 422, 'Only deposits, withdrawals and interest credits can be reversed.');
        abort_unless($tx->status === 'posted' && $tx->journal_entry_id, 422, 'Only a posted transaction with its journal can be reversed.');
        $account = $tx->savingsAccount;
        abort_unless(in_array($account->status, ['active', 'approved'], true), 422, 'The account is ' . $account->status . '.');
        $journal = DB::table('acc_journal_entries')->where('tenant_id', $this->scope->tenantId())->where('id', $tx->journal_entry_id)->first();
        abort_unless($journal && $journal->status === 'posted' && !$journal->reversed_by_id, 422, 'The journal is not posted or is already reversed.');
        if ($tx->transaction_type !== 'withdrawal') {
            // Reversing a credit takes money back: it must still be there (after holds).
            $available = SavingsMoney::units((string) $account->available_balance);
            if ($available < SavingsMoney::units((string) $tx->amount)) {
                throw ValidationException::withMessages(['reason' => 'The credited funds are no longer available on the account (withdrawn or on hold); reversal refused.']);
            }
        }
        $draft = app(\App\Services\Accounting\JournalService::class)->prepareReversal((int) $journal->id,
            Request::create('', 'POST', ['reason' => 'Savings ' . $tx->transaction_number . ': ' . $reason, 'posting_date' => now()->toDateString()]));
        $this->scope->audit('savings.transaction.reversal_requested', 'savings_transactions', $tx->id, null, ['reversal_journal_id' => $draft, 'reason' => $reason]);
        return $draft;
    }

    /** Applies a posted compensating journal to the account, exactly once. */
    public function reverseConfirmed(int $id, int $reversalJournalId, string $reason): SavingsTransaction
    {
        $this->scope->authorize('savings.transactions.reverse');
        return DB::transaction(function () use ($id, $reversalJournalId, $reason) {
            $tx = $this->scope->related(SavingsTransaction::class)->whereKey($id)->firstOrFail();
            $account = $this->scope->accounts()->whereKey($tx->savings_account_id)->lockForUpdate()->firstOrFail();
            $tx = $this->scope->related(SavingsTransaction::class)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($tx->status === 'reversed') {
                $existing = SavingsTransaction::query()->where('tenant_id', $tx->tenant_id)->find($tx->reversed_by_id);
                abort_unless($existing && (int) $existing->journal_entry_id === $reversalJournalId, 409, 'Already reversed by another journal.');
                return $existing;
            }
            abort_unless($tx->status === 'posted', 422, 'Only a posted transaction can be reversed.');
            $journal = DB::table('acc_journal_entries')->where('tenant_id', $tx->tenant_id)->where('id', $reversalJournalId)->lockForUpdate()->first();
            $original = DB::table('acc_journal_entries')->where('tenant_id', $tx->tenant_id)->where('id', $tx->journal_entry_id)->first();
            abort_unless($journal && $original && $journal->status === 'posted' && $journal->source_type === 'reversal_draft'
                && (int) $journal->source_id === (int) $original->id && (int) $original->reversed_by_id === (int) $journal->id
                && SavingsMoney::units((string) $journal->total_debit) === SavingsMoney::units((string) $original->total_credit), 422,
                'A posted compensating journal of this transaction\'s journal is required.');
            $fees = $tx->transaction_type === 'withdrawal'
                ? SavingsTransaction::query()->where('tenant_id', $tx->tenant_id)->where('related_transaction_id', $tx->id)->where('transaction_type', 'fee')->where('status', 'posted')->lockForUpdate()->get()
                : collect();
            $ledger = SavingsMoney::units((string) $account->ledger_balance);
            $delta = -SavingsBalances::signed($tx);
            foreach ($fees as $f) {
                $delta -= SavingsBalances::signed($f);
            }
            $available = SavingsBalances::refresh($account, $this->scope);
            if ($ledger + $delta < 0 || $available + $delta < 0) {
                throw ValidationException::withMessages(['reason' => 'The reversal would make the account balance negative; resolve the account first.']);
            }
            $reversals = [];
            foreach ($fees->prepend($tx) as $item) {
                $rev = SavingsTransaction::query()->create([
                    'tenant_id' => $tx->tenant_id, 'branch_id' => $tx->branch_id, 'savings_account_id' => $account->id,
                    'transaction_number' => 'PENDING-' . (string) \Illuminate\Support\Str::uuid(), 'transaction_type' => 'reversal',
                    'amount' => $item->amount, 'balance_after' => '0', 'value_date' => now()->toDateString(), 'posted_at' => now(),
                    'payment_transaction_id' => null, 'journal_entry_id' => $reversalJournalId, 'reversed_by_id' => null,
                    'status' => 'posted', 'initiated_by' => auth()->id(), 'approved_by' => $journal->posted_by ?? null,
                ]);
                $ledger -= SavingsBalances::signed($item);
                $rev->forceFill(['transaction_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $rev->tenant_id, 'savings_transaction'), 'related_transaction_id' => $item->id,
                    'reversal_reason' => mb_substr($reason, 0, 1000), 'balance_after' => SavingsMoney::format($ledger)])->save();
                $item->forceFill(['status' => 'reversed', 'reversed_by_id' => $rev->id])->save();
                $reversals[] = $rev;
            }
            $account->ledger_balance = SavingsMoney::format($ledger);
            if ($tx->transaction_type === 'interest_credit') {
                // Capitalisation undone: its accruals become unposted interest again.
                $restored = DB::table('savings_interest_accruals')->where('tenant_id', $tx->tenant_id)->where('capitalised_by_transaction_id', $tx->id)->get();
                DB::table('savings_interest_accruals')->where('tenant_id', $tx->tenant_id)->where('capitalised_by_transaction_id', $tx->id)
                    ->update(['posted' => false, 'journal_entry_id' => null, 'capitalised_by_transaction_id' => null, 'updated_at' => now()]);
                $sum = 0;
                foreach ($restored as $r) {
                    $sum += SavingsMoney::units((string) $r->interest_amount);
                }
                $account->accrued_interest = SavingsMoney::format(SavingsMoney::units((string) $account->accrued_interest) + $sum);
            }
            $account->save();
            SavingsBalances::refresh($account, $this->scope);
            $this->scope->audit('savings.transaction.reversed', 'savings_transactions', $tx->id, ['status' => 'posted'],
                ['status' => 'reversed', 'reversal_transaction_ids' => array_map(fn ($r) => $r->id, $reversals), 'reversal_journal_id' => $reversalJournalId, 'reason' => $reason]);
            return $reversals[0];
        }, 3);
    }

    /** A closing withdrawal takes the whole balance (less its fee) and leaves nothing behind. Account locked. */
    private function assertClosingWithdrawal(SavingsAccount $account, int $amount, int $fee, ?int $exceptId = null): void
    {
        $ledger = SavingsMoney::units((string) $account->ledger_balance);
        $blocked = $account->savingsHolds()->where('status', 'active')->exists()
            || $account->savingsTransactions()->whereIn('status', ['pending', 'approved'])->when($exceptId, fn ($q) => $q->where('id', '<>', $exceptId))->exists()
            || SavingsMoney::units((string) $account->accrued_interest) !== 0
            || $account->savingsInterestAccruals()->where('posted', false)->exists();
        if ($blocked) {
            throw ValidationException::withMessages(['amount' => 'Before a closing withdrawal: release holds, finish pending transactions and capitalise accrued interest.']);
        }
        if ($amount + $fee !== $ledger) {
            throw ValidationException::withMessages(['amount' => 'A closing withdrawal must be the whole balance less the withdrawal fee: ' . SavingsMoney::format(max(0, $ledger - $fee)) . '.']);
        }
    }

    /**
     * Phase 5 (V1-D49): the settlement handoff supplies the evidence; this re-verifies it independently.
     * Completed payment of the transaction amount and posted, unreversed, balanced journal of the amount plus the
     * withdrawal fee whose channel lines equal the payment, for exactly this savings transaction (source type/id),
     * branch, the account currency and the right direction; neither consumed elsewhere.
     */
    private function assertConfirmedEvidence(SavingsTransaction $tx, int $paymentId, int $journalId): void
    {
        $tenant = $this->scope->tenantId();
        $account = $tx->savingsAccount;
        $type = 'savings_' . $tx->transaction_type;
        $direction = $tx->transaction_type === 'deposit' ? 'inbound' : 'outbound';
        $payment = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', $paymentId)->lockForUpdate()->first();
        $journal = DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('id', $journalId)->lockForUpdate()->first();
        $currency = strtoupper((string) $account->currency_code);
        $amount = SavingsMoney::units((string) $tx->amount);
        $total = $amount + SavingsMoney::units((string) ($tx->fee_amount ?? '0'));
        $paymentOk = $payment && $payment->status === 'completed' && $payment->completed_at
            && (int) $payment->branch_id === (int) $tx->branch_id && $payment->direction === $direction
            && strtoupper($payment->currency_code) === $currency && SavingsMoney::units((string) $payment->amount) === $amount
            && $payment->source_type === $type && (int) $payment->source_id === (int) $tx->id
            && ($payment->client_id === null || (int) $payment->client_id === (int) $account->client_id);
        if (!$paymentOk) {
            throw ValidationException::withMessages(['payment' => 'A completed payment for this savings transaction, amount, currency and direction is required.']);
        }
        $channel = $journal ? DomainJournalService::channelAmount($journal) : null;
        $journalOk = $journal && $journal->status === 'posted' && $journal->posted_at && $journal->reversed_by_id === null
            && (int) $journal->branch_id === (int) $tx->branch_id && strtoupper($journal->currency_code) === $currency
            && SavingsMoney::units((string) $journal->total_debit) === SavingsMoney::units((string) $journal->total_credit)
            && SavingsMoney::units((string) $journal->total_debit) === $total
            && ($channel === null ? $total === $amount : SavingsMoney::units(\App\Support\Money\Decimal::fmt($channel)) === $amount)
            && $journal->source_type === $type && (int) $journal->source_id === (int) $tx->id;
        if (!$journalOk) {
            throw ValidationException::withMessages(['journal' => 'A posted, balanced journal for this savings transaction (amount plus fee) is required.']);
        }
        $used = SavingsTransaction::query()->where('tenant_id', $tenant)->where('id', '<>', $tx->id)
            ->where(fn ($q) => $q->where('payment_transaction_id', $paymentId)
                ->orWhere(fn ($q) => $q->where('journal_entry_id', $journalId)->where(fn ($q) => $q->where('transaction_type', '<>', 'fee')->orWhere('related_transaction_id', '<>', $tx->id))))
            ->exists();
        if ($used) {
            throw ValidationException::withMessages(['payment' => 'This settlement evidence is already used by another savings transaction.']);
        }
    }
}
