<?php

namespace App\Services\Savings;

use App\Models\Savings\SavingsProduct;
use Illuminate\Validation\ValidationException;

/**
 * Supported savings product terms (Phase 7). The product columns are free text in the release schema, so values are
 * normalised here and anything V1 cannot apply is refused with the reason instead of being guessed.
 *
 *  - interest_calculation: daily_balance (aliases daily, end_of_day_balance): interest accrues every calendar day on
 *    that day's closing ledger balance at annual_interest_rate / 365, rounded half-up to 4 decimals per day;
 *    none: no interest.
 *  - interest_posting_frequency: monthly, quarterly, semi_annually, annually (also the number of postings a
 *    year: 12, 4, 2, 1). Capitalisation includes accruals of completed periods only, except when closing.
 *  - min_opening_balance: the first (opening) deposit must reach it before the account becomes active.
 *  - min_balance: withdrawals may not take the available balance below it (a closing withdrawal may).
 *  - withdrawal_fee: fixed fee charged with every withdrawal, inside the same settlement journal.
 *  - withdrawal_limit: maximum withdrawals per value date when greater than 0.
 */
final class SavingsTerms
{
    public const CALCULATIONS = ['daily_balance' => ['daily_balance', 'daily', 'end_of_day_balance'], 'none' => ['none', 'no_interest']];
    public const FREQUENCIES = ['monthly' => ['monthly', 'month', '12'], 'quarterly' => ['quarterly', 'quarter', '4'],
        'semi_annually' => ['semi_annually', 'semiannually', 'semi_annual', 'half_yearly', '2'], 'annually' => ['annually', 'annual', 'yearly', '1']];
    public const MONTHS = ['monthly' => 1, 'quarterly' => 3, 'semi_annually' => 6, 'annually' => 12];

    public static function calculation(?string $value): ?string
    {
        return self::lookup(self::CALCULATIONS, $value);
    }

    public static function frequency(?string $value): ?string
    {
        return self::lookup(self::FREQUENCIES, $value);
    }

    /** @return array{calculation:string,frequency:string} or a ValidationException naming the unsupported term. */
    public static function interest(SavingsProduct $product): array
    {
        $calculation = self::calculation($product->interest_calculation);
        if ($calculation === null) {
            throw ValidationException::withMessages(['interest' => "Interest calculation '{$product->interest_calculation}' of product {$product->code} is not supported. Use daily_balance or none."]);
        }
        $frequency = self::frequency($product->interest_posting_frequency);
        if ($calculation !== 'none' && $frequency === null) {
            throw ValidationException::withMessages(['interest' => "Interest posting frequency '{$product->interest_posting_frequency}' of product {$product->code} is not supported. Use monthly, quarterly, semi_annually or annually."]);
        }
        return ['calculation' => $calculation, 'frequency' => $frequency ?? 'monthly'];
    }

    /** Last day whose accruals may be capitalised on $postingDate: the end of the last completed posting period. */
    public static function capitalisableThrough(string $frequency, string $postingDate): string
    {
        $months = self::MONTHS[$frequency];
        $date = \Carbon\CarbonImmutable::parse($postingDate)->startOfMonth();
        // Periods are calendar-aligned: month, quarter (Jan/Apr/Jul/Oct), half-year (Jan/Jul), year (Jan).
        $offset = ($date->month - 1) % $months;
        return $date->subMonths($offset)->subDay()->toDateString();
    }

    /** Fixed withdrawal fee in units. */
    public static function withdrawalFee(SavingsProduct $product): int
    {
        return $product->withdrawal_fee === null ? 0 : SavingsMoney::units((string) $product->withdrawal_fee);
    }

    private static function lookup(array $table, ?string $value): ?string
    {
        $v = strtolower(trim((string) $value));
        foreach ($table as $canonical => $aliases) {
            if (in_array($v, $aliases, true)) {
                return $canonical;
            }
        }
        return null;
    }
}
