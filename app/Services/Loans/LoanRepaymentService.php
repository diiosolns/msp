<?php

namespace App\Services\Loans;

use App\Models\Loans\{LoanAccount, LoanRepayment, LoanRepaymentAllocation, LoanSchedule};
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pending collection entry -> confirmed posting -> externally confirmed reversal.
 * No browser-supplied journal/payment reference is sufficient to claim settlement.
 */
class LoanRepaymentService
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanAccountService $accounts,
        private readonly RepaymentAllocator $allocator
    ) {}

    public function accessibleBranchIds(): array
    {
        return $this->accounts->accessibleBranchIds();
    }

    public function accessibleLoan(int $id, string $permission = 'loans.accounts.view'): LoanAccount
    {
        $this->access->manage($permission);
        return LoanAccount::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->accessibleBranchIds())->findOrFail($id);
    }

    public function accessibleRepayment(int $id): LoanRepayment
    {
        $this->access->manage('loans.repayments.view');
        return LoanRepayment::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->accessibleBranchIds())
            ->with(['loan.client', 'loan.branch', 'receivedBy', 'paymentTransaction', 'journalEntry',
                'loanRepaymentAllocations.schedule', 'reversedByRepayment'])
            ->findOrFail($id);
    }

    /** Records a pending instruction only. Does not update balances or schedules. */
    public function createPending(array $data): LoanRepayment
    {
        $this->access->manage('loans.repayments.create');
        $tenantId = $this->access->id();
        $loan = $this->accessibleLoan((int) $data['loan_id'], 'loans.repayments.create');
        if (!in_array($loan->status, ['active', 'overdue', 'in_arrears'], true)) {
            throw ValidationException::withMessages(['loan_id' => 'Loan is not currently repayable.']);
        }
        $amount = RepaymentAllocator::decimal(RepaymentAllocator::units((string) $data['amount']));
        if (RepaymentAllocator::units($amount) === 0) {
            throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
        }
        $key = $data['idempotency_key'] ?? (string) Str::uuid();
        return DB::transaction(function () use ($data, $loan, $tenantId, $amount, $key) {
            $existing = LoanRepayment::query()->where('tenant_id', $tenantId)
                ->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->loan_id !== (int) $loan->id ||
                    RepaymentAllocator::units((string) $existing->amount) !== RepaymentAllocator::units($amount)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key belongs to another repayment.']);
                }
                return $existing;
            }
            // Existing rule: a receipt may not exceed what is unpaid on the schedule (no overpayment or advance credit).
            // Pending receipts already entered for the loan count against the same balance.
            $locked = LoanAccount::query()->where('tenant_id', $tenantId)->whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $unpaid = 0;
            foreach (RepaymentAllocator::COMPONENTS as $c) {
                $unpaid += RepaymentAllocator::units(LoanDelinquency::unpaid($tenantId, (int) $locked->id, $c));
            }
            $pending = LoanRepayment::query()->where('tenant_id', $tenantId)->where('loan_id', $locked->id)
                ->where('status', 'pending')->pluck('amount')->sum(fn ($a) => RepaymentAllocator::units((string) $a));
            if (RepaymentAllocator::units($amount) + $pending > $unpaid) {
                throw ValidationException::withMessages(['amount' => 'The amount exceeds the unpaid scheduled balance of '
                    . RepaymentAllocator::decimal(max(0, $unpaid - $pending)) . ' (after pending receipts); overpayment is not accepted.']);
            }
            $repayment = LoanRepayment::query()->create([
                'tenant_id' => $tenantId, 'branch_id' => $loan->branch_id,
                'loan_id' => $loan->id, 'receipt_number' => 'TMP-' . Str::ulid(),
                'amount' => $amount, 'currency_code' => $loan->currency_code,
                'payment_method' => $data['payment_method'],
                'received_at' => now(), 'value_date' => $data['value_date'] ?? now()->toDateString(),
                'received_by' => auth()->id(), 'status' => 'pending',
                'idempotency_key' => $key,
            ]);
            $repayment->update(['receipt_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $repayment->tenant_id, 'loan_repayment')]);
            $this->access->record('loan.repayment.pending', 'loan_repayments', $repayment->id,
                null, ['loan_id' => $loan->id, 'amount' => $amount, 'status' => 'pending']);
            return $repayment->fresh();
        }, 3);
    }

    /**
     * Trusted integration entry point. Only call after external settlement AND journal posting.
     * The payment transaction must be completed; the journal must be posted and balanced.
     * The caller must independently authenticate the settlement source.
     */
    public function postConfirmed(int $repaymentId, int $paymentTransactionId, int $journalEntryId): LoanRepayment
    {
        $this->access->manage('loans.repayments.create');
        $tenantId = $this->access->id();
        return DB::transaction(function () use ($repaymentId, $paymentTransactionId, $journalEntryId, $tenantId) {
            // Lock loan first to serialize all postings and reversals for the same loan.
            $target = LoanRepayment::query()->where('tenant_id', $tenantId)
                ->whereIn('branch_id', $this->accessibleBranchIds())->findOrFail($repaymentId);
            $loan = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereKey($target->loan_id)->lockForUpdate()->firstOrFail();
            $repayment = LoanRepayment::query()->where('tenant_id', $tenantId)
                ->whereKey($repaymentId)->lockForUpdate()->firstOrFail();
            if ($repayment->status === 'posted' &&
                (int) $repayment->payment_transaction_id === $paymentTransactionId &&
                (int) $repayment->journal_entry_id === $journalEntryId) return $repayment;
            if ($repayment->status !== 'pending' || !in_array($loan->status, ['active', 'overdue', 'in_arrears'], true)) {
                throw ValidationException::withMessages(['status' => 'Repayment or loan is not eligible for posting.']);
            }
            $this->verifySettlement($repayment, $paymentTransactionId, $journalEntryId);
            if (LoanRepayment::query()->where('tenant_id', $tenantId)->where('status', 'posted')
                ->where('payment_transaction_id', $paymentTransactionId)->exists()) {
                throw ValidationException::withMessages(['payment_transaction_id' => 'This settlement is already used.']);
            }
            if (LoanRepayment::query()->where('tenant_id', $tenantId)->where('status', 'posted')
                ->where('journal_entry_id', $journalEntryId)->exists()) {
                throw ValidationException::withMessages(['journal_entry_id' => 'This journal is already used.']);
            }
            $result = $this->allocator->allocate($loan, (string) $repayment->amount);
            if (RepaymentAllocator::units($result['unallocated']) > 0) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds unpaid scheduled amounts; reconcile the schedule before posting.']);
            }
            // The journal's income and principal split must be exactly the allocation applied now (GL = schedule).
            $journal = DB::table('acc_journal_entries')->where('tenant_id', $tenantId)->where('id', $journalEntryId)->first();
            $expected = [];
            foreach (\App\Services\Settlement\SettlementSources::repaymentComponents($result['allocations']) as $c) {
                $expected[$c['event']] = $c['amount'];
            }
            $booked = \App\Services\Accounting\DomainJournalService::composition($journal)
                ? \App\Services\Accounting\DomainJournalService::componentAmounts($journal)
                : ['loan.repayment' => RepaymentAllocator::decimal(RepaymentAllocator::units((string) $journal->total_debit))];
            ksort($expected);
            ksort($booked);
            if ($expected !== $booked) {
                throw ValidationException::withMessages(['journal_entry_id' => 'The journal splits the receipt differently from the schedule allocation ('
                    . json_encode($booked) . ' booked, ' . json_encode($expected) . ' due); reverse the journal and journalise the receipt again.']);
            }
            $scheduleIds = collect($result['allocations'])->pluck('schedule_id')->unique()->all();
            $schedules = LoanSchedule::query()->where('tenant_id', $tenantId)->where('loan_id', $loan->id)
                ->whereIn('id', $scheduleIds)->lockForUpdate()->get()->keyBy('id');
            $componentTotals = array_fill_keys(RepaymentAllocator::COMPONENTS, 0);
            foreach ($result['allocations'] as $item) {
                $schedule = $schedules->get($item['schedule_id']);
                abort_unless($schedule, 422, 'Repayment allocation references a missing schedule.');
                LoanRepaymentAllocation::query()->create([
                    'tenant_id' => $tenantId, 'repayment_id' => $repayment->id,
                    'schedule_id' => $schedule->id, 'component' => $item['component'],
                    'amount' => $item['amount'], 'allocation_order' => $item['allocation_order'],
                ]);
                $field = $item['component'] . '_paid';
                $schedule->{$field} = RepaymentAllocator::decimal(
                    RepaymentAllocator::units((string) $schedule->{$field}) + RepaymentAllocator::units($item['amount'])
                );
                $componentTotals[$item['component']] += RepaymentAllocator::units($item['amount']);
                if ($item['component'] === 'penalty') {
                    LoanDelinquency::applyPenaltyPayment($tenantId, (int) $loan->id, (int) $schedule->id, RepaymentAllocator::units($item['amount']));
                }
            }
            foreach ($schedules as $schedule) {
                $remaining = $this->scheduleRemaining($schedule);
                $paid = collect(RepaymentAllocator::COMPONENTS)->sum(
                    fn ($c) => RepaymentAllocator::units((string) $schedule->{$c . '_paid'})
                );
                $schedule->status = $remaining === 0 ? 'paid' : ($paid > 0 ? 'partial' : 'pending');
                $schedule->paid_at = $remaining === 0 ? now() : null;
                $schedule->save();
            }
            foreach ($componentTotals as $component => $amountUnits) {
                $field = $component . '_outstanding';
                $current = RepaymentAllocator::units((string) ($loan->{$field} ?? '0'));
                if ($amountUnits > $current) {
                    throw ValidationException::withMessages(['loan_id' => "{$component} balance does not reconcile with schedule."]);
                }
                $loan->{$field} = RepaymentAllocator::decimal($current - $amountUnits);
            }
            $loan->total_paid = RepaymentAllocator::decimal(
                RepaymentAllocator::units((string) ($loan->total_paid ?? '0')) + RepaymentAllocator::units((string) $repayment->amount)
            );
            $allZero = collect(RepaymentAllocator::COMPONENTS)->every(
                fn ($c) => RepaymentAllocator::units((string) $loan->{$c . '_outstanding'}) === 0
            );
            if ($allZero) {
                // Closure happens here exactly once: the loan row is locked and a closed loan refuses further postings.
                $loan->status = 'closed'; $loan->closed_at = now(); $loan->days_past_due = 0;
            } else {
                LoanDelinquency::apply($loan);
            }
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            if ($allZero) {
                $this->access->record('loan.account.closed', 'loan_accounts', $loan->id, ['status' => 'active'],
                    ['status' => 'closed', 'closing_repayment_id' => $repayment->id]);
            }
            $repayment->update([
                'status' => 'posted', 'payment_transaction_id' => $paymentTransactionId,
                'journal_entry_id' => $journalEntryId,
            ]);
            $this->access->record('loan.repayment.posted', 'loan_repayments', $repayment->id,
                ['status' => 'pending'], ['status' => 'posted', 'loan_id' => $loan->id]);
            return $repayment->fresh('loanRepaymentAllocations');
        }, 3);
    }

    /**
     * Trusted-only reversal. A compensating journal must already be posted and linked
     * as the original journal's reversed_by_id. Reverse latest posted receipt only.
     * Called by the journal posting hook (LoanJournalHooks) when the checker posts the reversal journal, or by the
     * repayment reverse action when the poster could not apply it. Retry-safe: balances are restored once.
     */
    public function reverseConfirmed(int $repaymentId, int $reversalJournalId, string $reason): LoanRepayment
    {
        $this->access->manage('loans.repayments.reverse');
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['reason' => 'A reversal reason of at least 10 characters is required.']);
        }
        $tenantId = $this->access->id();
        return DB::transaction(function () use ($repaymentId, $reversalJournalId, $reason, $tenantId) {
            $candidate = LoanRepayment::query()->where('tenant_id', $tenantId)
                ->whereIn('branch_id', $this->accessibleBranchIds())->findOrFail($repaymentId);
            $loan = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereKey($candidate->loan_id)->lockForUpdate()->firstOrFail();
            $original = LoanRepayment::query()->where('tenant_id', $tenantId)
                ->whereKey($repaymentId)->lockForUpdate()->firstOrFail();
            if ($original->status === 'reversed' && $original->reversed_by_repayment_id !== null) {
                $done = LoanRepayment::query()->where('tenant_id', $tenantId)->whereKey($original->reversed_by_repayment_id)->first();
                if ($done && (int) $done->journal_entry_id === $reversalJournalId) {
                    return $done->fresh('loanRepaymentAllocations'); // Retry: balances already restored once.
                }
            }
            if ($original->status !== 'posted' || $original->reversed_by_repayment_id !== null) {
                throw ValidationException::withMessages(['status' => 'Only an unreversed posted repayment can be reversed.']);
            }
            if (LoanRepayment::query()->where('tenant_id', $tenantId)->where('loan_id', $loan->id)
                ->where('status', 'posted')->where('id', '>', $original->id)->exists()) {
                throw ValidationException::withMessages(['status' => 'Reverse newer repayments first to preserve allocation integrity.']);
            }
            $originalJournal = DB::table('acc_journal_entries')->where('tenant_id', $tenantId)
                ->where('id', $original->journal_entry_id)->lockForUpdate()->first();
            $reversalJournal = DB::table('acc_journal_entries')->where('tenant_id', $tenantId)
                ->where('id', $reversalJournalId)->where('branch_id', $loan->branch_id)->lockForUpdate()->first();
            if (!$originalJournal || !$reversalJournal || $reversalJournal->status !== 'posted'
                || (int) $originalJournal->reversed_by_id !== $reversalJournalId
                || $reversalJournal->currency_code !== $loan->currency_code
                || RepaymentAllocator::units((string) $reversalJournal->total_debit) !== RepaymentAllocator::units((string) $reversalJournal->total_credit)) {
                throw ValidationException::withMessages(['journal_entry_id' => 'A posted, linked and balanced reversal journal is required.']);
            }
            $reverse = LoanRepayment::query()->create([
                'tenant_id' => $tenantId, 'branch_id' => $loan->branch_id,
                'loan_id' => $loan->id, 'receipt_number' => 'TMP-' . Str::ulid(),
                'amount' => RepaymentAllocator::decimal(-RepaymentAllocator::units((string) $original->amount)),
                'currency_code' => $original->currency_code,
                'payment_method' => $original->payment_method, 'journal_entry_id' => $reversalJournalId,
                'received_at' => now(), 'value_date' => now()->toDateString(),
                'received_by' => auth()->id(), 'status' => 'reversal',
                'reversal_reason' => $reason, 'idempotency_key' => (string) Str::uuid(),
            ]);
            $reverse->update(['receipt_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $reverse->tenant_id, 'loan_repayment')]);
            $allocations = $original->loanRepaymentAllocations()->where('tenant_id', $tenantId)
                ->orderBy('allocation_order')->get();
            foreach ($allocations as $allocation) {
                $schedule = LoanSchedule::query()->where('tenant_id', $tenantId)
                    ->where('loan_id', $loan->id)->whereKey($allocation->schedule_id)->lockForUpdate()->firstOrFail();
                $field = $allocation->component . '_paid';
                $units = RepaymentAllocator::units((string) $allocation->amount);
                $current = RepaymentAllocator::units((string) $schedule->{$field});
                if ($current < $units) throw ValidationException::withMessages(['status' => 'Schedule cannot be reversed safely.']);
                $schedule->{$field} = RepaymentAllocator::decimal($current - $units);
                $remaining = $this->scheduleRemaining($schedule);
                $paid = collect(RepaymentAllocator::COMPONENTS)->sum(
                    fn ($c) => RepaymentAllocator::units((string) $schedule->{$c . '_paid'})
                );
                $schedule->status = $remaining === 0 ? 'paid' : ($paid > 0 ? 'partial' : 'pending');
                $schedule->paid_at = $remaining === 0 ? $schedule->paid_at : null;
                $schedule->save();
                if ($allocation->component === 'penalty') {
                    LoanDelinquency::applyPenaltyPayment($tenantId, (int) $loan->id, (int) $schedule->id, -$units);
                }
                LoanRepaymentAllocation::query()->create([
                    'tenant_id' => $tenantId, 'repayment_id' => $reverse->id,
                    'schedule_id' => $schedule->id, 'component' => $allocation->component,
                    'amount' => RepaymentAllocator::decimal(-$units),
                    'allocation_order' => $allocation->allocation_order,
                ]);
                $balance = $allocation->component . '_outstanding';
                $loan->{$balance} = RepaymentAllocator::decimal(
                    RepaymentAllocator::units((string) $loan->{$balance}) + $units
                );
            }
            $paidTotal = RepaymentAllocator::units((string) $loan->total_paid);
            $originalAmount = RepaymentAllocator::units((string) $original->amount);
            if ($paidTotal < $originalAmount) throw ValidationException::withMessages(['status' => 'Loan totals cannot be reversed safely.']);
            $loan->total_paid = RepaymentAllocator::decimal($paidTotal - $originalAmount);
            $reopened = $loan->status === 'closed';
            if ($reopened) { $loan->status = 'active'; $loan->closed_at = null; }
            LoanDelinquency::apply($loan);
            if ($reopened) {
                $this->access->record('loan.account.reopened', 'loan_accounts', $loan->id, ['status' => 'closed'],
                    ['status' => $loan->status, 'reversed_repayment_id' => $original->id]);
            }
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            $original->update(['status' => 'reversed', 'reversed_by_repayment_id' => $reverse->id,
                'reversal_reason' => $reason]);
            $this->access->record('loan.repayment.reversed', 'loan_repayments', $original->id,
                ['status' => 'posted'], ['status' => 'reversed', 'reversal_id' => $reverse->id]);
            return $reverse->fresh('loanRepaymentAllocations');
        }, 3);
    }

    private function scheduleRemaining(LoanSchedule $schedule): int
    {
        $remaining = 0;
        foreach (RepaymentAllocator::COMPONENTS as $component) {
            $remaining += RepaymentAllocator::units((string) $schedule->{$component . '_due'})
                - RepaymentAllocator::units((string) $schedule->{$component . '_paid'});
        }
        if ($remaining < 0) throw ValidationException::withMessages(['schedule' => 'Schedule components are overpaid.']);
        return $remaining;
    }

    private function verifySettlement(LoanRepayment $repayment, int $transactionId, int $journalId): void
    {
        $tenantId = $this->access->id();
        $transaction = DB::table('pay_transactions')->where('tenant_id', $tenantId)
            ->where('branch_id', $repayment->branch_id)->where('id', $transactionId)
            ->lockForUpdate()->first();
        if (!$transaction || $transaction->status !== 'completed' || !$transaction->completed_at
            || $transaction->direction !== 'inbound'
            || $transaction->source_type !== 'loan_repayment' || (int) $transaction->source_id !== (int) $repayment->id
            || $transaction->currency_code !== $repayment->currency_code
            || RepaymentAllocator::units((string) $transaction->amount) !== RepaymentAllocator::units((string) $repayment->amount)) {
            throw ValidationException::withMessages(['payment_transaction_id' => 'A completed inbound payment for this repayment, of the exact amount and currency, is required.']);
        }
        if ($transaction->client_id !== null && (int) $transaction->client_id !== (int) $repayment->loan->client_id) {
            throw ValidationException::withMessages(['payment_transaction_id' => 'Payment client does not match the loan.']);
        }
        $journal = DB::table('acc_journal_entries')->where('tenant_id', $tenantId)
            ->where('branch_id', $repayment->branch_id)->where('id', $journalId)
            ->lockForUpdate()->first();
        if (!$journal || $journal->status !== 'posted' || !$journal->posted_at
            || $journal->reversed_by_id !== null
            || $journal->source_type !== 'loan_repayment' || (int) $journal->source_id !== (int) $repayment->id
            || $journal->currency_code !== $repayment->currency_code
            || RepaymentAllocator::units((string) $journal->total_debit) !== RepaymentAllocator::units((string) $journal->total_credit)
            || RepaymentAllocator::units((string) $journal->total_debit) !== RepaymentAllocator::units((string) $repayment->amount)) {
            throw ValidationException::withMessages(['journal_entry_id' => 'A posted, balanced journal of the exact amount and currency is required.']);
        }
    }
}
