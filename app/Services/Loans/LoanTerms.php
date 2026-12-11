<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Models\Loans\LoanAccount;
use App\Models\Loans\LoanApplication;
use App\Support\Money\Decimal;
use Illuminate\Validation\ValidationException;

/**
 * Sanctioned loan terms: the approved principal, the rate and term recorded on the application, the product's
 * interest method and frequency, and the fee snapshot quoted when the application was made.
 *
 * Fees by charge event (decision D-25):
 *  - application, approval, disbursement: upfront, withheld from the payout at disbursement and recognised as fee
 *    income by the disbursement journal (net payout = principal - upfront fees);
 *  - repayment: the quoted amount is spread evenly over the installments (fees_due), collected with them;
 *  - closure: added to the last installment.
 * A percentage fee is applied to the approved principal with the snapshot's rate; a fixed fee keeps its amount.
 * An application approved before fee snapshots existed (no metadata.fees) uses the product's current fees.
 */
final class LoanTerms
{
    /** @return array{upfront:string, installment:string, final:string, lines:list<array>} */
    public static function fees(LoanApplication $app, string $principal): array
    {
        $snapshot = is_array($app->metadata) && array_key_exists('fees', $app->metadata) && is_array($app->metadata['fees'])
            ? $app->metadata['fees']
            : LoanFees::quote((int) $app->tenant_id, (int) $app->loan_product_id, $principal)['fees'];
        $out = ['upfront' => '0', 'installment' => '0', 'final' => '0', 'lines' => []];
        foreach ($snapshot as $fee) {
            $method = (string) ($fee['calculation_method'] ?? '');
            $amount = $method === 'percentage'
                ? Decimal::fmt(Decimal::div(Decimal::mul($principal, (string) $fee['rate'], 12), '100'))
                : Decimal::fmt((string) ($fee['amount'] ?? '0'));
            $event = (string) ($fee['charge_event'] ?? '');
            $bucket = match (true) {
                in_array($event, LoanFees::UPFRONT, true) => 'upfront',
                $event === 'repayment' => 'installment',
                $event === 'closure' => 'final',
                default => throw ValidationException::withMessages(['fees' => "Unknown fee charge event \"{$event}\"."]),
            };
            $out[$bucket] = Decimal::fmt(Decimal::add($out[$bucket], $amount));
            $out['lines'][] = ['fee_code' => $fee['fee_code'] ?? null, 'charge_event' => $event, 'amount' => $amount];
        }
        foreach (['upfront', 'installment', 'final'] as $k) {
            $out[$k] = Decimal::fmt($out[$k]);
        }
        return $out;
    }

    /** Currency minor unit (reference data), default 2. */
    public static function scale(string $currency): int
    {
        foreach ((array) config('microfinance_access.reference_data.currencies', []) as $c) {
            if (strtoupper((string) ($c['code'] ?? '')) === strtoupper($currency)) {
                return (int) ($c['decimal_places'] ?? 2);
            }
        }
        return 2;
    }

    /**
     * The initial schedule for an account from its sanctioned terms, anchored on the disbursement date.
     *
     * @return list<array<string,string|int>>
     */
    public static function initialSchedule(LoanAccount $loan, LoanApplication $app, string $disbursedOn): array
    {
        $fees = self::fees($app, (string) $loan->principal_amount);
        try {
            return app(ScheduleGenerator::class)->generate((string) $loan->principal_amount, (string) $loan->annual_interest_rate,
                (string) $loan->interest_method, (int) $loan->term, (string) $loan->term_unit, (string) $loan->repayment_frequency,
                $disbursedOn, $fees['installment'], $fees['final'], self::scale((string) $loan->currency_code));
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['schedule' => $e->getMessage()]);
        }
    }

    /** Refuses terms that cannot produce a schedule, and upfront fees that would leave no payout. */
    public static function assertSchedulable(LoanApplication $app, string $principal, string $method, int $term, string $termUnit,
        string $frequency, string $rate): array
    {
        try {
            ScheduleGenerator::installmentCount($term, $termUnit, $frequency);
            if (!in_array(strtolower($method), ScheduleGenerator::METHODS, true)) {
                throw new \InvalidArgumentException("The product's interest method \"{$method}\" is not supported.");
            }
            if (!is_numeric($rate) || Decimal::cmp($rate, '0') < 0) {
                throw new \InvalidArgumentException('The sanctioned interest rate is invalid.');
            }
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['terms' => $e->getMessage()]);
        }
        $fees = self::fees($app, $principal);
        if (Decimal::cmp($fees['upfront'], $principal) >= 0) {
            throw ValidationException::withMessages(['fees' => "Upfront fees ({$fees['upfront']}) are not less than the approved principal ({$principal})."]);
        }
        return $fees;
    }
}
