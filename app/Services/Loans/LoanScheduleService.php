<?php

namespace App\Services\Loans;

use App\Support\Money\Decimal;
use App\Models\Loans\LoanAccount;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;

/**
 * Schedule read operations and controlled replacement of UNPAID installments.
 * A loan calculation engine must calculate the new installment amounts.
 * This service does not post payments, accrue interest, or disburse funds.
 */
class LoanScheduleService
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanAccountService $accounts
    ) {}

    public function accessibleBranchIds(): array
    {
        return $this->accounts->accessibleBranchIds();
    }

    public function accessibleLoan(int $loanId): LoanAccount
    {
        $this->access->manage('loans.schedules.view');
        return LoanAccount::query()
            ->where('tenant_id', (int) $this->access->id())
            ->whereIn('branch_id', $this->accessibleBranchIds())
            ->with(['client', 'loanProduct', 'branch'])
            ->findOrFail($loanId);
    }

    public function installment(int $id): object
    {
        $tenantId = (int) $this->access->id();
        $row = DB::table('loan_schedules as s')
            ->join('loan_accounts as l', function ($join) {
                $join->on('l.id', '=', 's.loan_id')->on('l.tenant_id', '=', 's.tenant_id');
            })
            ->where('s.tenant_id', $tenantId)
            ->whereIn('l.branch_id', $this->accessibleBranchIds())
            ->where('s.id', $id)
            ->select('s.*')
            ->first();
        abort_unless($row, 404);
        return $row;
    }

    /** Installments with any payment activity: never rewritten by a reschedule. */
    public static function protectedRows($existing)
    {
        return $existing->filter(fn ($r) => $r->status === 'paid' || $r->paid_at !== null
            || Decimal::add($r->principal_paid, $r->interest_paid, $r->fees_paid, $r->penalty_paid)->isPositive());
    }

    /**
     * Replace future unpaid installments using a fully computed amortization plan.
     * Call only from a trusted calculation/rescheduling workflow, never from a public form.
     * Must be invoked inside an existing DB transaction with the loan row locked.
     * Historical/paid installments are never deleted or rewritten.
     * @param array<int,array<string,mixed>> $installments
     */
    public function replaceUnpaidSchedule(LoanAccount $lockedLoan, array $installments): void
    {
        $tenantId = (int) $this->access->id();
        abort_unless((int) $lockedLoan->tenant_id === $tenantId, 404);
        abort_unless(in_array((int) $lockedLoan->branch_id, $this->accessibleBranchIds(), true), 403);
        if (!DB::transactionLevel()) {
            throw new \LogicException('Schedule replacement requires an existing database transaction and locked loan.');
        }
        if (!$installments) {
            throw ValidationException::withMessages(['schedule' => 'A calculated repayment schedule is required.']);
        }
        $existing = DB::table('loan_schedules')->where('tenant_id', $tenantId)
            ->where('loan_id', $lockedLoan->id)->orderBy('installment_number')->get();
        $protected = self::protectedRows($existing);
        $maxProtected = (int) ($protected->max('installment_number') ?? 0);
        $unprotected = $existing->filter(fn ($r) => (int) $r->installment_number > $maxProtected);
        // No earlier installment may be replaced if it has any payment activity.
        if ($existing->filter(fn ($r) => (int) $r->installment_number <= $maxProtected)->count() !== $protected->count()) {
            throw ValidationException::withMessages(['schedule' => 'Payments are not sequential; reconcile the schedule before rescheduling.']);
        }
        $numbers = [];
        $lastDate = $protected->isNotEmpty()
            ? CarbonImmutable::parse($protected->last()->due_date)->startOfDay()
            : null;
        $totalPrincipal = Decimal::of('0');
        $rows = [];
        foreach ($installments as $i => $item) {
            $n = (int) ($item['installment_number'] ?? 0);
            if ($n <= $maxProtected || in_array($n, $numbers, true)) {
                throw ValidationException::withMessages(['schedule' => 'Installment numbers must be unique and follow protected installments.']);
            }
            $numbers[] = $n;
            try { $due = CarbonImmutable::parse((string) ($item['due_date'] ?? ''))->startOfDay(); }
            catch (\Throwable) { throw ValidationException::withMessages(['schedule' => 'Invalid installment due date.']); }
            if ($lastDate && $due->lessThanOrEqualTo($lastDate)) {
                throw ValidationException::withMessages(['schedule' => 'Installment dates must be strictly increasing.']);
            }
            $lastDate = $due;
            $values = [];
            foreach (['opening_principal','principal_due','interest_due','fees_due','penalty_due'] as $field) {
                $value = $item[$field] ?? null;
                // Exact DECIMAL(20,4) values: no float conversion and no silent rounding to cents.
                if (!Decimal::isValid(is_float($value) ? Decimal::fmt($value) : $value)) {
                    throw ValidationException::withMessages(['schedule' => "Invalid {$field} in installment " . ($i + 1)]);
                }
                $values[$field] = Decimal::fmt($value);
            }
            $totalPrincipal = $totalPrincipal->plus($values['principal_due']);
            $rows[] = array_merge($values, [
                'tenant_id' => $tenantId, 'loan_id' => $lockedLoan->id,
                'installment_number' => $n, 'due_date' => $due->toDateString(),
                'principal_paid' => 0, 'interest_paid' => 0,
                'fees_paid' => 0, 'penalty_paid' => 0,
                'status' => 'pending', 'paid_at' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        sort($numbers);
        $expected = range($maxProtected + 1, $maxProtected + count($rows));
        if ($numbers !== $expected) {
            throw ValidationException::withMessages(['schedule' => 'Installment numbers must be consecutive.']);
        }
        // The replacement principal plus principal still unpaid on protected (partly paid) installments must equal the
        // loan's outstanding principal (V1-D61: protected unpaid principal was ignored before).
        $protectedUnpaid = Decimal::of('0');
        foreach ($protected as $r) {
            $protectedUnpaid = $protectedUnpaid->plus(Decimal::sub($r->principal_due, $r->principal_paid));
        }
        if (!Decimal::eq($totalPrincipal->plus($protectedUnpaid), $lockedLoan->principal_outstanding)) {
            throw ValidationException::withMessages(['schedule' => 'Scheduled principal does not equal outstanding loan principal.']);
        }
        // Penalty records of replaced installments move to the first new installment (their unpaid amount is
        // carried there by the caller), so no penalty history is lost or left pointing at a deleted row.
        $replacedIds = DB::table('loan_schedules')->where('tenant_id', $tenantId)->where('loan_id', $lockedLoan->id)
            ->where('installment_number', '>', $maxProtected)->pluck('id')->all();
        $movedPenalties = $replacedIds ? DB::table('loan_penalties')->where('tenant_id', $tenantId)->where('loan_id', $lockedLoan->id)
            ->whereIn('schedule_id', $replacedIds)->pluck('id')->all() : [];
        if ($movedPenalties) {
            DB::table('loan_penalties')->whereIn('id', $movedPenalties)->update(['schedule_id' => null, 'updated_at' => now()]);
        }
        // Delete only unpaid installments after the protected payment boundary.
        DB::table('loan_schedules')->where('tenant_id', $tenantId)
            ->where('loan_id', $lockedLoan->id)
            ->where('installment_number', '>', $maxProtected)
            ->delete();
        DB::table('loan_schedules')->insert($rows);
        if ($movedPenalties) {
            $first = DB::table('loan_schedules')->where('tenant_id', $tenantId)->where('loan_id', $lockedLoan->id)
                ->where('installment_number', $maxProtected + 1)->value('id');
            DB::table('loan_penalties')->whereIn('id', $movedPenalties)->update(['schedule_id' => $first, 'updated_at' => now()]);
        }
    }
}
