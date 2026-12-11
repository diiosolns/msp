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

    /** Recompute DPD and active/overdue from the schedule for one loan; no journal entries are touched. */
    public function refreshDaysPastDue(int $loanId): LoanAccount
    {
        $this->scope->authorize('loans.collections.manage');
        return DB::transaction(function () use ($loanId) {
            $loan = $this->scope->loans()->whereKey($loanId)->lockForUpdate()->firstOrFail();
            $before = $loan->only(['days_past_due', 'status']);
            if (LoanDelinquency::apply($loan)) {
                $loan->version = (int) $loan->version + 1;
                $loan->save();
                $this->scope->audit('loan.overdue.refreshed', 'loan_accounts', $loan->id, $before, $loan->only(['days_past_due', 'status']));
            }
            return $loan;
        }, 3);
    }

    /** Refresh every open loan in the user's branches (the overdue screen's "refresh" action). Returns the changed count. */
    public function refreshAll(): int
    {
        $this->scope->authorize('loans.collections.manage');
        $changed = 0;
        foreach ($this->scope->loans()->whereIn('status', LoanDelinquency::OPEN)->orderBy('id')->pluck('id') as $id) {
            $before = $this->scope->loans()->whereKey($id)->first(['days_past_due', 'status']);
            $after = $this->refreshDaysPastDue((int) $id);
            $changed += (int) ($before->status !== $after->status || (int) $before->days_past_due !== (int) $after->days_past_due);
        }
        return $changed;
    }
}
