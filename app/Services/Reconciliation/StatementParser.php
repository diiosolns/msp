<?php

namespace App\Services\Reconciliation;

use App\Support\Money\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Parses statement text exactly: amounts are validated as decimals with at most four places (never rounded or
 * passed through floats), timestamps are read in the statement's time zone and stored in the application
 * time zone. The content hash is taken over normalised text (line endings, surrounding blanks), so the same
 * statement pasted or uploaded twice is recognised.
 */
final class StatementParser
{
    public const MAX_ROWS = 5000;

    public static function normalise(string $text): string
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));
        return implode("\n", $lines) . "\n";
    }

    public static function hash(string $text): string
    {
        return hash('sha256', self::normalise($text));
    }

    /**
     * Provider statement. With a header row:
     *   reference,transaction_time,type,direction,currency,gross_amount,fee_amount,net_amount[,external_id]
     * type: payment|refund|reversal|fee. Without a header, the legacy two-column "reference,amount" form is read as a
     * payment in the reconciliation's currency and direction with no fee and no time.
     *
     * @return list<array<string,mixed>>
     */
    public static function provider(string $text, string $timezone, string $currency, string $direction): array
    {
        $rows = self::rows($text);
        $header = array_map('strtolower', $rows[0] ?? []);
        $full = in_array('reference', $header, true) && in_array('gross_amount', $header, true);
        if ($full) {
            array_shift($rows);
        }
        $out = [];
        $errors = [];
        foreach ($rows as $i => $cols) {
            $n = $i + 1;
            if ($full) {
                $r = @array_combine(array_slice($header, 0, count($cols)), $cols);
                if (!$r || count($cols) < 8) {
                    $errors["line_{$n}"] = "Line {$n}: expected 8 or 9 columns.";
                    continue;
                }
                $row = [
                    'reference' => $r['reference'], 'external_id' => $r['external_id'] ?? null,
                    'transaction_at' => $r['transaction_time'], 'entry_type' => strtolower($r['type']),
                    'direction' => strtolower($r['direction']), 'currency_code' => strtoupper($r['currency']),
                    'gross_amount' => $r['gross_amount'], 'fee_amount' => $r['fee_amount'] === '' ? '0' : $r['fee_amount'],
                    'net_amount' => $r['net_amount'],
                ];
            } else {
                if (count($cols) !== 2) {
                    $errors["line_{$n}"] = "Line {$n}: expected PROVIDER_REFERENCE,AMOUNT.";
                    continue;
                }
                $row = ['reference' => $cols[0], 'external_id' => null, 'transaction_at' => null, 'entry_type' => 'payment',
                    'direction' => $direction, 'currency_code' => $currency, 'gross_amount' => $cols[1], 'fee_amount' => '0', 'net_amount' => $cols[1]];
            }
            if ($row['reference'] === '' || mb_strlen($row['reference']) > 191) {
                $errors["line_{$n}"] = "Line {$n}: reference is required (max 191 characters).";
                continue;
            }
            if (!in_array($row['entry_type'], ['payment', 'refund', 'reversal', 'fee'], true)) {
                $errors["line_{$n}"] = "Line {$n}: type must be payment, refund, reversal or fee.";
                continue;
            }
            if (!in_array($row['direction'], ['inbound', 'outbound'], true) || !preg_match('/^[A-Z]{3}$/', $row['currency_code'])) {
                $errors["line_{$n}"] = "Line {$n}: direction must be inbound or outbound and currency a 3-letter code.";
                continue;
            }
            foreach (['gross_amount', 'fee_amount', 'net_amount'] as $field) {
                if (!Decimal::isValid($row[$field])) {
                    $errors["line_{$n}"] = "Line {$n}: {$field} must be a non-negative amount with at most four decimal places.";
                    continue 2;
                }
                $row[$field] = Decimal::fmt($row[$field]);
            }
            if ($row['transaction_at'] !== null) {
                try {
                    $local = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $row['transaction_at'], $timezone);
                    // Reject overflowing values (2026-02-31, 25:00:00) instead of silently rolling them over.
                    if (!$local || $local->format('Y-m-d H:i:s') !== $row['transaction_at']) {
                        throw new \InvalidArgumentException('invalid time');
                    }
                    $row['transaction_at'] = $local->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
                } catch (\Throwable) {
                    $errors["line_{$n}"] = "Line {$n}: transaction_time must be YYYY-MM-DD HH:MM:SS in the statement time zone.";
                    continue;
                }
            }
            $row['line_no'] = $n;
            $row['row_sha256'] = hash('sha256', implode('|', $cols));
            $out[] = $row;
        }
        if ($errors) {
            throw ValidationException::withMessages(['statement_lines' => array_slice(array_values($errors), 0, 20)]);
        }
        if (!$out) {
            throw ValidationException::withMessages(['statement_lines' => 'The statement has no lines.']);
        }
        return $out;
    }

    /**
     * Bank statement with a header row: date,description,reference,debit,credit[,type]
     * debit = money leaving the account (payments, fees), credit = money entering it (deposits, interest).
     * type: transaction|fee|interest (default transaction).
     *
     * @return list<array<string,mixed>>
     */
    public static function bank(string $text): array
    {
        $rows = self::rows($text);
        $header = array_map('strtolower', array_shift($rows) ?? []);
        if (array_slice($header, 0, 5) !== ['date', 'description', 'reference', 'debit', 'credit']) {
            throw ValidationException::withMessages(['statement_lines' => 'The first line must be the header: date,description,reference,debit,credit[,type].']);
        }
        $out = [];
        $errors = [];
        foreach ($rows as $i => $cols) {
            $n = $i + 1;
            if (count($cols) < 5 || count($cols) > 6) {
                $errors[] = "Line {$n}: expected 5 or 6 columns.";
                continue;
            }
            [$date, $description, $reference, $debit, $credit] = $cols;
            $type = strtolower($cols[5] ?? 'transaction') ?: 'transaction';
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$d || $d->format('Y-m-d') !== $date) {
                $errors[] = "Line {$n}: date must be YYYY-MM-DD.";
                continue;
            }
            $debit = $debit === '' ? '0' : $debit;
            $credit = $credit === '' ? '0' : $credit;
            if (!Decimal::isValid($debit) || !Decimal::isValid($credit)) {
                $errors[] = "Line {$n}: debit and credit must be non-negative amounts with at most four decimal places.";
                continue;
            }
            if (Decimal::isPositive($debit) === Decimal::isPositive($credit)) {
                $errors[] = "Line {$n}: exactly one of debit or credit must be positive.";
                continue;
            }
            if (!in_array($type, ['transaction', 'fee', 'interest'], true)) {
                $errors[] = "Line {$n}: type must be transaction, fee or interest.";
                continue;
            }
            $out[] = ['transaction_date' => $date, 'description' => mb_substr($description, 0, 255), 'reference' => mb_substr($reference, 0, 191),
                'debit' => Decimal::fmt($debit), 'credit' => Decimal::fmt($credit), 'line_type' => $type, 'line_no' => $n,
                'row_sha256' => hash('sha256', implode('|', $cols))];
        }
        if ($errors) {
            throw ValidationException::withMessages(['statement_lines' => array_slice($errors, 0, 20)]);
        }
        return $out;
    }

    /** @return list<list<string>> */
    private static function rows(string $text): array
    {
        $lines = explode("\n", rtrim(self::normalise($text), "\n"));
        if (count($lines) > self::MAX_ROWS + 1) {
            throw ValidationException::withMessages(['statement_lines' => 'At most ' . self::MAX_ROWS . ' statement lines per import.']);
        }
        return array_values(array_filter(array_map(fn ($l) => array_map('trim', str_getcsv($l, ',', '"', '')), $lines), fn ($r) => $r !== [''] && $r !== []));
    }
}
