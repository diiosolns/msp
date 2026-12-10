<?php

namespace App\Services\Loans;

use App\Models\Loans\LoanAccount;
use Illuminate\Validation\ValidationException;

/** Allocates confirmed money in strict due-date order, penalties -> fees -> interest -> principal. */
final class RepaymentAllocator
{
    public const COMPONENTS = ['penalty', 'fees', 'interest', 'principal'];
    private const SCALE = 10000;

    public static function units(string|int|float $amount): int
    {
        $value = trim((string) $amount);
        if (!preg_match('/^\d{1,12}(?:\.\d{1,4})?$/', $value)) {
            throw ValidationException::withMessages(['amount' => 'Invalid amount (up to four decimal places).']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $units = ((int) $whole * self::SCALE) + (int) str_pad($fraction, 4, '0');
        if ($units < 0 || $units > 9999999999999999) {
            throw ValidationException::withMessages(['amount' => 'Amount is outside the supported range.']);
        }
        return $units;
    }

    public static function decimal(int $units): string
    {
        return ($units < 0 ? '-' : '') . intdiv(abs($units), self::SCALE) . '.'
            . str_pad((string) (abs($units) % self::SCALE), 4, '0', STR_PAD_LEFT);
    }

    /** Must run inside a transaction after locking the parent loan account. */
    public function allocate(LoanAccount $loan, string|int|float $amount): array
    {
        $remaining = self::units($amount);
        if ($remaining <= 0) {
            throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
        }

        $allocations = [];
        $schedules = $loan->loanSchedules()->where('tenant_id', $loan->tenant_id)
            ->orderBy('due_date')->orderBy('installment_number')->lockForUpdate()->get();
        $order = 0;
        foreach ($schedules as $schedule) {
            foreach (self::COMPONENTS as $component) {
                $due = self::units((string) ($schedule->{$component . '_due'} ?? '0'));
                $paid = self::units((string) ($schedule->{$component . '_paid'} ?? '0'));
                if ($paid > $due) {
                    throw ValidationException::withMessages(['loan_id' => 'Schedule contains overpaid components; reconcile before posting.']);
                }
                $take = min($remaining, $due - $paid);
                if ($take > 0) {
                    $allocations[] = [
                        'schedule_id' => (int) $schedule->id,
                        'component' => $component,
                        'amount' => self::decimal($take),
                        'allocation_order' => ++$order,
                    ];
                    $remaining -= $take;
                }
                if ($remaining === 0) break 2;
            }
        }
        return ['allocations' => $allocations, 'unallocated' => self::decimal($remaining)];
    }
}
