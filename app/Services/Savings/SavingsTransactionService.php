<?php
namespace App\Services\Savings;

use App\Models\Savings\{SavingsAccount, SavingsTransaction};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Payment instructions and ledger posting are deliberately separate. */
final class SavingsTransactionService
{
    public function __construct(private readonly SavingsAccess $scope) {}
    public function initiate(int $accountId, string $type, array $data): SavingsTransaction
    {
        abort_unless(in_array($type, ['deposit','withdrawal'], true), 422);
        $this->scope->authorize($type === 'deposit' ? 'savings.deposits.create' : 'savings.withdrawals.create');
        $amount = SavingsMoney::units((string) $data['amount']);
        abort_unless($amount > 0, 422, 'Amount must be positive.');
        return DB::transaction(function () use ($accountId, $type, $data, $amount) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($accountId);
            abort_unless($account->status === 'active', 422, 'Account is not active.');
            if ($type === 'withdrawal') {
                $product = $account->savingsProduct;
                $available = SavingsMoney::units((string) $account->available_balance);
                $minimum = SavingsMoney::units((string) $product->min_balance);
                $pending = $account->savingsTransactions()->where('transaction_type', 'withdrawal')
                    ->whereIn('status', ['pending','approved'])->sum('amount');
                abort_unless($amount + SavingsMoney::units((string) $pending) <= $available - $minimum, 422,
                    'Insufficient available funds after minimum balance and pending withdrawals.');
                // withdrawal_limit is product-specific: enforce a daily count only when > 0.
                if ((int) $product->withdrawal_limit > 0) {
                    $count = $account->savingsTransactions()->where('transaction_type', 'withdrawal')
                        ->whereIn('status', ['pending','approved','posted'])
                        ->whereDate('value_date', $data['value_date'] ?? today()->toDateString())->count();
                    abort_unless($count < (int) $product->withdrawal_limit, 422, 'Daily withdrawal limit reached.');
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
            $transaction->update(['transaction_number' => 'ST-' . str_pad((string) $transaction->id, 9, '0', STR_PAD_LEFT)]);
            $this->scope->audit('savings.transaction.initiated', 'savings_transactions', $transaction->id, null, $transaction->toArray());
            return $transaction->fresh();
        }, 3);
    }
    public function approve(int $id): SavingsTransaction
    {
        $this->scope->authorize('savings.transactions.approve');
        return DB::transaction(function () use ($id) {
            $tx = $this->scope->related(SavingsTransaction::class)->lockForUpdate()->findOrFail($id);
            abort_unless($tx->status === 'pending', 422, 'Only pending transactions can be approved.');
            abort_unless((int) $tx->initiated_by !== (int) auth()->id(), 422, 'Maker-checker approval is required.');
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
            if ($tx->status === 'posted') {
                abort_unless((int) $tx->payment_transaction_id === $paymentTransactionId
                    && (int) $tx->journal_entry_id === $journalEntryId, 409, 'Posting evidence does not match.');
                return $tx;
            }
            abort_unless($tx->status === 'approved', 422, 'Approval is required before posting.');
            // DB existence alone does not prove payment settlement or balanced journal posting.
            // Your integration MUST verify status, tenant, currency, amount and account ownership.
            abort_unless($paymentTransactionId > 0 && $journalEntryId > 0, 422, 'Payment and journal evidence required.');
            $this->assertConfirmedEvidence($tx, $paymentTransactionId, $journalEntryId);
            $amount = SavingsMoney::units((string) $tx->amount);
            $ledger = SavingsMoney::units((string) $account->ledger_balance);
            $available = SavingsMoney::units((string) $account->available_balance);
            $newLedger = $ledger + ($tx->transaction_type === 'deposit' ? $amount : -$amount);
            $newAvailable = $available + ($tx->transaction_type === 'deposit' ? $amount : -$amount);
            if ($tx->transaction_type === 'withdrawal') {
                $minimum = SavingsMoney::units((string) $account->savingsProduct->min_balance);
                abort_unless($newAvailable >= $minimum, 422, 'Insufficient available funds or minimum balance breached.');
            }
            abort_unless($newLedger >= 0 && $newAvailable >= 0, 422);
            $account->update(['ledger_balance' => SavingsMoney::format($newLedger), 'available_balance' => SavingsMoney::format($newAvailable)]);
            $tx->update(['balance_after' => SavingsMoney::format($newLedger), 'payment_transaction_id' => $paymentTransactionId,
                'journal_entry_id' => $journalEntryId, 'posted_at' => now(), 'status' => 'posted']);
            $this->scope->audit('savings.transaction.posted', 'savings_transactions', $tx->id, null, $tx->toArray());
            return $tx;
        }, 3);
    }
    /**
     * Phase 5 (V1-D49): the settlement handoff supplies the evidence; this re-verifies it independently.
     * Completed payment and posted, unreversed, balanced journal for exactly this savings transaction (source
     * type/id), branch, amount, the account currency and the right direction; neither consumed elsewhere.
     */
    private function assertConfirmedEvidence(SavingsTransaction $tx, int $paymentId, int $journalId): void
    {
        $tenant = $this->scope->tenantId();
        $account = $tx->savingsAccount;
        $type = 'savings_' . $tx->transaction_type;
        $direction = $tx->transaction_type === 'deposit' ? 'inbound' : 'outbound';
        $payment = \Illuminate\Support\Facades\DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', $paymentId)->lockForUpdate()->first();
        $journal = \Illuminate\Support\Facades\DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('id', $journalId)->lockForUpdate()->first();
        $currency = strtoupper((string) $account->currency_code);
        $paymentOk = $payment && $payment->status === 'completed' && $payment->completed_at
            && (int) $payment->branch_id === (int) $tx->branch_id && $payment->direction === $direction
            && strtoupper($payment->currency_code) === $currency && SavingsMoney::units((string) $payment->amount) === SavingsMoney::units((string) $tx->amount)
            && $payment->source_type === $type && (int) $payment->source_id === (int) $tx->id
            && ($payment->client_id === null || (int) $payment->client_id === (int) $account->client_id);
        if (!$paymentOk) {
            throw ValidationException::withMessages(['payment' => 'A completed payment for this savings transaction, amount, currency and direction is required.']);
        }
        $journalOk = $journal && $journal->status === 'posted' && $journal->posted_at && $journal->reversed_by_id === null
            && (int) $journal->branch_id === (int) $tx->branch_id && strtoupper($journal->currency_code) === $currency
            && SavingsMoney::units((string) $journal->total_debit) === SavingsMoney::units((string) $journal->total_credit)
            && SavingsMoney::units((string) $journal->total_debit) === SavingsMoney::units((string) $tx->amount)
            && $journal->source_type === $type && (int) $journal->source_id === (int) $tx->id;
        if (!$journalOk) {
            throw ValidationException::withMessages(['journal' => 'A posted, balanced journal for this savings transaction is required.']);
        }
        $used = SavingsTransaction::query()->where('tenant_id', $tenant)->where('id', '<>', $tx->id)
            ->where(fn ($q) => $q->where('payment_transaction_id', $paymentId)->orWhere('journal_entry_id', $journalId))->exists();
        if ($used) {
            throw ValidationException::withMessages(['payment' => 'This settlement evidence is already used by another savings transaction.']);
        }
    }
}
