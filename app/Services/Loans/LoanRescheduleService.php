<?php

namespace App\Services\Loans;

use App\Models\Loans\LoanAccount;
use App\Support\TenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Rescheduling is request -> maker/checker approval -> externally calculated schedule -> effective. */
class LoanRescheduleService
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanScheduleService $schedules
    ) {}

    public function accessibleBranchIds(): array { return $this->schedules->accessibleBranchIds(); }

    public function accessibleLoan(int $loanId): LoanAccount { return $this->schedules->accessibleLoan($loanId); }

    public function accessibleReschedule(int $id): object
    {
        $row = DB::table('loan_reschedules as r')
            ->join('loan_accounts as l', function ($join) {
                $join->on('l.id', '=', 'r.loan_id')->on('l.tenant_id', '=', 'r.tenant_id');
            })
            ->where('r.tenant_id', (int) $this->access->id())
            ->whereIn('l.branch_id', $this->accessibleBranchIds())
            ->where('r.id', $id)->select('r.*')->first();
        abort_unless($row, 404);
        return $row;
    }

    public function request(array $data): int
    {
        $this->access->manage('loans.reschedules.create');
        $tenantId = (int) $this->access->id();
        return DB::transaction(function () use ($data, $tenantId) {
            $loan = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereIn('branch_id', $this->accessibleBranchIds())
                ->whereKey((int) $data['loan_id'])->lockForUpdate()->firstOrFail();
            $this->assertEligible($loan);
            if (DB::table('loan_reschedules')->where('tenant_id', $tenantId)
                ->where('loan_id', $loan->id)->whereIn('status', ['pending', 'approved'])->exists()) {
                throw ValidationException::withMessages(['loan_id' => 'This loan already has a pending or approved rescheduling request.']);
            }
            $newDate = CarbonImmutable::parse($data['new_maturity_date'])->toDateString();
            if (!$loan->maturity_date || $newDate === CarbonImmutable::parse($loan->maturity_date)->toDateString()) {
                throw ValidationException::withMessages(['new_maturity_date' => 'Choose a different maturity date for an existing loan maturity.']);
            }
            $lastPaidDue = DB::table('loan_schedules')->where('tenant_id', $tenantId)
                ->where('loan_id', $loan->id)
                ->where(function ($q) { $q->where('status', 'paid')->orWhereNotNull('paid_at')
                    ->orWhere('principal_paid', '>', 0)->orWhere('interest_paid', '>', 0)
                    ->orWhere('fees_paid', '>', 0)->orWhere('penalty_paid', '>', 0); })
                ->max('due_date');
            if ($lastPaidDue && $newDate <= $lastPaidDue) {
                throw ValidationException::withMessages(['new_maturity_date' => 'Maturity must follow all installments with payment activity.']);
            }
            $oldTerms = [
                'term' => (int) $loan->term, 'term_unit' => $loan->term_unit,
                'repayment_frequency' => $loan->repayment_frequency,
                'annual_interest_rate' => (string) $loan->annual_interest_rate,
                'maturity_date' => (string) $loan->maturity_date,
            ];
            $newTerms = [
                'term' => (int) $data['new_term'],
                'term_unit' => $data['new_term_unit'],
                'repayment_frequency' => $data['new_repayment_frequency'],
                'annual_interest_rate' => (string) $loan->annual_interest_rate,
                'maturity_date' => $newDate,
            ];
            $id = DB::table('loan_reschedules')->insertGetId([
                'tenant_id' => $tenantId, 'loan_id' => $loan->id,
                'requested_by' => auth()->id(), 'reason' => trim($data['reason']),
                'old_maturity_date' => $loan->maturity_date,
                'new_maturity_date' => $newDate,
                'old_terms' => json_encode($oldTerms, JSON_THROW_ON_ERROR),
                'new_terms' => json_encode($newTerms, JSON_THROW_ON_ERROR),
                'approved_by' => null, 'approved_at' => null,
                'effective_at' => null, 'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->access->record('loan.reschedule.requested', 'loan_reschedules', $id, [], $newTerms);
            return (int) $id;
        }, 3);
    }

    public function decide(int $id, string $decision): void
    {
        $this->access->manage('loans.reschedules.decide');
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'Invalid decision.']);
        }
        $tenantId = (int) $this->access->id();
        DB::transaction(function () use ($id, $decision, $tenantId) {
            $request = DB::table('loan_reschedules')->where('tenant_id', $tenantId)
                ->where('id', $id)->lockForUpdate()->first();
            abort_unless($request, 404);
            $loan = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereIn('branch_id', $this->accessibleBranchIds())
                ->whereKey($request->loan_id)->lockForUpdate()->firstOrFail();
            abort_if((int) $request->requested_by === (int) auth()->id(), 403,
                'The requesting officer cannot approve or reject their own request.');
            if ($request->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'Only pending requests can be decided.']);
            }
            $this->assertEligible($loan);
            if ($decision === 'approved' &&
                CarbonImmutable::parse($loan->maturity_date)->toDateString() !==
                CarbonImmutable::parse($request->old_maturity_date)->toDateString()) {
                throw ValidationException::withMessages(['decision' => 'Loan maturity has changed; reassess the request.']);
            }
            DB::table('loan_reschedules')->where('tenant_id', $tenantId)->where('id', $id)->update([
                'status' => $decision, 'approved_by' => auth()->id(),
                'approved_at' => now(), 'updated_at' => now(),
            ]);
            $this->access->record('loan.reschedule.' . $decision, 'loan_reschedules', $id, ['status' => 'pending'], ['status' => $decision]);
        }, 3);
    }

    /**
     * Integrate with a trusted repayment calculation engine after checker approval.
     * The $installments argument must be fully computed and independently validated.
     * This method never runs from a public route.
     * @param array<int,array<string,mixed>> $installments
     */
    public function applyApproved(int $id, array $installments): void
    {
        $this->access->manage('loans.reschedules.decide');
        $tenantId = (int) $this->access->id();
        DB::transaction(function () use ($id, $installments, $tenantId) {
            $request = DB::table('loan_reschedules')->where('tenant_id', $tenantId)
                ->where('id', $id)->lockForUpdate()->first();
            abort_unless($request, 404);
            $loan = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereIn('branch_id', $this->accessibleBranchIds())
                ->whereKey($request->loan_id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'approved' || $request->effective_at !== null) {
                throw ValidationException::withMessages(['reschedule' => 'Request must be approved and not yet effective.']);
            }
            $this->assertEligible($loan);
            if (CarbonImmutable::parse($loan->maturity_date)->toDateString() !== CarbonImmutable::parse($request->old_maturity_date)->toDateString()) {
                throw ValidationException::withMessages(['reschedule' => 'Loan maturity changed since the request was made.']);
            }
            $newTerms = json_decode((string) $request->new_terms, true, 512, JSON_THROW_ON_ERROR);
            $this->schedules->replaceUnpaidSchedule($loan, $installments);
            $finalDue = end($installments)['due_date'] ?? null;
            if (CarbonImmutable::parse($finalDue)->toDateString() !== CarbonImmutable::parse($request->new_maturity_date)->toDateString()) {
                throw ValidationException::withMessages(['schedule' => 'Last installment must equal the approved maturity date.']);
            }
            $loan->update([
                'term' => (int) $newTerms['term'], 'term_unit' => $newTerms['term_unit'],
                'repayment_frequency' => $newTerms['repayment_frequency'],
                'maturity_date' => $request->new_maturity_date,
                'version' => (int) $loan->version + 1,
            ]);
            DB::table('loan_reschedules')->where('tenant_id', $tenantId)->where('id', $id)->update([
                'status' => 'effective', 'effective_at' => now(), 'updated_at' => now(),
            ]);
            $this->access->record('loan.reschedule.effective', 'loan_reschedules', $id, ['status' => 'approved'], ['status' => 'effective']);
        }, 3);
    }

    private function assertEligible(LoanAccount $loan): void
    {
        if (!in_array($loan->status, ['active', 'in_arrears', 'overdue'], true)) {
            throw ValidationException::withMessages(['loan_id' => 'Only active or overdue loan accounts can be rescheduled.']);
        }
        if (!$loan->loanProduct || !(bool) $loan->loanProduct->allow_rescheduling) {
            throw ValidationException::withMessages(['loan_id' => 'This loan product does not permit rescheduling.']);
        }
    }
}
