<?php
namespace App\Services\Loans;

use App\Support\Money\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Reducing-balance (annuity) schedule, computed exactly with decimals.
 * Installment components are rounded half-up to whole cents (the existing policy) and the
 * last installment absorbs the remainder, so principal always sums exactly to the loan.
 * Values are returned as DECIMAL(20,4) strings.
 */
final class ScheduleGenerator {
    private const WORK_SCALE = 30;

    public function reducingBalance(string|int|float $principal, string|int|float $annualRate, int $termMonths, string $firstDueDate): array {
        $principal = Decimal::of($principal);
        if (!$principal->isPositive() || $termMonths <= 0) throw new \InvalidArgumentException('Principal and term must be positive.');
        $r = Decimal::of($annualRate)->dividedBy(1200, self::WORK_SCALE, RoundingMode::HalfUp);
        if ($r->isPositive()) {
            $growth = BigDecimal::one();
            for ($i = 0; $i < $termMonths; $i++) {
                $growth = $growth->multipliedBy($r->plus(1))->toScale(self::WORK_SCALE, RoundingMode::HalfUp);
            }
            // payment = P·r·(1+r)^n / ((1+r)^n − 1)
            $payment = $principal->multipliedBy($r)->multipliedBy($growth)
                ->dividedBy($growth->minus(1), self::WORK_SCALE, RoundingMode::HalfUp);
        } else {
            $payment = $principal->dividedBy($termMonths, self::WORK_SCALE, RoundingMode::HalfUp);
        }
        $cents = fn (BigDecimal $v) => $v->toScale(2, RoundingMode::HalfUp);
        $balance = $principal; $date = CarbonImmutable::parse($firstDueDate); $rows = [];
        for ($i = 1; $i <= $termMonths; $i++) {
            $interest = $cents($balance->multipliedBy($r));
            $principalDue = $i === $termMonths ? $balance : BigDecimal::min($balance, $cents($payment->minus($interest)));
            $balance = $balance->minus($principalDue);
            $rows[] = ['installment_no' => $i, 'due_date' => $date->addMonths($i - 1)->toDateString(),
                'principal_due' => Decimal::fmt($principalDue), 'interest_due' => Decimal::fmt($interest),
                'fees_due' => '0.0000', 'penalty_due' => '0.0000', 'total_due' => Decimal::fmt($principalDue->plus($interest)),
                'principal_paid' => '0.0000', 'interest_paid' => '0.0000', 'fees_paid' => '0.0000', 'penalty_paid' => '0.0000', 'status' => 'pending'];
        }
        return $rows;
    }
}
