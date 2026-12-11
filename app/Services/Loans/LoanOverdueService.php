<?php
namespace App\Services\Loans;

use App\Models\Loans\{LoanAccount, LoanSchedule};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class LoanOverdueService
{
    public function __construct(private readonly LoanCollectionsAccess $scope) {}

    public function query(): Builder
    {
        $this->scope->authorize('loans.overdue.view');
        // Do not rely on a possibly stale days_past_due field alone.
        return $this->scope->loans()->whereIn('status', ['active', 'overdue', 'in_arrears'])
            ->whereHas('loanSchedules', fn ($q) => $q->whereDate('due_date', '<', today())
                ->whereRaw('(principal_due + interest_due + fees_due + penalty_due) > (principal_paid + interest_paid + fees_paid + penalty_paid) + 0.00005'));
    }

    public function find(int $id): LoanAccount
    {
        return $this->query()->with(['client', 'branch', 'loanSchedules' => fn ($q) => $q->orderBy('due_date'),
            'loanCollectionCases'])->findOrFail($id);
    }

    /** Recompute DPD from the earliest unpaid past-due installment; no journal entries are touched. */
    public function refreshDaysPastDue(int $loanId): LoanAccount
    {
        $this->scope->authorize('loans.collections.manage');
        return DB::transaction(function () use ($loanId) {
            $loan = $this->scope->loans()->whereKey($loanId)->lockForUpdate()->firstOrFail();
            if (!in_array($loan->status, ['active', 'overdue', 'in_arrears'], true)) return $loan;
            $first = LoanSchedule::query()->where('tenant_id', $this->scope->tenantId())
                ->where('loan_id', $loan->id)->whereDate('due_date', '<', today())
                ->whereRaw('(principal_due + interest_due + fees_due + penalty_due) > (principal_paid + interest_paid + fees_paid + penalty_paid) + 0.00005')
                ->orderBy('due_date')->lockForUpdate()->first();
            $dpd = $first ? max(0, \Carbon\Carbon::parse($first->due_date)->startOfDay()->diffInDays(today(), false)) : 0;
            $before = $loan->only(['days_past_due', 'status']);
            $loan->days_past_due = $dpd;
            $loan->status = $dpd > 0 ? 'overdue' : 'active';
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            $this->scope->audit('loan.overdue.refreshed', 'loan_accounts', $loan->id, $before, $loan->only(['days_past_due', 'status']));
            return $loan;
        });
    }
}
