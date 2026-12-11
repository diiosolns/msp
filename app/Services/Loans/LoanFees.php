<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Support\Money\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fees configured on the loan product (loan_product_fees). Computed by the server from the product,
 * never accepted from the browser, and stored as a snapshot in loan_applications.metadata["fees"].
 * Fees are not charged here; charging belongs to the disbursement/repayment phase.
 */
final class LoanFees
{
    /** Events whose fees are payable from or before the principal (upfront). */
    public const UPFRONT = ['application', 'approval', 'disbursement'];
    /** The events LoanProductController accepts. */
    public const EVENTS = ['application', 'approval', 'disbursement', 'repayment', 'closure'];

    /** @return array{fees: list<array>, upfront_total: string} */
    public static function quote(int $tenantId, int $productId, string $principal): array
    {
        $rows = DB::table('loan_product_fees')->where('tenant_id', $tenantId)->where('loan_product_id', $productId)
            ->where('active', 1)->orderBy('id')->get();
        $fees = [];
        $upfront = '0';
        foreach ($rows as $row) {
            $method = strtolower((string) $row->calculation_method);
            if ($method === 'fixed' && $row->amount !== null && Decimal::cmp($row->amount, '0') >= 0) {
                $amount = Decimal::fmt($row->amount);
            } elseif ($method === 'percentage' && $row->percentage !== null
                && Decimal::cmp($row->percentage, '0') >= 0 && Decimal::cmp($row->percentage, '100') <= 0) {
                $amount = Decimal::fmt(Decimal::div(Decimal::mul($principal, $row->percentage, 12), '100'));
            } else {
                throw ValidationException::withMessages(['loan_product_id' =>
                    "Product fee \"{$row->name}\" has an invalid configuration (method \"{$row->calculation_method}\"). Correct the loan product before applying."]);
            }
            $event = strtolower((string) $row->charge_event);
            if (!in_array($event, self::EVENTS, true)) {
                throw ValidationException::withMessages(['loan_product_id' =>
                    "Product fee \"{$row->name}\" has an unknown charge event (\"{$row->charge_event}\"). Correct the loan product before applying."]);
            }
            $fees[] = ['fee_id' => (int) $row->id, 'fee_code' => (string) $row->fee_code, 'name' => (string) $row->name,
                'calculation_method' => $method, 'charge_event' => $event, 'rate' => $method === 'percentage' ? (string) $row->percentage : null,
                'amount' => $amount];
            if (in_array($event, self::UPFRONT, true)) $upfront = Decimal::fmt(Decimal::add($upfront, $amount));
        }
        return ['fees' => $fees, 'upfront_total' => $upfront];
    }

    /** Upfront fees must leave a positive net amount for the borrower. */
    public static function assertAffordable(array $quote, string $principal, string $field = 'requested_amount'): void
    {
        if (Decimal::cmp($quote['upfront_total'], $principal) >= 0) {
            throw ValidationException::withMessages([$field =>
                "Upfront fees ({$quote['upfront_total']}) are not less than the principal ({$principal})."]);
        }
    }
}
