<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Loans\LoanDelinquency;
use App\Support\Money\Decimal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 control totals (read-only). Per institution, branch and currency, on one date:
 *  - loan portfolio: principal outstanding of open loans (active, overdue, in arrears) against the GL loan portfolio
 *    account (debit side of the institution's loan.disbursement mapping), debits − credits of posted journals;
 *  - savings: ledger balance of all savings accounts against the GL savings account (credit side of the
 *    savings.deposit mapping), credits − debits of posted journals;
 *  - trial balance: total debits and credits of posted journal lines;
 *  - journals not posted (drafts, pending approval, legacy statuses), which no total includes.
 *
 * Subledger balances are stored current balances, so they are comparable with the GL only for today (the default).
 * For an earlier --as-of only the GL columns are computed and the subledger columns are marked "current".
 * An institution without the mapping is reported as "no GL mapping": nothing is assumed or created.
 *
 *   php artisan v1:control-totals [--tenant=5] [--as-of=2026-12-17] [--json=storage/app/control-totals.json]
 */
final class ControlTotals extends Command
{
    protected $signature = 'v1:control-totals {--tenant= : One institution id} {--as-of= : Date (Y-m-d), default today} {--json= : Also write the result as JSON to this path}';

    protected $description = 'Reconcile loan portfolio, savings and trial balance totals per institution, branch and currency (read-only)';

    public function handle(): int
    {
        $asOf = (string) ($this->option('as-of') ?: now()->toDateString());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf)) {
            $this->error('--as-of must be Y-m-d.');
            return self::INVALID;
        }
        $current = $asOf === now()->toDateString();
        $tenants = DB::table('tenant_institutions')->when($this->option('tenant'), fn ($q, $t) => $q->where('id', (int) $t))
            ->orderBy('id')->get(['id', 'code', 'status']);
        $out = ['as_of' => $asOf, 'subledger_comparable' => $current, 'institutions' => []];
        $differences = 0;
        foreach ($tenants as $tenant) {
            $id = (int) $tenant->id;
            $loanGl = DB::table('acc_gl_mappings')->where('tenant_id', $id)->where('source_event', 'loan.disbursement')
                ->whereNull('product_id')->where('active', 1)->value('debit_account_id');
            $savingsGl = DB::table('acc_gl_mappings')->where('tenant_id', $id)->where('source_event', 'savings.deposit')
                ->whereNull('product_id')->where('active', 1)->value('credit_account_id');

            $loans = DB::table('loan_accounts')->where('tenant_id', $id)->whereIn('status', LoanDelinquency::OPEN)
                ->groupBy('branch_id', 'currency_code')->orderBy('branch_id')->orderBy('currency_code')
                ->selectRaw('branch_id, currency_code, COUNT(*) n, COALESCE(SUM(principal_outstanding),0) amount')->get();
            $savings = DB::table('savings_accounts')->where('tenant_id', $id)
                ->groupBy('branch_id', 'currency_code')->orderBy('branch_id')->orderBy('currency_code')
                ->selectRaw('branch_id, currency_code, COUNT(*) n, COALESCE(SUM(ledger_balance),0) amount')->get();

            $institution = [
                'id' => $id, 'code' => $tenant->code, 'status' => $tenant->status,
                'loan_portfolio' => $this->compare($id, $loans, $loanGl ? (int) $loanGl : null, 'debit', $asOf, $current, $differences),
                'savings' => $this->compare($id, $savings, $savingsGl ? (int) $savingsGl : null, 'credit', $asOf, $current, $differences),
                'trial_balance' => $this->trialBalance($id, $asOf, $differences),
                'journals_not_posted' => DB::table('acc_journal_entries')->where('tenant_id', $id)->where('status', '!=', 'posted')
                    ->groupBy('status')->orderBy('status')->selectRaw('status, COUNT(*) n, COALESCE(SUM(total_debit),0) debit')->get()
                    ->map(fn ($r) => ['status' => $r->status, 'journals' => (int) $r->n, 'total_debit' => Decimal::fmt($r->debit)])->all(),
            ];
            $out['institutions'][] = $institution;
            $this->printInstitution($institution);
        }
        $out['differences'] = $differences;
        if ($path = $this->option('json')) {
            file_put_contents((string) $path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            $this->info("Written to {$path}");
        }
        $this->line($differences === 0 ? 'All compared totals agree.' : "{$differences} total(s) differ or cannot be compared: see above.");
        return self::SUCCESS; // a report, not a gate: differences are findings for the accountant
    }

    /** Subledger rows against the GL account, per branch and currency. */
    private function compare(int $tenant, $rows, ?int $account, string $side, string $asOf, bool $current, int &$differences): array
    {
        $gl = collect();
        if ($account) {
            $gl = DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                ->where('j.tenant_id', $tenant)->where('l.tenant_id', $tenant)->where('j.status', 'posted')
                ->where('j.posting_date', '<=', $asOf)->where('l.account_id', $account)
                ->groupBy('j.branch_id', 'l.currency_code')
                ->selectRaw('j.branch_id, l.currency_code, COALESCE(SUM(l.debit),0) d, COALESCE(SUM(l.credit),0) c')->get()
                ->keyBy(fn ($r) => $r->branch_id . '|' . $r->currency_code);
        }
        $keys = collect($rows)->map(fn ($r) => $r->branch_id . '|' . $r->currency_code)->merge($gl->keys())->unique()->sort()->values();
        $result = [];
        foreach ($keys as $key) {
            [$branch, $currency] = explode('|', $key, 2);
            $sub = collect($rows)->first(fn ($r) => $r->branch_id . '|' . $r->currency_code === $key);
            $g = $gl->get($key);
            $glAmount = $g ? Decimal::fmt($side === 'debit' ? Decimal::sub($g->d, $g->c) : Decimal::sub($g->c, $g->d)) : Decimal::fmt('0');
            $subAmount = Decimal::fmt($sub->amount ?? '0');
            $state = !$account ? 'no GL mapping' : (!$current ? 'current balances only' : (Decimal::eq($subAmount, $glAmount) ? 'agrees' : 'differs'));
            if (in_array($state, ['no GL mapping', 'differs'], true)) {
                $differences++;
            }
            $result[] = ['branch_id' => $branch === '' ? null : (int) $branch, 'currency' => $currency, 'accounts' => (int) ($sub->n ?? 0),
                'subledger' => $subAmount, 'gl_account_id' => $account, 'gl' => $account ? $glAmount : null,
                'difference' => $account ? Decimal::fmt(Decimal::sub($subAmount, $glAmount)) : null, 'state' => $state];
        }
        return $result;
    }

    private function trialBalance(int $tenant, string $asOf, int &$differences): array
    {
        $rows = DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('j.tenant_id', $tenant)->where('l.tenant_id', $tenant)->where('j.status', 'posted')->where('j.posting_date', '<=', $asOf)
            ->groupBy('j.branch_id', 'l.currency_code')->orderBy('j.branch_id')->orderBy('l.currency_code')
            ->selectRaw('j.branch_id, l.currency_code, COUNT(DISTINCT j.id) journals, COALESCE(SUM(l.debit),0) d, COALESCE(SUM(l.credit),0) c')->get();
        $result = [];
        foreach ($rows as $r) {
            $balanced = Decimal::eq($r->d, $r->c);
            $differences += $balanced ? 0 : 1;
            $result[] = ['branch_id' => $r->branch_id === null ? null : (int) $r->branch_id, 'currency' => $r->currency_code,
                'journals' => (int) $r->journals, 'debits' => Decimal::fmt($r->d), 'credits' => Decimal::fmt($r->c), 'state' => $balanced ? 'balanced' : 'out of balance'];
        }
        return $result;
    }

    private function printInstitution(array $i): void
    {
        $this->newLine();
        $this->info("Institution {$i['id']} ({$i['code']}, {$i['status']})");
        foreach (['loan_portfolio' => 'Loan portfolio', 'savings' => 'Savings'] as $key => $label) {
            $this->table(["{$label}: branch", 'Currency', 'Accounts', 'Subledger', 'GL', 'Difference', 'State'],
                array_map(fn ($r) => [$r['branch_id'], $r['currency'], $r['accounts'], $r['subledger'], $r['gl'] ?? '—', $r['difference'] ?? '—', $r['state']], $i[$key]));
        }
        $this->table(['Trial balance: branch', 'Currency', 'Journals', 'Debits', 'Credits', 'State'],
            array_map(fn ($r) => [$r['branch_id'], $r['currency'], $r['journals'], $r['debits'], $r['credits'], $r['state']], $i['trial_balance']));
        if ($i['journals_not_posted']) {
            $this->line('Journals not posted (in no total): ' . collect($i['journals_not_posted'])->map(fn ($r) => "{$r['status']} {$r['journals']}")->implode(', '));
        }
    }
}
