<?php

namespace App\Support\Ui;

use Illuminate\Support\HtmlString;

/**
 * Phase 7B: display formatting for stored decimal strings. Works on the digits themselves (no float and no
 * extension), so a value is shown exactly, or rounded half away from zero only when a scale is asked for.
 */
final class Money
{
    /** @return array{text: string, negative: bool, empty: bool} */
    public static function parts(string|int|float|null $amount, ?int $decimals = null): array
    {
        $raw = $amount === null || $amount === '' ? null : (string) $amount;
        if ($raw === null) {
            return ['text' => '—', 'negative' => false, 'empty' => true];
        }
        if (! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $raw, $m)) {
            return ['text' => $raw, 'negative' => false, 'empty' => false];
        }
        $whole = ltrim($m[2], '0') ?: '0';
        $fraction = $m[3] ?? '';
        if ($decimals !== null) {
            $d = max(0, $decimals);
            $kept = substr($whole.str_pad($fraction, $d, '0'), 0, strlen($whole) + $d);
            if (isset($fraction[$d]) && $fraction[$d] >= '5') {
                $i = strlen($kept) - 1;
                while ($i >= 0 && $kept[$i] === '9') {
                    $kept[$i] = '0';
                    $i--;
                }
                $kept = $i < 0 ? '1'.$kept : substr_replace($kept, (string) ((int) $kept[$i] + 1), $i, 1);
            }
            $whole = ltrim(substr($kept, 0, strlen($kept) - $d), '0') ?: '0';
            $fraction = $d > 0 ? substr($kept, -$d) : '';
        }
        $negative = $m[1] === '-' && trim($whole.$fraction, '0') !== '';
        $grouped = strrev(implode(',', str_split(strrev($whole), 3)));

        return ['text' => ($negative ? '-' : '').$grouped.($fraction !== '' ? '.'.$fraction : ''), 'negative' => $negative, 'empty' => false];
    }

    /**
     * V1-D29: plain text for a stored decimal, for views that printed number_format((float) $x, n). Rounds half
     * away from zero on the digits at the scale the view showed; a missing value reads 0 as it did before.
     */
    public static function text(mixed $amount, ?int $decimals = null): string
    {
        if ($amount instanceof \Stringable) {
            $amount = (string) $amount;
        }
        if (is_float($amount)) {
            $amount = number_format($amount, max($decimals ?? 4, 4) + 2, '.', '');
        }

        return self::parts($amount === null || $amount === '' ? '0' : $amount, $decimals)['text'];
    }

    public static function html(string|int|float|null $amount, ?string $currency = null, ?int $decimals = null): HtmlString
    {
        $p = self::parts($amount, $decimals);
        $ccy = $currency && ! $p['empty'] ? '<span class="msp-ccy">'.e($currency).'</span>' : '';

        return new HtmlString('<span class="msp-money'.($p['negative'] ? ' msp-negative' : '').'">'.$ccy.e($p['text']).'</span>');
    }
}
