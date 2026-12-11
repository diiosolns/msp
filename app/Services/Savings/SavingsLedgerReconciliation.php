<?php

declare(strict_types=1);

namespace App\Services\Savings;

use App\Models\Savings\SavingsAccount;
use App\Services\Accounting\DomainJournalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Per-account savings reconciliation shown on the account screen and asserted by the tests:
 *  1. ledger: stored ledger_balance = signed sum of posted transactions;
 *  2. available: stored available_balance = ledger - holds marked active (expiry is applied when the account is next used);
 *  3. accrued interest: stored accrued_interest = unposted accruals;
 *  4. GL: on the savings deposits account (credit side of savings.deposit), credits - debits of the posted journals
 *     behind this account's transactions (settlements, interest capitalisations, their reversals) = ledger.
 * Accounts carrying transactions outside the V1 vocabulary (legacy rows) are reported as legacy, not "fixed".
 *
 * @return list<array{check:string,ok:bool,detail:string}>
 */
final class SavingsLedgerReconciliation
{
    public function check(SavingsAccount $account): array
    {
        $tenant = (int) $account->tenant_id;
        $checks = [];
        $add = function (string $check, int $a, int $b, string $la, string $lb) use (&$checks) {
            $checks[] = ['check' => $check, 'ok' => $a === $b, 'detail' => "{$la} " . SavingsMoney::format($a) . ", {$lb} " . SavingsMoney::format($b)];
        };
        $legacy = SavingsBalances::legacyCount($tenant, (int) $account->id);
        if ($legacy > 0) {
            $checks[] = ['check' => 'Legacy transactions', 'ok' => false,
                'detail' => "{$legacy} transaction(s) predate V1 (type/status outside the V1 vocabulary); balances were not derived from them. Review before use."];
        }
        $ledger = SavingsBalances::ledgerUnits($tenant, (int) $account->id);
        $stored = SavingsMoney::units((string) $account->ledger_balance);
        $add('Ledger balance = posted transactions', $stored, $ledger, 'stored', 'transactions');
        // Stored state: holds still marked active (an expired hold is marked when the account is next used).
        $holds = SavingsMoney::units((string) (DB::table('savings_holds')->where('tenant_id', $tenant)->where('savings_account_id', $account->id)
            ->where('status', 'active')->sum('amount') ?: '0'));
        $add('Available = ledger - active holds', SavingsMoney::units((string) $account->available_balance), $stored - $holds, 'stored', 'ledger - holds');
        $unposted = DB::table('savings_interest_accruals')->where('tenant_id', $tenant)->where('savings_account_id', $account->id)->where('posted', false)->sum('interest_amount');
        $add('Accrued interest = unposted accruals', SavingsMoney::units((string) $account->accrued_interest), SavingsMoney::units((string) ($unposted ?: '0')), 'stored', 'accruals');

        try {
            $mapping = app(DomainJournalService::class)->mapping($tenant, 'savings.deposit', 'savings', (int) $account->savings_product_id);
        } catch (ValidationException) {
            $checks[] = ['check' => 'GL savings deposits', 'ok' => false, 'detail' => 'No active savings.deposit GL mapping.'];
            return $checks;
        }
        $liability = (int) $mapping->credit_account_id;
        $journals = DB::table('savings_transactions')->where('tenant_id', $tenant)->where('savings_account_id', $account->id)
            ->whereNotNull('journal_entry_id')->whereIn('status', ['posted', 'reversed'])->distinct()->pluck('journal_entry_id');
        $row = DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('j.tenant_id', $tenant)->where('j.status', 'posted')->whereIn('j.id', $journals)->where('l.account_id', $liability)
            ->selectRaw('COALESCE(SUM(l.credit),0) c, COALESCE(SUM(l.debit),0) d')->first();
        $gl = SavingsMoney::units(\App\Support\Money\Decimal::fmt((string) $row->c)) - SavingsMoney::units(\App\Support\Money\Decimal::fmt((string) $row->d));
        $add('GL savings deposits = ledger', $gl, $ledger, 'GL', 'ledger');
        return $checks;
    }
}
