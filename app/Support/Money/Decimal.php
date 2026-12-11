<?php

declare(strict_types=1);

namespace App\Support\Money;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Exact decimal arithmetic for DECIMAL columns (money DECIMAL(20,4), rates DECIMAL(18,8)).
 *
 * Values are taken as strings (as the database and the decimal:N casts return them) and
 * results are returned as plain strings at a fixed scale, so nothing passes through a float.
 * Comparisons are exact: there is no tolerance, because both sides are stored decimals.
 */
final class Decimal
{
    public const MONEY = 4;
    public const RATE = 8;

    public static function of(string|int|float|BigDecimal|null $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }
        if ($value === null || $value === '') {
            return BigDecimal::zero();
        }
        if (is_float($value)) {
            // Only literal floats from legacy callers reach here; use their shortest exact repr.
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Amount must be finite.');
            }
            $value = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        }
        try {
            return BigDecimal::of(trim((string) $value));
        } catch (MathException) {
            throw new InvalidArgumentException('Not a decimal number.');
        }
    }

    /** Rounds half-up to $scale and formats without exponent, e.g. "1250.5000". */
    public static function fmt(string|int|float|BigDecimal|null $value, int $scale = self::MONEY): string
    {
        return (string) self::of($value)->toScale($scale, RoundingMode::HalfUp);
    }

    public static function add(string|int|float|BigDecimal|null ...$values): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($values as $v) {
            $sum = $sum->plus(self::of($v));
        }
        return $sum;
    }

    public static function sub(string|int|float|BigDecimal|null $a, string|int|float|BigDecimal|null ...$b): BigDecimal
    {
        return self::of($a)->minus(self::add(...$b));
    }

    /** a × b rounded half-up to $scale. */
    public static function mul(string|int|float|BigDecimal|null $a, string|int|float|BigDecimal|null $b, int $scale = self::MONEY): BigDecimal
    {
        return self::of($a)->multipliedBy(self::of($b))->toScale($scale, RoundingMode::HalfUp);
    }

    /** a ÷ b rounded half-up to $scale. */
    public static function div(string|int|float|BigDecimal|null $a, string|int|float|BigDecimal|null $b, int $scale = self::MONEY): BigDecimal
    {
        return self::of($a)->dividedBy(self::of($b), $scale, RoundingMode::HalfUp);
    }

    public static function cmp(string|int|float|BigDecimal|null $a, string|int|float|BigDecimal|null $b): int
    {
        return self::of($a)->compareTo(self::of($b));
    }

    public static function eq(string|int|float|BigDecimal|null $a, string|int|float|BigDecimal|null $b): bool
    {
        return self::cmp($a, $b) === 0;
    }

    public static function isPositive(string|int|float|BigDecimal|null $a): bool
    {
        return self::of($a)->isPositive();
    }

    public static function isZero(string|int|float|BigDecimal|null $a): bool
    {
        return self::of($a)->isZero();
    }

    public static function max(string|int|float|BigDecimal|null ...$values): BigDecimal
    {
        return BigDecimal::max(...array_map(self::of(...), $values));
    }

    public static function min(string|int|float|BigDecimal|null ...$values): BigDecimal
    {
        return BigDecimal::min(...array_map(self::of(...), $values));
    }

    /** Strict input check: optional sign, at most $scale decimals, at most 16 integer digits. */
    public static function isValid(mixed $value, int $scale = self::MONEY, bool $allowNegative = false): bool
    {
        return is_scalar($value) && preg_match('/^' . ($allowNegative ? '-?' : '') . '\d{1,16}(?:\.\d{1,' . $scale . '})?$/D', trim((string) $value)) === 1;
    }
}
