<?php

namespace App\Services\Platform;

use Illuminate\Validation\ValidationException;

/** Exact fixed-scale decimal operations without floats or a BCMath dependency. */
final class BillingMoney
{
    public static function normalize(string|int $amount): string
    {
        $value = trim((string) $amount);
        if (!preg_match('/^\d{1,16}(?:\.\d{1,4})?$/D', $value)) {
            throw ValidationException::withMessages(['amount' => 'Use a non-negative amount with up to four decimal places.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        return $whole . '.' . str_pad($fraction, 4, '0');
    }

    private static function digits(string $amount): string
    {
        return ltrim(str_replace('.', '', self::normalize($amount)), '0') ?: '0';
    }

    private static function cmpDigits(string $a, string $b): int
    {
        $a = ltrim($a, '0') ?: '0';
        $b = ltrim($b, '0') ?: '0';
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b) <=> 0;
    }

    private static function formatted(string $digits): string
    {
        $digits = str_pad(ltrim($digits, '0') ?: '0', 5, '0', STR_PAD_LEFT);
        return self::normalize(substr($digits, 0, -4) . '.' . substr($digits, -4));
    }

    public static function compare(string $a, string $b): int
    {
        return self::cmpDigits(self::digits($a), self::digits($b));
    }

    public static function add(string $a, string $b): string
    {
        $a = strrev(self::digits($a));
        $b = strrev(self::digits($b));
        $carry = 0;
        $result = '';
        for ($i = 0, $n = max(strlen($a), strlen($b)); $i < $n || $carry; $i++) {
            $sum = (int) ($a[$i] ?? 0) + (int) ($b[$i] ?? 0) + $carry;
            $result .= $sum % 10;
            $carry = intdiv($sum, 10);
        }
        return self::formatted(strrev($result));
    }

    public static function subtract(string $a, string $b): string
    {
        if (self::compare($a, $b) < 0) {
            throw ValidationException::withMessages(['amount' => 'The amount exceeds the available balance.']);
        }
        $a = strrev(self::digits($a));
        $b = strrev(self::digits($b));
        $borrow = 0;
        $result = '';
        for ($i = 0; $i < strlen($a); $i++) {
            $digit = (int) $a[$i] - (int) ($b[$i] ?? 0) - $borrow;
            $borrow = $digit < 0 ? 1 : 0;
            $result .= ($digit + 10) % 10;
        }
        return self::formatted(strrev($result));
    }
}
