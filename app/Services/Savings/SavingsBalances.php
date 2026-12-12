<?php

namespace App\Services\Savings;

use App\Models\Savings\SavingsAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Balances derived from the ledger (posted savings transactions) and active restrictions (holds).
 *
 *  ledger     = signed sum of posted transactions: deposit, interest_credit (+); withdrawal, fee (-);
 *               reversal (the opposite sign of the transaction it reverses);
 *  available  = ledger - active holds that have not expired;
 *  withdrawable = available - product minimum balance - withdrawals (with their fees) awaiting settlement.
 *
 * The stored ledger_balance / available_balance columns are maintained by the posting services in the same
 * transaction as the savings transaction, and refreshed from here; the reconciliation reports any difference.
 */
final class SavingsBalances
{
    /** opening_balance (D-44): a reviewed pre-V1 balance brought in by a posted opening journal. */
    public const CREDIT = ['deposit', 'interest_credit', 'opening_balance'];
    public const DEBIT = ['withdrawal', 'fee'];

    /** Signed amount of one posted transaction in units (reversal: the opposite of its original). */
    public static function signed(object $tx, ?object $original = null): int
    {
        $units = SavingsMoney::units((string) $tx->amount);
        if (in_array($tx->transaction_type, self::CREDIT, true)) {
            return $units;
        }
        if (in_array($tx->transaction_type, self::DEBIT, true)) {
            return -$units;
        }
        if ($tx->transaction_type === 'reversal' && $original) {
            return -self::signed($original);
        }
        return 0;
    }

    /** Ledger in units from posted transactions, optionally through a value date. */
    public static function ledgerUnits(int $tenantId, int $accountId, ?string $throughDate = null): int
    {
        // A reversed transaction stays in the ledger; its posted reversal row offsets it.
        $q = DB::table('savings_transactions')->where('tenant_id', $tenantId)->where('savings_account_id', $accountId)->whereIn('status', ['posted', 'reversed']);
        if ($throughDate !== null) {
            $q->where('value_date', '<=', $throughDate);
        }
        $sum = 0;
        $rows = $q->get(['id', 'transaction_type', 'amount', 'related_transaction_id']);
        $originals = DB::table('savings_transactions')->where('tenant_id', $tenantId)
            ->whereIn('id', $rows->where('transaction_type', 'reversal')->pluck('related_transaction_id')->filter()->all())
            ->get(['id', 'transaction_type', 'amount'])->keyBy('id');
        foreach ($rows as $r) {
            $sum += self::signed($r, $r->transaction_type === 'reversal' ? $originals->get($r->related_transaction_id) : null);
        }
        return $sum;
    }

    /** Active, unexpired holds in units. */
    public static function holdUnits(int $tenantId, int $accountId): int
    {
        $sum = DB::table('savings_holds')->where('tenant_id', $tenantId)->where('savings_account_id', $accountId)->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->sum('amount');
        return SavingsMoney::units((string) ($sum ?: '0'));
    }

    /** Withdrawals (and their fees) initiated but not yet posted, in units. */
    public static function pendingWithdrawalUnits(int $tenantId, int $accountId, ?int $exceptId = null): int
    {
        $rows = DB::table('savings_transactions')->where('tenant_id', $tenantId)->where('savings_account_id', $accountId)
            ->where('transaction_type', 'withdrawal')->whereIn('status', ['pending', 'approved'])
            ->when($exceptId, fn ($q) => $q->where('id', '<>', $exceptId))->get(['amount', 'fee_amount']);
        $sum = 0;
        foreach ($rows as $r) {
            $sum += SavingsMoney::units((string) $r->amount) + SavingsMoney::units((string) ($r->fee_amount ?? '0'));
        }
        return $sum;
    }

    /** Transaction types and statuses V1 derives balances from; anything else predates V1. */
    public const TYPES = ['deposit', 'withdrawal', 'fee', 'interest_credit', 'reversal', 'opening_balance'];
    public const STATUSES = ['pending', 'approved', 'posted', 'reversed', 'cancelled'];

    /**
     * Pre-V1 rows that still block the account. Once a reviewed opening balance is posted (D-44) the pre-V1 rows are
     * superseded: they stay as historical rows but no longer block it. Reversing the opening balance blocks it again.
     */
    public static function legacyCount(int $tenantId, int $accountId): int
    {
        if (DB::table('savings_transactions')->where('tenant_id', $tenantId)->where('savings_account_id', $accountId)
            ->where('transaction_type', 'opening_balance')->where('status', 'posted')->exists()) {
            return 0;
        }
        return self::legacyRowCount($tenantId, $accountId);
    }

    /** Rows outside the V1 vocabulary, whether superseded or not. */
    public static function legacyRowCount(int $tenantId, int $accountId): int
    {
        return DB::table('savings_transactions')->where('tenant_id', $tenantId)->where('savings_account_id', $accountId)
            ->where(fn ($q) => $q->whereNotIn('transaction_type', self::TYPES)->orWhereNotIn('status', self::STATUSES))->count();
    }

    /**
     * Money may move, holds be placed and interest accrue only where the stored balance is the one V1 derives from
     * posted transactions. Accounts carried over with pre-V1 rows or an unbacked stored balance are refused until
     * finance reconciles them (see docs/V1_SAVINGS_LIFECYCLE.md); nothing is rewritten automatically.
     */
    public static function assertBacked(SavingsAccount $account, string $field = 'savings_account_id'): void
    {
        $tenant = (int) $account->tenant_id;
        $legacy = self::legacyCount($tenant, (int) $account->id);
        $ledger = self::ledgerUnits($tenant, (int) $account->id);
        if ($legacy > 0 || $ledger !== SavingsMoney::units((string) $account->ledger_balance)) {
            throw ValidationException::withMessages([$field => 'The stored balance of account ' . $account->account_number
                . ' is not backed by V1 posted transactions (' . ($legacy > 0 ? "{$legacy} pre-V1 transaction(s)" : 'stored ' . $account->ledger_balance
                . ', transactions ' . SavingsMoney::format($ledger)) . '). Reconcile it before moving money.']);
        }
    }

    /**
     * Expires due holds and stores available = stored ledger - active holds. Call with the account row locked.
     * Returns the available balance in units.
     */
    public static function refresh(SavingsAccount $account, SavingsAccess $scope): int
    {
        $due = DB::table('savings_holds')->where('tenant_id', $account->tenant_id)->where('savings_account_id', $account->id)
            ->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', now())->lockForUpdate()->get(['id']);
        foreach ($due as $hold) {
            DB::table('savings_holds')->where('id', $hold->id)->update(['status' => 'expired', 'released_at' => now(), 'updated_at' => now()]);
            $scope->audit('savings.hold.expired', 'savings_holds', (int) $hold->id, ['status' => 'active'], ['status' => 'expired']);
        }
        $available = SavingsMoney::units((string) $account->ledger_balance) - self::holdUnits((int) $account->tenant_id, (int) $account->id);
        $formatted = SavingsMoney::format($available);
        if (SavingsMoney::units((string) $account->available_balance) !== $available) {
            $account->forceFill(['available_balance' => $formatted])->save();
        }
        return $available;
    }

    /** What a withdrawal may take now, in units (never negative). */
    public static function withdrawableUnits(SavingsAccount $account, int $available, ?int $exceptId = null): int
    {
        $minimum = SavingsMoney::units((string) ($account->savingsProduct->min_balance ?? '0'));
        return max(0, $available - $minimum - self::pendingWithdrawalUnits((int) $account->tenant_id, (int) $account->id, $exceptId));
    }
}
