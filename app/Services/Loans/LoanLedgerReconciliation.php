<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Models\Loans\LoanAccount;
use App\Services\Accounting\DomainJournalService;
use App\Support\Money\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Per-loan reconciliation of principal, interest, fees and penalties across the schedule, the loan balances,
 * the receipt allocations and the general ledger (decision D-24: principal is on the books, interest, fees and
 * penalties are income when received).
 *
 *  1. schedule: for each component, due - paid summed over installments = the loan's *_outstanding;
 *  2. allocations: for each component, net allocations (receipts less reversals) = paid on the schedule;
 *  3. GL portfolio: posted lines tagged with the loan on the loan.disbursement debit account (debit - credit)
 *     = outstanding principal (0 once written off);
 *  4. GL income: posted lines tagged with the loan on each income account (credit - debit) = net allocations of
 *     the component (fees also include upfront fees withheld at disbursement).
 *
 * @return list<array{check:string,ok:bool,detail:string}>
 */
final class LoanLedgerReconciliation
{
    public const EVENTS = ['interest' => 'loan.repayment.interest', 'fees' => 'loan.repayment.fees', 'penalty' => 'loan.repayment.penalty'];

    public function check(LoanAccount $loan): array
    {
        $tenant = (int) $loan->tenant_id;
        $checks = [];
        $add = function (string $check, string $a, string $b, string $labelA, string $labelB) use (&$checks) {
            $checks[] = ['check' => $check, 'ok' => Decimal::eq($a, $b), 'detail' => "{$labelA} " . Decimal::fmt($a) . ", {$labelB} " . Decimal::fmt($b)];
        };
        $paid = [];
        foreach (RepaymentAllocator::COMPONENTS as $c) {
            $row = DB::table('loan_schedules')->where('tenant_id', $tenant)->where('loan_id', $loan->id)
                ->selectRaw("COALESCE(SUM({$c}_due), 0) AS due, COALESCE(SUM({$c}_paid), 0) AS paid")->first();
            $paid[$c] = (string) $row->paid;
            if ($loan->status !== 'written_off') {
                $add("Schedule {$c} unpaid = loan {$c} balance", Decimal::fmt(Decimal::sub($row->due, $row->paid)), (string) $loan->{$c . '_outstanding'}, 'schedule', 'loan');
            }
            $allocated = (string) DB::table('loan_repayment_allocations as a')
                ->join('loan_repayments as r', fn ($j) => $j->on('r.id', '=', 'a.repayment_id')->on('r.tenant_id', '=', 'a.tenant_id'))
                ->where('a.tenant_id', $tenant)->where('r.loan_id', $loan->id)->where('a.component', $c)
                ->whereIn('r.status', ['posted', 'reversed', 'reversal'])->sum('a.amount');
            $add("Allocations {$c} = schedule {$c} paid", $allocated ?: '0', $paid[$c], 'allocated', 'schedule');
        }
        if (in_array($loan->status, ['pending_disbursement', 'cancelled'], true)) {
            return $checks;
        }
        $gl = function (string $event, string $side) use ($tenant, $loan): ?int {
            try {
                $m = app(DomainJournalService::class)->mapping($tenant, $event, 'loan', (int) $loan->loan_product_id);
            } catch (ValidationException) {
                return null;
            }
            return (int) $m->{$side . '_account_id'};
        };
        $net = function (int $account) use ($tenant, $loan): string {
            $row = DB::table('acc_journal_lines as l')->join('acc_journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                ->where('l.tenant_id', $tenant)->where('j.tenant_id', $tenant)->where('l.loan_id', $loan->id)
                ->where('l.account_id', $account)->where('j.status', 'posted')
                ->selectRaw('COALESCE(SUM(l.debit), 0) AS d, COALESCE(SUM(l.credit), 0) AS c')->first();
            return Decimal::fmt(Decimal::sub($row->d, $row->c));
        };
        $portfolio = $gl('loan.disbursement', 'debit');
        if ($portfolio) {
            $expected = $loan->status === 'written_off' ? '0' : (string) $loan->principal_outstanding;
            $add('GL loan portfolio = outstanding principal', $net($portfolio), $expected, 'GL', 'loan');
        } else {
            $checks[] = ['check' => 'GL loan portfolio = outstanding principal', 'ok' => false, 'detail' => 'No loan.disbursement mapping'];
        }
        $upfront = (string) (DB::table('loan_disbursements')->where('tenant_id', $tenant)->where('loan_id', $loan->id)
            ->where('status', 'completed')->value('fee_amount') ?? '0');
        // Expected income per GL account: receipts by component, plus upfront fees withheld at disbursement.
        // Several components may share one account, so the comparison is per account.
        $expected = [];
        $labels = [];
        foreach (self::EVENTS as $component => $event) {
            $allocated = (string) DB::table('loan_repayment_allocations as a')
                ->join('loan_repayments as r', fn ($j) => $j->on('r.id', '=', 'a.repayment_id')->on('r.tenant_id', '=', 'a.tenant_id'))
                ->where('a.tenant_id', $tenant)->where('r.loan_id', $loan->id)->where('a.component', $component)
                ->whereIn('r.status', ['posted', 'reversed', 'reversal'])->sum('a.amount');
            $account = $gl($event, 'credit');
            if (!$account) {
                $checks[] = ['check' => "GL {$component} income = receipts", 'ok' => Decimal::isZero($allocated ?: '0'), 'detail' => "No {$event} mapping"];
                continue;
            }
            $expected[$account] = Decimal::fmt(Decimal::add($expected[$account] ?? '0', $allocated ?: '0'));
            $labels[$account][] = $component;
        }
        if (Decimal::isPositive($upfront) && ($feeAccount = $gl('loan.disbursement.fees', 'credit'))) {
            $expected[$feeAccount] = Decimal::fmt(Decimal::add($expected[$feeAccount] ?? '0', $upfront));
            $labels[$feeAccount][] = 'upfront fees';
        }
        foreach ($expected as $account => $amount) {
            $add('GL income (' . implode(', ', $labels[$account]) . ') = loan receipts', Decimal::fmt(Decimal::sub('0', $net($account))), $amount, 'GL', 'loan records');
        }
        return $checks;
    }
}
