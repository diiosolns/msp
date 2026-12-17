<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;

/**
 * Institution settings > Number sequences also number loan disbursements, loan repayment receipts (and their
 * reversals), savings transactions and payment refunds. Without a configured sequence the defaults are DIS-, RCP-,
 * ST- and REF- with 6 digits.
 */
final class NumberSequenceTransactionsTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase7();
    }

    private function sequence(string $entity, string $prefix, int $next = 1, int $padding = 6): void
    {
        $this->as('owner')->post(route('tenant.number-sequences.store'), ['entity_type' => $entity, 'prefix' => $prefix,
            'year' => 2026, 'next_number' => $next, 'padding' => $padding])->assertSessionHasNoErrors();
    }

    private function refund(): string
    {
        $original = $this->completedPayment('100.0000', 'TP-REF', '2026-02-01 08:00:00', ['provider' => 'testpay', 'source_type' => null]);
        $this->allow($this->u['acc'], 'payments.refunds.create', $this->t->branch_id);
        $this->as('acc')->post(route('payments.refunds.store'), ['payment_transaction_id' => $original, 'amount' => '60.0000',
            'reason' => 'Client overpaid the instalment'])->assertSessionHasNoErrors();

        return (string) DB::table('pay_refunds')->where('id', $this->lastId('pay_refunds'))->value('refund_reference');
    }

    public function test_the_new_entity_types_are_offered_on_the_sequence_form(): void
    {
        $this->as('owner')->get(route('tenant.number-sequences.create'))->assertOk()
            ->assertSee('Savings transaction')->assertSee('Loan repayment receipt')->assertSee('Loan disbursement')->assertSee('Payment refund');
    }

    public function test_disbursements_receipts_savings_transactions_and_refunds_use_configured_sequences(): void
    {
        $this->sequence('loan_disbursement', 'DB-', 5);
        $this->sequence('loan_repayment', 'RC/', 1, 4);
        $this->sequence('savings_transaction', 'SVT-', 70);
        $this->sequence('payment_refund', 'RF-');

        [, $loan] = $this->approvedLoan();
        $disbursement = $this->disburse($loan);
        $this->assertSame('DB-000005', DB::table('loan_disbursements')->where('id', $disbursement)->value('disbursement_number'));
        $receipt = $this->receipt($loan, '50000.0000', 'RCPT-1');
        $this->assertSame('RC/0001', DB::table('loan_repayments')->where('id', $receipt)->value('receipt_number'));

        $account = $this->approvedSavings();
        $deposit = $this->savingsMove('deposit', $account, '100000.0000', 'DEP-1');
        $this->assertSame('SVT-000070', DB::table('savings_transactions')->where('id', $deposit)->value('transaction_number'));

        $this->assertSame('RF-000001', $this->refund());

        $next = DB::table('tenant_number_sequences')->where('tenant_id', $this->t->id)->where('year', 2026)->pluck('next_number', 'entity_type');
        $this->assertSame([6, 2, 71, 2], [(int) $next['loan_disbursement'], (int) $next['loan_repayment'],
            (int) $next['savings_transaction'], (int) $next['payment_refund']]);
    }

    public function test_without_configured_sequences_the_defaults_are_used(): void
    {
        [, $loan] = $this->approvedLoan();
        $disbursement = $this->disburse($loan);
        $this->assertSame('DIS-000001', DB::table('loan_disbursements')->where('id', $disbursement)->value('disbursement_number'));
        $receipt = $this->receipt($loan, '50000.0000', 'RCPT-1');
        $this->assertSame('RCP-000001', DB::table('loan_repayments')->where('id', $receipt)->value('receipt_number'));
        $account = $this->approvedSavings();
        $deposit = $this->savingsMove('deposit', $account, '100000.0000', 'DEP-1');
        $this->assertSame('ST-000001', DB::table('savings_transactions')->where('id', $deposit)->value('transaction_number'));
        $this->assertSame('REF-000001', $this->refund());
    }
}
