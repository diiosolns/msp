<?php

namespace App\Services\Settlement;

use App\Models\Loans\LoanDisbursement;
use App\Support\Money\Decimal;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reads the facts a settlement must match from the business record itself (never from the browser) and
 * hands a confirmed, journal-posted settlement back to the record's own trusted entry point.
 */
final class SettlementSources
{
    public function __construct(private readonly TenantAccess $access) {}

    public static function types(): array
    {
        return array_keys(config('settlement.sources', []));
    }

    /**
     * @return array{type:string,id:int,branch_id:int,amount:string,currency:string,direction:string,purpose:string,
     *   client_id:?int,initiated_by:?int,product_type:?string,product_id:?int,loan_id:?int,overrides:array<string,int>,
     *   description:string,module:string,event:string,status:string,settleable:bool}
     */
    public function facts(string $type, int $id, bool $lock = false): array
    {
        $def = config('settlement.sources.' . $type);
        abort_unless(is_array($def), 422, 'This record type cannot be settled.');
        $tenant = $this->access->id();
        $q = fn (string $table) => $lock ? DB::table($table)->where('tenant_id', $tenant)->lockForUpdate() : DB::table($table)->where('tenant_id', $tenant);
        $base = ['type' => $type, 'id' => $id, 'direction' => $def['direction'], 'purpose' => $type, 'module' => $def['module'],
            'event' => $def['event'], 'product_type' => null, 'product_id' => null, 'loan_id' => null, 'overrides' => [], 'client_id' => null];

        switch ($type) {
            case 'loan_disbursement':
                $r = $q('loan_disbursements')->where('id', $id)->first();
                abort_unless($r, 404);
                $loan = DB::table('loan_accounts')->where('tenant_id', $tenant)->where('id', $r->loan_id)->first();
                return ['client_id' => $loan ? (int) $loan->client_id : null, 'product_type' => 'loan',
                    'product_id' => $loan ? (int) $loan->loan_product_id : null, 'loan_id' => (int) $r->loan_id] + $base + [
                    'branch_id' => (int) $r->branch_id, 'amount' => Decimal::fmt($r->amount), 'currency' => strtoupper($r->currency_code),
                    'initiated_by' => $r->initiated_by ? (int) $r->initiated_by : null,
                    'description' => 'Loan disbursement ' . $r->disbursement_number, 'status' => (string) $r->status,
                    'settleable' => $r->status === 'approved' && $r->approved_by && $loan && $loan->status === 'pending_disbursement'];
            case 'loan_repayment':
                $r = $q('loan_repayments')->where('id', $id)->first();
                abort_unless($r, 404);
                $loan = DB::table('loan_accounts')->where('tenant_id', $tenant)->where('id', $r->loan_id)->first();
                return ['client_id' => $loan ? (int) $loan->client_id : null, 'product_type' => 'loan',
                    'product_id' => $loan ? (int) $loan->loan_product_id : null, 'loan_id' => (int) $r->loan_id] + $base + [
                    'branch_id' => (int) $r->branch_id, 'amount' => Decimal::fmt($r->amount),
                    'currency' => strtoupper($r->currency_code), 'initiated_by' => $r->received_by ? (int) $r->received_by : null,
                    'description' => 'Loan repayment ' . $r->receipt_number, 'status' => (string) $r->status, 'settleable' => $r->status === 'pending'];
            case 'savings_deposit':
            case 'savings_withdrawal':
                $r = $q('savings_transactions')->where('id', $id)->first();
                abort_unless($r, 404);
                abort_unless('savings_' . $r->transaction_type === $type, 422, 'Savings transaction type does not match.');
                $account = DB::table('savings_accounts')->where('tenant_id', $tenant)->where('id', $r->savings_account_id)->first();
                return ['client_id' => $account ? (int) $account->client_id : null, 'product_type' => 'savings',
                    'product_id' => $account ? (int) $account->savings_product_id : null] + $base + [
                    'branch_id' => (int) $r->branch_id, 'amount' => Decimal::fmt($r->amount),
                    'currency' => strtoupper((string) ($account->currency_code ?? '')), 'initiated_by' => $r->initiated_by ? (int) $r->initiated_by : null,
                    'description' => 'Savings ' . $r->transaction_type . ' ' . $r->transaction_number, 'status' => (string) $r->status,
                    'settleable' => $r->status === 'approved'];
            case 'payment_refund':
                $r = $q('pay_refunds')->where('id', $id)->first();
                abort_unless($r, 404);
                $original = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', $r->payment_transaction_id)->first();
                abort_unless($original, 404);
                return ['client_id' => $original->client_id ? (int) $original->client_id : null] + $base + ['branch_id' => (int) $original->branch_id,
                    'amount' => Decimal::fmt($r->amount), 'currency' => strtoupper($original->currency_code),
                    'initiated_by' => $r->requested_by ? (int) $r->requested_by : null,
                    'description' => 'Refund ' . $r->refund_reference . ' of ' . $original->transaction_number, 'status' => (string) $r->status,
                    'settleable' => $r->status === 'approved' && $r->approved_by];
            case 'expense_payment':
                $r = $q('acc_expenses')->where('id', $id)->first();
                abort_unless($r, 404);
                $category = DB::table('acc_expense_categories')->where('tenant_id', $tenant)->where('id', $r->category_id)->first();
                $amount = Decimal::fmt(Decimal::add($r->amount, $r->tax_amount ?? '0'));
                return ['overrides' => $category && $category->gl_account_id ? ['expense_category' => (int) $category->gl_account_id] : []] + $base + [
                    'branch_id' => (int) $r->branch_id, 'amount' => $amount, 'currency' => strtoupper($r->currency_code),
                    'initiated_by' => $r->requested_by ? (int) $r->requested_by : null,
                    'description' => 'Expense ' . ($r->expense_number ?: '#' . $r->id) . ': ' . mb_substr((string) $r->description, 0, 200),
                    'status' => (string) $r->status, 'settleable' => $r->status === 'approved' && $r->approved_by];
        }
        abort(422, 'This record type cannot be settled.');
    }

