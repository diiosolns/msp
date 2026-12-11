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
     * Make an approved request effective. Unpaid installments after the last one with payment activity are replaced
     * (paid and partly paid installments, their allocations and history are never touched). Without $installments
     * the replacement is generated here from the approved terms (LoanTerms / ScheduleGenerator):
     *  - principal: outstanding principal less principal still due on protected installments;
     *  - interest: the loan's rate and method on that principal over the new term, with the last installment on the
     *    approved maturity date; interest already due (installments past due) is carried to the first new installment;
     *  - fees: unpaid fees of replaced installments are spread over the new installments;
     *  - penalties: unpaid penalties of replaced installments move to the first new installment with their records.
     * The loan's interest, fee and penalty balances are then re-derived from the schedule; principal must reconcile.
     * $installments (a trusted external engine's plan) keeps the earlier contract. Never runs from a public form
     * without the checker's approval recorded on the request.
     * @param array<int,array<string,mixed>>|null $installments
     */
    public function applyApproved(int $id, ?array $installments = null): void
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
            $installments ??= $this->generated($loan, $request, $newTerms);
            $this->schedules->replaceUnpaidSchedule($loan, $installments);
            $finalDue = end($installments)['due_date'] ?? null;
            if (CarbonImmutable::parse($finalDue)->toDateString() !== CarbonImmutable::parse($request->new_maturity_date)->toDateString()) {
                throw ValidationException::withMessages(['schedule' => 'Last installment must equal the approved maturity date.']);
            }
            $before = $loan->only(['interest_outstanding', 'fees_outstanding', 'penalty_outstanding', 'maturity_date']);
            $update = [
                'term' => (int) $newTerms['term'], 'term_unit' => $newTerms['term_unit'],
                'repayment_frequency' => $newTerms['repayment_frequency'],
                'maturity_date' => $request->new_maturity_date,
                'version' => (int) $loan->version + 1,
            ];
            foreach (['interest', 'fees', 'penalty'] as $c) {
                $update[$c . '_outstanding'] = LoanDelinquency::unpaid($tenantId, (int) $loan->id, $c);
            }
            if (!\App\Support\Money\Decimal::eq(LoanDelinquency::unpaid($tenantId, (int) $loan->id, 'principal'), $loan->principal_outstanding)) {
                throw ValidationException::withMessages(['schedule' => 'Scheduled principal does not reconcile with the outstanding principal.']);
            }
            $loan->fill($update);
            LoanDelinquency::apply($loan);
            $loan->save();
            DB::table('loan_reschedules')->where('tenant_id', $tenantId)->where('id', $id)->update([
                'status' => 'effective', 'effective_at' => now(), 'updated_at' => now(),
            ]);
            $this->access->record('loan.reschedule.effective', 'loan_reschedules', $id, ['status' => 'approved'] + $before,
                ['status' => 'effective', 'installments' => count($installments)] + $loan->only(['interest_outstanding', 'fees_outstanding', 'penalty_outstanding', 'maturity_date']));
        }, 3);
    }

    /** @return list<array<string,mixed>> the replacement installments for an approved request */
    private function generated(LoanAccount $loan, object $request, array $newTerms): array
    {
        $D = \App\Support\Money\Decimal::class;
        $existing = DB::table('loan_schedules')->where('tenant_id', $loan->tenant_id)->where('loan_id', $loan->id)
            ->orderBy('installment_number')->get();
        $protected = LoanScheduleService::protectedRows($existing);
        $maxProtected = (int) ($protected->max('installment_number') ?? 0);
        $replaced = $existing->filter(fn ($r) => (int) $r->installment_number > $maxProtected);
        $today = CarbonImmutable::today()->toDateString();
        $principal = $D::of($loan->principal_outstanding);
        foreach ($protected as $r) {
            $principal = $principal->minus($D::sub($r->principal_due, $r->principal_paid));
        }
        $interestArrears = $D::of('0');
        $fees = $D::of('0');
        $penalty = $D::of('0');
        foreach ($replaced as $r) {
            if ((string) $r->due_date < $today) {
                $interestArrears = $interestArrears->plus($D::sub($r->interest_due, $r->interest_paid));
            }
            $fees = $fees->plus($D::sub($r->fees_due, $r->fees_paid));
            $penalty = $penalty->plus($D::sub($r->penalty_due, $r->penalty_paid));
        }
        if (!$principal->isPositive()) {
            throw ValidationException::withMessages(['reschedule' => 'No unpaid principal is left on replaceable installments.']);
        }
        $lastProtected = $protected->isNotEmpty() ? (string) $protected->last()->due_date : null;
        try {
            $rows = app(ScheduleGenerator::class)->generate($D::fmt($principal), (string) $loan->annual_interest_rate,
                (string) $loan->interest_method, (int) $newTerms['term'], (string) $newTerms['term_unit'],
                (string) $newTerms['repayment_frequency'], $today, $D::fmt($fees), '0', LoanTerms::scale((string) $loan->currency_code),
                (string) $request->new_maturity_date);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reschedule' => $e->getMessage()]);
        }
        $first = $rows[0]['due_date'];
        if ($first <= $today || ($lastProtected && $first <= $lastProtected)) {
            throw ValidationException::withMessages(['reschedule' => "The approved maturity and term put the first new installment on {$first}, "
                . 'which is not after today and the last installment with payments. Request a later maturity or a shorter term.']);
        }
        foreach ($rows as $i => &$row) {
            $row['installment_number'] = $maxProtected + $i + 1;
            if ($i === 0) {
                $row['interest_due'] = $D::fmt($D::add($row['interest_due'], $interestArrears));
                $row['penalty_due'] = $D::fmt($penalty);
            }
        }
        unset($row);
        return $rows;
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
