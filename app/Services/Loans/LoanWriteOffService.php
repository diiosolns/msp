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
            $total = Decimal::add(...array_map(fn ($c) => $record->{$c.'_amount'}, ['principal','interest','fees','penalty']));
            abort_unless($journal && Decimal::eq($journal->total_debit, $total)
                && Decimal::eq($journal->total_credit, $total), 422, 'A matching posted write-off journal is required.');
            abort_if(LoanWriteOff::query()->where('tenant_id', $this->scope->tenantId())
                ->where('journal_entry_id', $journalId)->where('id', '!=', $record->id)->exists(), 422, 'Journal already linked.');
            foreach (['principal', 'interest', 'fees', 'penalty'] as $component) {
                $balance = $component.'_outstanding';
                $field = $component.'_amount';
                abort_unless(Decimal::eq($loan->{$balance}, $record->{$field}), 422,
                    'Outstanding balance changed since the request; reassess the write-off.');
            }
            $before = $record->toArray();
            $record->update(['status' => 'posted', 'journal_entry_id' => $journalId, 'posted_at' => now()]);
            foreach (['principal', 'interest', 'fees', 'penalty'] as $component) {
                $loan->{$component.'_outstanding'} = '0.0000';
            }
            $loan->status = 'written_off';
            $loan->written_off_at = now();
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            $this->scope->audit('loan.write_off.posted', 'loan_write_offs', $record->id, $before, $record->toArray());
            return $record;
        });
    }
}
