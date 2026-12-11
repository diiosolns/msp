<?php

namespace App\Services\Loans;

use App\Support\Money\Decimal;
use App\Models\Loans\LoanAccount;
use App\Models\Loans\LoanApplication;
use App\Models\Loans\LoanDisbursement;
use App\Services\Clients\ClientEligibility;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One full disbursement per loan. Initiation and approval do NOT transfer funds.
 * A trusted settlement/accounting integration must confirm payment and journal
 * posting before finalizeConfirmedSettlement() is called.
 */
class LoanDisbursementService
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanAccountService $accounts
    ) {}

    public function accessibleBranchIds(): array
    {
        return $this->accounts->accessibleBranchIds();
    }

    private function tenantId(): int
    {
        return (int) $this->access->id();
    }

    private function assertBranch(int $branchId): void
    {
        abort_unless(in_array($branchId, $this->accessibleBranchIds(), true), 403,
            'You are not authorized to access this branch.');
    }

    /** Create a pending instruction, not a completed financial transaction. */
    public function initiate(LoanAccount $loan, array $data): LoanDisbursement
    {
        $this->access->manage('loans.disbursements.create');
        $tenantId = $this->tenantId();
        abort_unless((int) $loan->tenant_id === $tenantId, 404);
        $this->assertBranch((int) $loan->branch_id);

        return DB::transaction(function () use ($loan, $data, $tenantId) {
            $locked = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_disbursement') {
                throw ValidationException::withMessages(['loan_id' => 'The loan is not awaiting disbursement.']);
            }
            $application = LoanApplication::query()->where('tenant_id', $tenantId)
                ->whereKey($locked->application_id)->firstOrFail();
            if ($application->status !== 'approved' ||
                !Decimal::eq($application->approved_amount, $locked->principal_amount)) {
                throw ValidationException::withMessages(['loan_id' => 'The loan must match a finally approved application.']);
            }
            // The borrower must still be active with approved KYC when money is about to move.
            ClientEligibility::assertCredit($tenantId, (int) $application->client_id, 'loan_id');
            // Full single disbursement only. A unique index on (tenant_id, loan_id)
            // is recommended for an additional database-level concurrency guarantee.
            if (LoanDisbursement::query()->where('tenant_id', $tenantId)
                ->where('loan_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['loan_id' => 'A disbursement instruction already exists for this loan.']);
            }
            $uuid = (string) Str::uuid();
            $record = LoanDisbursement::query()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $locked->branch_id,
                'loan_id' => $locked->id,
                'disbursement_number' => 'PENDING-' . $uuid,
                'amount' => $locked->principal_amount,
                'currency_code' => $locked->currency_code,
                'payment_method' => $data['payment_method'],
                'destination_reference' => $data['destination_reference'] ?? null,
                'payment_transaction_id' => null,
                'journal_entry_id' => null,
                'status' => 'pending_approval',
                'initiated_by' => auth()->id(),
                'approved_by' => null,
                'disbursed_at' => null,
                'external_reference' => null,
            ]);
            $record->update(['disbursement_number' => 'DIS-' . str_pad((string) $record->id, 8, '0', STR_PAD_LEFT)]);
            $this->access->record('loan.disbursement.initiated', 'loan_disbursements', $record->id, [], [
                'loan_id' => $locked->id, 'amount' => $record->amount, 'status' => $record->status,
            ]);
            return $record->fresh();
        }, 3);
    }

    /** Maker-checker approval. Does not initiate an external payment. */
    public function approve(LoanDisbursement $disbursement): LoanDisbursement
    {
        $this->access->manage('loans.applications.disburse');
        $tenantId = $this->tenantId();
        abort_unless((int) $disbursement->tenant_id === $tenantId, 404);
        $this->assertBranch((int) $disbursement->branch_id);

        return DB::transaction(function () use ($disbursement, $tenantId) {
            $record = LoanDisbursement::query()->where('tenant_id', $tenantId)
                ->whereKey($disbursement->id)->lockForUpdate()->firstOrFail();
            if ($record->status !== 'pending_approval') {
                throw ValidationException::withMessages(['status' => 'Only pending instructions can be approved.']);
            }
            abort_if((int) $record->initiated_by === (int) auth()->id(), 403,
                'The initiator cannot approve their own disbursement.');
            $loan = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereKey($record->loan_id)->firstOrFail();
            if ($loan->status !== 'pending_disbursement') {
                throw ValidationException::withMessages(['loan_id' => 'The loan is no longer awaiting disbursement.']);
            }
            ClientEligibility::assertCredit($tenantId, (int) $loan->client_id, 'loan_id');
            $record->update(['status' => 'approved', 'approved_by' => auth()->id()]);
            $this->access->record('loan.disbursement.approved', 'loan_disbursements', $record->id,
                ['status' => 'pending_approval'], ['status' => 'approved', 'approved_by' => auth()->id()]);
            return $record->fresh();
        }, 3);
    }

    /**
     * TRUSTED-INTEGRATION ENTRY POINT ONLY: do not expose as an HTTP form or
     * accept IDs from a browser. The payment adapter must have verified the
     * provider's signed callback or reconciliation evidence independently.
     * The journal must already be posted and the repayment schedule generated.
     */
    public function finalizeConfirmedSettlement(
        LoanDisbursement $disbursement,
        int $paymentTransactionId,
        int $journalEntryId,
        string $externalReference
    ): LoanDisbursement {
        $this->access->manage('loans.applications.disburse');
        $tenantId = $this->tenantId();
        abort_unless((int) $disbursement->tenant_id === $tenantId, 404);
        $this->assertBranch((int) $disbursement->branch_id);

        return DB::transaction(function () use ($disbursement, $tenantId, $paymentTransactionId, $journalEntryId, $externalReference) {
            // Lock the account first, matching the account service's lock ordering.
            $loan = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereKey($disbursement->loan_id)->lockForUpdate()->firstOrFail();
            $record = LoanDisbursement::query()->where('tenant_id', $tenantId)
                ->whereKey($disbursement->id)->lockForUpdate()->firstOrFail();
            if ($record->status === 'completed' &&
                (int) $record->payment_transaction_id === $paymentTransactionId &&
                (int) $record->journal_entry_id === $journalEntryId) {
                return $record; // Idempotent callback retry.
            }
            if ($record->status !== 'approved' || !$record->approved_by ||
                $loan->status !== 'pending_disbursement') {
                throw ValidationException::withMessages(['status' => 'Disbursement is not approved and awaiting settlement.']);
            }
            if (trim($externalReference) === '') {
                throw ValidationException::withMessages(['external_reference' => 'A confirmed provider reference is required.']);
            }
            $payment = DB::table('pay_transactions')->where('tenant_id', $tenantId)
                ->where('branch_id', $record->branch_id)->where('id', $paymentTransactionId)
                ->lockForUpdate()->first();
            $journal = DB::table('acc_journal_entries')->where('tenant_id', $tenantId)
                ->where('branch_id', $record->branch_id)->where('id', $journalEntryId)
                ->lockForUpdate()->first();
            if (!$payment || $payment->status !== 'completed' || !$payment->completed_at ||
                $payment->direction !== 'outbound' ||
                (string) $payment->currency_code !== (string) $record->currency_code ||
                !Decimal::eq($payment->amount, $record->amount) ||
                (int) $payment->client_id !== (int) $loan->client_id) {
                throw ValidationException::withMessages(['payment' => 'Completed, matching outbound payment evidence is required.']);
            }
            if (!$journal || $journal->status !== 'posted' || !$journal->posted_at ||
                (string) $journal->currency_code !== (string) $record->currency_code ||
                !Decimal::eq($journal->total_debit, $journal->total_credit) ||
                !Decimal::isPositive($journal->total_debit)) {
                throw ValidationException::withMessages(['journal' => 'A balanced posted journal is required.']);
            }
            // Source links should be set by the payment/accounting integration.
            if (($payment->source_type !== 'loan_disbursement' || (int) $payment->source_id !== (int) $record->id) ||
                ($journal->source_type !== 'loan_disbursement' || (int) $journal->source_id !== (int) $record->id)) {
                throw ValidationException::withMessages(['evidence' => 'Payment and journal must reference this disbursement.']);
            }
            if (DB::table('loan_disbursements')->where('tenant_id', $tenantId)
                ->where('id', '<>', $record->id)
                ->where(function ($q) use ($paymentTransactionId, $journalEntryId) {
                    $q->where('payment_transaction_id', $paymentTransactionId)
                        ->orWhere('journal_entry_id', $journalEntryId);
                })->exists()) {
                throw ValidationException::withMessages(['evidence' => 'Settlement evidence is already linked to another disbursement.']);
            }
            if (!DB::table('loan_schedules')->where('tenant_id', $tenantId)
                ->where('loan_id', $loan->id)->exists()) {
                throw ValidationException::withMessages(['schedule' => 'Repayment schedule must be generated before settlement finalization.']);
            }
            $record->update([
                'status' => 'completed',
                'payment_transaction_id' => $paymentTransactionId,
                'journal_entry_id' => $journalEntryId,
                'external_reference' => $externalReference,
                'disbursed_at' => $payment->completed_at,
            ]);
            // The account service independently checks the completed, posted
            // disbursement and repayment schedule before activating the loan.
            $this->accounts->activateAfterConfirmedDisbursement($loan);
            $this->access->record('loan.disbursement.completed', 'loan_disbursements', $record->id,
                ['status' => 'approved'], ['status' => 'completed', 'payment_transaction_id' => $paymentTransactionId,
                    'journal_entry_id' => $journalEntryId]);
            return $record->fresh();
        }, 3);
    }
}
