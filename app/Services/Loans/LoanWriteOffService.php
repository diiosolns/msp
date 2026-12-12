<?php
namespace App\Services\Loans;

use App\Support\Money\Decimal;
use App\Models\Loans\{LoanAccount, LoanWriteOff};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LoanWriteOffService
{
    public function __construct(private readonly LoanCollectionsAccess $scope) {}
    public function query(): Builder
    {
        $this->scope->authorize('loans.write_offs.view');
        return $this->scope->scoped(LoanWriteOff::class);
    }
    public function find(int $id): LoanWriteOff
    {
        return $this->query()->with(['loan.client', 'requestedBy', 'approvedBy', 'journalEntry', 'loanRecoveries'])->findOrFail($id);
    }

    /** Request only. Does not reduce outstanding balances. */
    public function request(int $loanId, string $reason): LoanWriteOff
    {
        $this->scope->authorize('loans.write_offs.create');
        abort_unless(mb_strlen(trim($reason)) >= 10, 422, 'Provide a reason of at least ten characters.');
        return DB::transaction(function () use ($loanId, $reason) {
            $loan = $this->scope->loans()->whereKey($loanId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($loan->status, ['active', 'overdue', 'in_arrears'], true), 422, 'Loan is not eligible.');
            // Only principal is on the books (interest, fees and penalties are recognised when received), so a
            // write-off needs principal to write off; other balances are waived or collected instead.
            abort_unless(Decimal::isPositive($loan->principal_outstanding), 422, 'The loan has no outstanding principal to write off.');
            abort_if(LoanWriteOff::query()->where('tenant_id', $this->scope->tenantId())->where('loan_id', $loan->id)
                ->whereIn('status', ['pending', 'approved', 'posted'])->exists(), 422, 'Existing active write-off request.');
            $record = LoanWriteOff::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'loan_id' => $loan->id,
                'principal_amount' => $loan->principal_outstanding,
                'interest_amount' => $loan->interest_outstanding,
                'fees_amount' => $loan->fees_outstanding,
                'penalty_amount' => $loan->penalty_outstanding,
                'reason' => $reason, 'requested_by' => auth()->id(), 'status' => 'pending',
            ]);
            $this->scope->audit('loan.write_off.requested', 'loan_write_offs', $record->id, null, $record->toArray());
            return $record;
        });
    }

    public function decide(int $id, string $decision): LoanWriteOff
    {
        $this->scope->authorize('loans.write_offs.decide');
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);
        return DB::transaction(function () use ($id, $decision) {
            $record = $this->query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($record->status === 'pending', 422, 'Request has already been decided.');
            abort_if((int) $record->requested_by === (int) auth()->id(), 403, 'Maker cannot approve own request.');
            $before = $record->toArray();
            $record->status = $decision;
            $record->approved_by = auth()->id(); // Decision maker; for rejection, see status.
            $record->save();
            $this->scope->audit('loan.write_off.'.$decision, 'loan_write_offs', $record->id, $before, $record->toArray());
            return $record;
        });
    }

    /**
     * Accounting maker drafts the write-off journal from the GL mapping loan.write_off (Dr loan-loss expense or
     * allowance / Cr loan portfolio) for the principal only; it then goes through the journal workflow. Posting
     * finalises the write-off (LoanJournalHooks) or, if the poster lacks the loan permission, finalize() does.
     */
    public function prepareJournal(int $id, string $postingDate): int
    {
        $this->scope->authorize('loans.write_offs.view');
        $record = $this->query()->whereKey($id)->firstOrFail();
        abort_unless($record->status === 'approved', 422, 'Only an approved write-off can be journalised.');
        $loan = $this->scope->loans()->whereKey($record->loan_id)->firstOrFail();
        abort_unless(Decimal::eq($loan->principal_outstanding, $record->principal_amount), 422,
            'Outstanding principal changed since the request; reject it and request again.');
        return app(\App\Services\Accounting\DomainJournalService::class)->draft([
            'source_module' => 'loans', 'source_type' => 'loan_write_off', 'source_id' => (int) $record->id,
            'event' => 'loan.write_off', 'branch_id' => (int) $loan->branch_id, 'amount' => Decimal::fmt($record->principal_amount),
            'currency' => (string) $loan->currency_code, 'posting_date' => $postingDate,
            'description' => 'Write-off of loan ' . $loan->loan_number . ' principal (request #' . $record->id . ')',
            'product_type' => 'loan', 'product_id' => (int) $loan->loan_product_id, 'client_id' => (int) $loan->client_id,
            'loan_id' => (int) $loan->id, 'prefix' => 'WOF',
        ]);
    }

    /** Applies a write-off whose journal is posted (for a user holding the decide permission). */
    public function finalize(int $id): LoanWriteOff
    {
        $this->scope->authorize('loans.write_offs.decide');
        $this->scope->scoped(LoanWriteOff::class)->whereKey($id)->firstOrFail(); // another institution's (or an unknown) write-off is a 404, not a 422
        $journal = DB::table('acc_journal_entries')->where('tenant_id', $this->scope->tenantId())->where('source_module', 'loans')
            ->where('source_type', 'loan_write_off')->where('source_id', $id)->where('status', 'posted')->whereNull('reversed_by_id')
            ->orderByDesc('id')->first();
        abort_unless($journal, 422, 'The write-off journal has not been posted.');
        return $this->finalizePosted($id, (int) $journal->id);
    }

    /** Call only from a trusted accounting posting callback, not from a web form. */
    public function finalizePosted(int $id, int $journalId): LoanWriteOff
    {
        $this->scope->authorize('loans.write_offs.decide');
        return DB::transaction(function () use ($id, $journalId) {
            $record = $this->query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($record->status === 'posted' && (int) $record->journal_entry_id === $journalId) return $record;
            abort_unless($record->status === 'approved', 422, 'Write-off must first be approved.');
            $loan = $this->scope->loans()->whereKey($record->loan_id)->lockForUpdate()->firstOrFail();
            $journal = DB::table('acc_journal_entries')->where('tenant_id', $this->scope->tenantId())
                ->where('branch_id', $loan->branch_id)->where('currency_code', $loan->currency_code)
                ->where('id', $journalId)->where('status', 'posted')->whereNotNull('posted_at')
                ->where('source_module', 'loans')->where('source_type', 'loan_write_off')
                ->where('source_id', $record->id)->first();
            // The journal carries the principal only; the other components are memo balances (decision D-24).
            $total = Decimal::fmt($record->principal_amount);
            abort_unless($journal && $journal->reversed_by_id === null && Decimal::eq($journal->total_debit, $total)
                && Decimal::eq($journal->total_credit, $total), 422, 'A matching posted write-off journal is required.');
            abort_if(LoanWriteOff::query()->where('tenant_id', $this->scope->tenantId())
                ->where('journal_entry_id', $journalId)->where('id', '!=', $record->id)->exists(), 422, 'Journal already linked.');
            foreach (['principal', 'interest', 'fees', 'penalty'] as $component) {
                $balance = $component.'_outstanding';
                $field = $component.'_amount';
                abort_unless(Decimal::eq($loan->{$balance}, $record->{$field}), 422,
                    'Outstanding balance changed since the request; reassess the write-off.');
            }
            abort_if(DB::table('pay_transactions')->where('tenant_id', $this->scope->tenantId())->where('source_type', 'loan_repayment')
                ->whereIn('settlement_status', ['settled', 'journal_pending', 'journal_posted'])
                ->whereIn('source_id', DB::table('loan_repayments')->where('tenant_id', $this->scope->tenantId())->where('loan_id', $loan->id)->select('id'))
                ->exists(), 422, 'A confirmed receipt for this loan is still being posted; complete it, then reassess the write-off.');
            $before = $record->toArray();
            $record->update(['status' => 'posted', 'journal_entry_id' => $journalId, 'posted_at' => now()]);
            foreach (['principal', 'interest', 'fees', 'penalty'] as $component) {
                $loan->{$component.'_outstanding'} = '0.0000';
            }
            $loan->status = 'written_off';
            $loan->written_off_at = now();
            $loan->days_past_due = 0;
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            // Pending receipts can no longer be applied to a written-off loan; receipts go through recovery.
            DB::table('loan_repayments')->where('tenant_id', $this->scope->tenantId())->where('loan_id', $loan->id)
                ->where('status', 'pending')->update(['status' => 'cancelled', 'reversal_reason' => 'Loan written off before settlement', 'updated_at' => now()]);
            $this->scope->audit('loan.write_off.posted', 'loan_write_offs', $record->id, $before, $record->toArray());
            return $record;
        });
    }
}