    /** Hands the settlement back to the record's trusted entry point. Each target re-verifies the evidence itself. */
    public function finalize(string $type, int $id, int $paymentId, int $journalId, string $externalReference): void
    {
        $tenant = $this->access->id();
        switch ($type) {
            case 'loan_disbursement':
                $record = LoanDisbursement::query()->where('tenant_id', $tenant)->findOrFail($id);
                app(\App\Services\Loans\LoanDisbursementService::class)->finalizeConfirmedSettlement($record, $paymentId, $journalId, $externalReference);
                return;
            case 'loan_repayment':
                app(\App\Services\Loans\LoanRepaymentService::class)->postConfirmed($id, $paymentId, $journalId);
                return;
            case 'savings_deposit':
            case 'savings_withdrawal':
                app(\App\Services\Savings\SavingsTransactionService::class)->postConfirmed($id, $paymentId, $journalId);
                return;
            case 'payment_refund':
            case 'expense_payment':
                $this->finalizeInternal($type, $id, $paymentId, $journalId);
                return;
        }
        abort(422, 'This record type cannot be settled.');
    }

    private function finalizeInternal(string $type, int $id, int $paymentId, int $journalId): void
    {
        $tenant = $this->access->id();
        $table = $type === 'payment_refund' ? 'pay_refunds' : 'acc_expenses';
        DB::transaction(function () use ($type, $id, $paymentId, $journalId, $tenant, $table) {
            $record = DB::table($table)->where('tenant_id', $tenant)->where('id', $id)->lockForUpdate()->first();
            abort_unless($record, 404);
            $done = $type === 'payment_refund' ? 'completed' : 'paid';
            $link = $type === 'payment_refund' ? 'payment_transaction_out_id' : 'payment_transaction_id';
            if ($record->status === $done) {
                abort_unless((int) $record->{$link} === $paymentId, 409, 'This record was settled with other evidence.');
                return;
            }
            $facts = $this->facts($type, $id);
            $this->access->manage('payments.settlements.create', $facts['branch_id']);
            if (!$facts['settleable']) {
                throw ValidationException::withMessages(['status' => 'The record is no longer awaiting settlement.']);
            }
            $this->assertEvidence($facts, $paymentId, $journalId);
            $update = ['status' => $done, $link => $paymentId, 'updated_at' => now()];
            if ($type === 'payment_refund') {
                $update['processed_at'] = now();
                $update['provider_reference'] = DB::table('pay_transactions')->where('id', $paymentId)->value('provider_reference');
            } else {
                $update['paid_at'] = now();
                $update['journal_entry_id'] = $journalId;
            }
            DB::table($table)->where('tenant_id', $tenant)->where('id', $id)->update($update);
            $this->access->record($type . '.settled', $table, $id, ['status' => $record->status], ['status' => $done, 'payment_transaction_id' => $paymentId, 'journal_entry_id' => $journalId]);
        }, 3);
    }

    /**
     * Shared evidence rule: completed payment and posted, unreversed, balanced journal of the exact amount and
     * currency, both referencing this record, in the record's branch, and not consumed by any other settlement.
     */
    public function assertEvidence(array $facts, int $paymentId, int $journalId): void
    {
        $tenant = $this->access->id();
        $payment = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', $paymentId)->lockForUpdate()->first();
        $journal = DB::table('acc_journal_entries')->where('tenant_id', $tenant)->where('id', $journalId)->lockForUpdate()->first();
        $ok = $payment && $payment->status === 'completed' && $payment->completed_at
            && (int) $payment->branch_id === $facts['branch_id'] && $payment->direction === $facts['direction']
            && strtoupper($payment->currency_code) === $facts['currency'] && Decimal::eq($payment->amount, $facts['amount'])
            && $payment->source_type === $facts['type'] && (int) $payment->source_id === $facts['id'];
        if (!$ok) {
            throw ValidationException::withMessages(['payment' => 'A completed payment for exactly this record, amount, currency and direction is required.']);
        }
        $ok = $journal && $journal->status === 'posted' && $journal->posted_at && $journal->reversed_by_id === null
            && (int) $journal->branch_id === $facts['branch_id'] && strtoupper($journal->currency_code) === $facts['currency']
            && Decimal::eq($journal->total_debit, $journal->total_credit) && Decimal::eq($journal->total_debit, $facts['amount'])
            && $journal->source_type === $facts['type'] && (int) $journal->source_id === $facts['id'];
        if (!$ok) {
            throw ValidationException::withMessages(['journal' => 'A posted, balanced journal for exactly this record and amount is required.']);
        }
        $reused = DB::table('pay_transactions')->where('tenant_id', $tenant)->where('id', '<>', $paymentId)
            ->where('journal_entry_id', $journalId)->exists();
        if ($reused) {
            throw ValidationException::withMessages(['journal' => 'This journal already settles another payment.']);
        }
    }
}
