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

    /** Repayment frequency => [calendar unit, units per period, periods per year]. */
    public const FREQUENCIES = [
        'daily' => ['day', 1, 365], 'weekly' => ['day', 7, 52], 'biweekly' => ['day', 14, 26],
        'monthly' => ['month', 1, 12], 'quarterly' => ['month', 3, 4], 'yearly' => ['month', 12, 1],
    ];
    /** Term unit => [calendar unit, units]. */
    public const TERM_UNITS = ['days' => ['day', 1], 'weeks' => ['day', 7], 'months' => ['month', 1], 'years' => ['month', 12]];
    /** Interest methods accepted; 'declining_balance' (seed products) is the same as 'reducing_balance'. */
    public const METHODS = ['flat', 'reducing_balance', 'declining_balance'];

    /** Singular and plural term units are both in use (application form: month; product form: months). */
    public static function normaliseUnit(string $unit): string
    {
        $u = strtolower(trim($unit));
        return ['day' => 'days', 'week' => 'weeks', 'month' => 'months', 'year' => 'years'][$u] ?? $u;
    }

    public static function normaliseFrequency(string $frequency): string
    {
        $f = strtolower(trim($frequency));
        return ['annually' => 'yearly', 'annual' => 'yearly', 'fortnightly' => 'biweekly'][$f] ?? $f;
    }

    /**
     * Number of installments for a sanctioned term and frequency. Refuses a term that is not a whole number of
     * repayment periods (for example 30 days repaid monthly) instead of silently rounding the loan.
     */
    public static function installmentCount(int $term, string $termUnit, string $frequency): int
    {
        $termUnit = self::normaliseUnit($termUnit);
        $frequency = self::normaliseFrequency($frequency);
        if ($term <= 0 || !isset(self::TERM_UNITS[$termUnit]) || !isset(self::FREQUENCIES[$frequency])) {
            throw new \InvalidArgumentException("Unsupported loan terms: {$term} {$termUnit} repaid {$frequency}.");
        }
        [$tUnit, $tCount] = self::TERM_UNITS[$termUnit];
        [$fUnit, $fCount] = self::FREQUENCIES[$frequency];
        if ($tUnit !== $fUnit || ($term * $tCount) % $fCount !== 0) {
            throw new \InvalidArgumentException("A term of {$term} {$termUnit} is not a whole number of {$frequency} repayment periods.");
        }
        return intdiv($term * $tCount, $fCount);
    }

    /**
     * Initial schedule from the sanctioned terms (never used for rescheduling unpaid balances, which goes through
     * LoanScheduleService::replaceUnpaidSchedule with its own protections).
     *
     * Interest: 'flat' charges principal x annual rate x term-in-years, spread evenly; 'reducing_balance' (and its
     * synonym 'declining_balance') charges the period rate (annual / periods per year) on the opening balance of each
     * equal installment. Components are rounded half-up to the currency's minor unit; the last installment takes the
     * remainder, so principal sums exactly to the approved principal.
     *
     * Fees: $installmentFees is spread evenly over the installments (remainder on the last), $finalFees is added to
     * the last installment. With $maturityDate the last installment falls on that date and the others one period
     * apart before it ($startDate is then only the interest start, used by callers for validation).
     *
     * @return list<array{installment_number:int,due_date:string,opening_principal:string,principal_due:string,
     *   interest_due:string,fees_due:string,penalty_due:string,total_due:string}>
     */
    public function generate(string $principal, string $annualRate, string $method, int $term, string $termUnit,
        string $frequency, string $startDate, string $installmentFees = '0', string $finalFees = '0', int $scale = 2,
        ?string $maturityDate = null): array
    {
        $method = strtolower(trim($method));
        if (!in_array($method, self::METHODS, true)) {
            throw new \InvalidArgumentException("Unsupported interest method \"{$method}\".");
        }
        $P = Decimal::of($principal);
        if (!$P->isPositive() || Decimal::of($annualRate)->isNegative()) {
            throw new \InvalidArgumentException('Principal must be positive and the interest rate not negative.');
        }
        $n = self::installmentCount($term, $termUnit, $frequency);
        [$unit, $count, $perYear] = self::FREQUENCIES[self::normaliseFrequency($frequency)];
        $round = fn (BigDecimal $v) => $v->toScale($scale, RoundingMode::HalfUp);
        $r = Decimal::of($annualRate)->dividedBy(100 * $perYear, self::WORK_SCALE, RoundingMode::HalfUp);
        $start = CarbonImmutable::parse($startDate)->startOfDay();
        $due = fn (int $k) => $unit === 'day' ? $start->addDays($k * $count) : $start->addMonthsNoOverflow($k * $count);
        if ($maturityDate !== null) {
            // Rescheduling: the approved maturity fixes the last date; earlier dates step back one period at a time.
            $end = CarbonImmutable::parse($maturityDate)->startOfDay();
            $due = fn (int $k) => $unit === 'day' ? $end->subDays(($n - $k) * $count) : $end->subMonthsNoOverflow(($n - $k) * $count);
        }
        $spread = function (string $total) use ($n, $round): array {
            $total = Decimal::of($total);
            $each = $round($total->dividedBy($n, self::WORK_SCALE, RoundingMode::Down));
            $out = array_fill(1, $n, $each);
            $out[$n] = $total->minus($each->multipliedBy($n - 1));
            return $out;
        };
        $fees = $spread($installmentFees);
        $fees[$n] = $fees[$n]->plus(Decimal::of($finalFees));

        if ($method === 'flat') {
            $interest = $spread((string) $round($P->multipliedBy($r)->multipliedBy($n)));
            $principalParts = $spread((string) $P);
        } elseif ($r->isPositive()) {
            $growth = BigDecimal::one();
            for ($i = 0; $i < $n; $i++) {
                $growth = $growth->multipliedBy($r->plus(1))->toScale(self::WORK_SCALE, RoundingMode::HalfUp);
            }
            $payment = $P->multipliedBy($r)->multipliedBy($growth)->dividedBy($growth->minus(1), self::WORK_SCALE, RoundingMode::HalfUp);
        } else {
            $payment = $P->dividedBy($n, self::WORK_SCALE, RoundingMode::HalfUp);
        }

        $rows = [];
        $balance = $P;
        for ($k = 1; $k <= $n; $k++) {
            if ($method === 'flat') {
                $int = $interest[$k];
                $prin = $principalParts[$k];
            } else {
                $int = $round($balance->multipliedBy($r));
                $prin = $k === $n ? $balance : BigDecimal::min($balance, $round($payment->minus($int)));
                $prin = $prin->isNegative() ? BigDecimal::zero() : $prin;
            }
            $rows[] = [
                'installment_number' => $k, 'due_date' => $due($k)->toDateString(),
                'opening_principal' => Decimal::fmt($balance), 'principal_due' => Decimal::fmt($prin),
                'interest_due' => Decimal::fmt($int), 'fees_due' => Decimal::fmt($fees[$k]), 'penalty_due' => '0.0000',
                'total_due' => Decimal::fmt($prin->plus($int)->plus($fees[$k])),
            ];
            $balance = $balance->minus($prin);
        }
        return $rows;
    }
}
