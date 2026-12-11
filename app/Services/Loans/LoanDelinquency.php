<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Models\Loans\LoanAccount;
use App\Support\Money\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Days past due and the active/overdue status, computed from the schedule (never from a stored counter alone).
 * Callers hold the loan row lock. No journal is touched.
 */
final class LoanDelinquency
{
    public const OPEN = ['active', 'overdue', 'in_arrears'];

    /** The earliest unpaid installment due before $asOf, or null. */
    public static function earliestUnpaid(int $tenantId, int $loanId, ?CarbonImmutable $asOf = null): ?object
    {
        $asOf ??= CarbonImmutable::today();
        return DB::table('loan_schedules')->where('tenant_id', $tenantId)->where('loan_id', $loanId)
            ->whereDate('due_date', '<', $asOf->toDateString())
            ->whereRaw('(principal_due + interest_due + fees_due + penalty_due) > (principal_paid + interest_paid + fees_paid + penalty_paid) + 0.00005')
            ->orderBy('due_date')->orderBy('installment_number')->first();
    }

    public static function daysPastDue(int $tenantId, int $loanId, ?CarbonImmutable $asOf = null): int
    {
        $asOf ??= CarbonImmutable::today();
        $first = self::earliestUnpaid($tenantId, $loanId, $asOf);
        return $first ? max(0, (int) CarbonImmutable::parse($first->due_date)->startOfDay()->diffInDays($asOf, false)) : 0;
    }

    /** Updates days_past_due and active/overdue on an open loan; returns true when something changed. */
    public static function apply(LoanAccount $locked, ?CarbonImmutable $asOf = null): bool
    {
        if (!in_array($locked->status, self::OPEN, true)) {
            return false;
        }
        $dpd = self::daysPastDue((int) $locked->tenant_id, (int) $locked->id, $asOf);
        $status = $dpd > 0 ? 'overdue' : 'active';
        if ((int) $locked->days_past_due === $dpd && $locked->status === $status) {
            return false;
        }
        $locked->days_past_due = $dpd;
        $locked->status = $status;
        return true;
    }

    /**
     * Penalty records follow the schedule's penalty component: a payment (positive units) settles the oldest
     * assessed penalties of the installment first; a reversal (negative units) restores the newest paid ones first.
     */
    public static function applyPenaltyPayment(int $tenantId, int $loanId, int $scheduleId, int $units): void
    {
        if ($units === 0) {
            return;
        }
        $rows = DB::table('loan_penalties')->where('tenant_id', $tenantId)->where('loan_id', $loanId)->where('schedule_id', $scheduleId)
            ->orderBy('assessed_at', $units > 0 ? 'asc' : 'desc')->orderBy('id', $units > 0 ? 'asc' : 'desc')->lockForUpdate()->get();
        $left = abs($units);
        foreach ($rows as $p) {
            if ($left === 0) {
                break;
            }
            $assessed = RepaymentAllocator::units((string) $p->assessed_amount);
            $waived = RepaymentAllocator::units((string) $p->waived_amount);
            $paid = RepaymentAllocator::units((string) $p->paid_amount);
            $room = $units > 0 ? max(0, $assessed - $waived - $paid) : $paid;
            $take = min($room, $left);
            if ($take === 0) {
                continue;
            }
            $newPaid = $units > 0 ? $paid + $take : $paid - $take;
            $open = $assessed - $waived - $newPaid;
            DB::table('loan_penalties')->where('id', $p->id)->update([
                'paid_amount' => RepaymentAllocator::decimal($newPaid),
                'status' => $open === 0 ? 'settled' : ($newPaid > 0 || $waived > 0 ? 'partially_paid' : 'assessed'),
                'updated_at' => now(),
            ]);
            $left -= $take;
        }
        // A remainder means penalty_due set on the installment without a penalty record (legacy rows): the schedule
        // stays authoritative and the ledger reconciliation report lists the difference.
    }

    /** Sum of the unpaid amount of a component over the loan's schedule. */
    public static function unpaid(int $tenantId, int $loanId, string $component): string
    {
        $row = DB::table('loan_schedules')->where('tenant_id', $tenantId)->where('loan_id', $loanId)
            ->selectRaw("COALESCE(SUM({$component}_due - {$component}_paid), 0) AS v")->first();
        return Decimal::fmt((string) $row->v);
    }
}
