<?php
namespace App\Services\Savings;

use Illuminate\Validation\ValidationException;

/** Exact four-decimal integer-unit arithmetic for DECIMAL(20,4) values. */
final class SavingsMoney
{
    public static function units(string|int|float $value): int
    {
        $v = trim((string) $value);
        if (!preg_match('/^(-?)(\d{1,14})(?:\.(\d{1,4}))?$/', $v, $m)) {
            throw ValidationException::withMessages(['amount' => 'Amount must have at most four decimal places.']);
        }
        $whole = (int) $m[2];
        $fraction = (int) str_pad($m[3] ?? '', 4, '0');
        return ($m[1] === '-' ? -1 : 1) * ($whole * 10000 + $fraction);
    }
    public static function format(int $units): string
    {
        $negative = $units < 0 ? '-' : '';
        $abs = abs($units);
        return $negative . intdiv($abs, 10000) . '.' . str_pad((string) ($abs % 10000), 4, '0', STR_PAD_LEFT);
    }
}
