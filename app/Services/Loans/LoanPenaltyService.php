<?php
namespace App\Services\Loans;

use App\Models\Loans\{LoanPenalty, LoanSchedule};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Financial changes are trusted service-only operations, not browser endpoints. */
final class LoanPenaltyService
{
    public function __construct(private readonly LoanCollectionsAccess $scope) {}
    public function query(): Builder
    {
        $this->scope->authorize();
        return $this->scope->scoped(LoanPenalty::class);
    }
    public function find(int $id): LoanPenalty
    {
        return $this->query()->with(['loan.client', 'schedule', 'waivedBy', 'journalEntry'])->findOrFail($id);
    }

    /** Caller must have already posted a balanced penalty-assessment journal. */
    public function assessAfterPostedJournal(int $loanId, ?int $scheduleId, string $ruleCode, string $amount, int $journalId): LoanPenalty
    {
        $this->scope->authorize('loans.update');
        $this->assertAmount($amount);
        return DB::transaction(function () use ($loanId, $scheduleId, $ruleCode, $amount, $journalId) {
            $loan = $this->scope->loans()->whereKey($loanId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($loan->status, ['active', 'overdue', 'in_arrears'], true), 422, 'Loan is not assessable.');
            $schedule = null;
            if ($scheduleId !== null) {
                $schedule = LoanSchedule::query()->where('tenant_id', $this->scope->tenantId())
                    ->where('loan_id', $loan->id)->whereKey($scheduleId)->lockForUpdate()->firstOrFail();
            }
            $journal = DB::table('acc_journal_entries')->where('tenant_id', $this->scope->tenantId())
                ->where('branch_id', $loan->branch_id)->where('currency_code', $loan->currency_code)
                ->where('status', 'posted')->whereNotNull('posted_at')
                ->where('source_module', 'loans')->where('source_type', 'loan_penalty_assessment')
                ->where('source_id', $loan->id)->where('id', $journalId)->first();
            abort_unless($journal && abs((float) $journal->total_debit - (float) $amount) <= 0.00005
                && abs((float) $journal->total_credit - (float) $amount) <= 0.00005, 422, 'A matching posted penalty journal is required.');
            abort_if(LoanPenalty::query()->where('tenant_id', $this->scope->tenantId())
                ->where('journal_entry_id', $journalId)->exists(), 422, 'Journal has already been used for an assessment.');
            $penalty = LoanPenalty::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'loan_id' => $loan->id,
                'schedule_id' => $scheduleId, 'rule_code' => $ruleCode,
                'assessed_amount' => $amount, 'waived_amount' => '0.0000', 'paid_amount' => '0.0000',
                'assessed_at' => now(), 'journal_entry_id' => $journalId, 'status' => 'assessed',
            ]);
            $loan->penalty_outstanding = number_format((float) $loan->penalty_outstanding + (float) $amount, 4, '.', '');
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            if ($schedule) {
                $schedule->penalty_due = number_format((float) $schedule->penalty_due + (float) $amount, 4, '.', '');
                $schedule->save();
            }
            $this->scope->audit('loan.penalty.assessed', 'loan_penalties', $penalty->id, null, $penalty->toArray());
            return $penalty;
        });
    }

    /** Waiver journal must be posted externally. The audit log stores its ID. */
    public function waiveAfterPostedJournal(int $id, string $amount, string $reason, int $waiverJournalId): LoanPenalty
    {
        $this->scope->authorize('loans.update');
        $this->assertAmount($amount);
        abort_unless(trim($reason) !== '', 422, 'Waiver reason is required.');
        return DB::transaction(function () use ($id, $amount, $reason, $waiverJournalId) {
            $penalty = $this->query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $loan = $this->scope->loans()->whereKey($penalty->loan_id)->lockForUpdate()->firstOrFail();
            $journal = DB::table('acc_journal_entries')->where('tenant_id', $this->scope->tenantId())
                ->where('branch_id', $loan->branch_id)->where('status', 'posted')
                ->whereNotNull('posted_at')->where('currency_code', $loan->currency_code)
                ->where('source_module', 'loans')->where('source_type', 'loan_penalty_waiver')
                ->where('source_id', $penalty->id)->where('id', $waiverJournalId)->first();
            abort_unless($journal && abs((float) $journal->total_debit - (float) $amount) <= 0.00005
                && abs((float) $journal->total_credit - (float) $amount) <= 0.00005, 422, 'Matching posted waiver journal not found.');
            $already = DB::table('audit_logs')->where('tenant_id', $this->scope->tenantId())
                ->where('action', 'loan.penalty.waived')->whereJsonContains('after_values->waiver_journal_id', $waiverJournalId)->exists();
            abort_if($already, 422, 'Waiver journal already used.');
            $available = round((float) $penalty->assessed_amount - (float) $penalty->waived_amount - (float) $penalty->paid_amount, 4);
            abort_unless((float) $amount <= $available + 0.00005, 422, 'Waiver exceeds unpaid penalty.');
            $before = $penalty->toArray();
            $penalty->waived_amount = number_format((float) $penalty->waived_amount + (float) $amount, 4, '.', '');
            $penalty->waived_by = auth()->id();
            $penalty->waiver_reason = $reason;
            $penalty->status = ((float) $penalty->assessed_amount - (float) $penalty->waived_amount - (float) $penalty->paid_amount) <= 0.00005 ? 'settled' : 'partially_waived';
            $penalty->save();
            $loan->penalty_outstanding = number_format(max(0, (float) $loan->penalty_outstanding - (float) $amount), 4, '.', '');
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            if ($penalty->schedule_id) {
                $schedule = LoanSchedule::query()->where('tenant_id', $this->scope->tenantId())
                    ->where('loan_id', $loan->id)->whereKey($penalty->schedule_id)->lockForUpdate()->firstOrFail();
                $schedule->penalty_due = number_format(max((float) $schedule->penalty_paid, (float) $schedule->penalty_due - (float) $amount), 4, '.', '');
                $schedule->save();
            }
            $this->scope->audit('loan.penalty.waived', 'loan_penalties', $penalty->id, $before,
                array_merge($penalty->toArray(), ['waiver_journal_id' => $waiverJournalId]));
            return $penalty;
        });
    }

    private function assertAmount(string $amount): void
    {
        abort_unless(preg_match('/^\d{1,16}(?:\.\d{1,4})?$/', $amount) && (float) $amount > 0, 422, 'Positive amount with up to four decimal places required.');
    }
}
