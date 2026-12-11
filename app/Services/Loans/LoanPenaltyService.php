<?php
namespace App\Services\Loans;

use App\Models\Loans\{LoanPenalty, LoanSchedule};
use App\Support\Money\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Financial changes are trusted service-only operations, not browser endpoints. */
final class LoanPenaltyService
{
    public function __construct(private readonly LoanCollectionsAccess $scope) {}
    public function query(): Builder
    {
        $this->scope->authorize('loans.penalties.view');
        return $this->scope->scoped(LoanPenalty::class);
    }
    public function find(int $id): LoanPenalty
    {
        return $this->query()->with(['loan.client', 'schedule', 'waivedBy', 'journalEntry'])->findOrFail($id);
    }

    /** Caller must have already posted a balanced penalty-assessment journal. */
    public function assessAfterPostedJournal(int $loanId, ?int $scheduleId, string $ruleCode, string $amount, int $journalId): LoanPenalty
    {
        $this->scope->authorize('loans.collections.manage');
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
            abort_unless($journal && Decimal::eq($journal->total_debit, $amount)
                && Decimal::eq($journal->total_credit, $amount), 422, 'A matching posted penalty journal is required.');
            abort_if(LoanPenalty::query()->where('tenant_id', $this->scope->tenantId())
                ->where('journal_entry_id', $journalId)->exists(), 422, 'Journal has already been used for an assessment.');
            $penalty = LoanPenalty::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'loan_id' => $loan->id,
                'schedule_id' => $scheduleId, 'rule_code' => $ruleCode,
                'assessed_amount' => $amount, 'waived_amount' => '0.0000', 'paid_amount' => '0.0000',
                'assessed_at' => now(), 'journal_entry_id' => $journalId, 'status' => 'assessed',
            ]);
            $loan->penalty_outstanding = Decimal::fmt(Decimal::add($loan->penalty_outstanding, $amount));
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            if ($schedule) {
                $schedule->penalty_due = Decimal::fmt(Decimal::add($schedule->penalty_due, $amount));
                $schedule->save();
            }
            $this->scope->audit('loan.penalty.assessed', 'loan_penalties', $penalty->id, null, $penalty->toArray());
            return $penalty;
        });
    }

    /** Waiver journal must be posted externally. The audit log stores its ID. */
    public function waiveAfterPostedJournal(int $id, string $amount, string $reason, int $waiverJournalId): LoanPenalty
    {
        $this->scope->authorize('loans.collections.manage');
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
            abort_unless($journal && Decimal::eq($journal->total_debit, $amount)
                && Decimal::eq($journal->total_credit, $amount), 422, 'Matching posted waiver journal not found.');
            $already = DB::table('audit_logs')->where('tenant_id', $this->scope->tenantId())
                ->where('action', 'loan.penalty.waived')->whereJsonContains('after_values->waiver_journal_id', $waiverJournalId)->exists();
            abort_if($already, 422, 'Waiver journal already used.');
            $available = Decimal::sub($penalty->assessed_amount, $penalty->waived_amount, $penalty->paid_amount);
            abort_unless(Decimal::cmp($amount, $available) <= 0, 422, 'Waiver exceeds unpaid penalty.');
            $before = $penalty->toArray();
            $penalty->waived_amount = Decimal::fmt(Decimal::add($penalty->waived_amount, $amount));
            $penalty->waived_by = auth()->id();
            $penalty->waiver_reason = $reason;
            $penalty->status = Decimal::sub($penalty->assessed_amount, $penalty->waived_amount, $penalty->paid_amount)->isPositive() ? 'partially_waived' : 'settled';
            $penalty->save();
            $loan->penalty_outstanding = Decimal::fmt(Decimal::max('0', Decimal::sub($loan->penalty_outstanding, $amount)));
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            if ($penalty->schedule_id) {
                $schedule = LoanSchedule::query()->where('tenant_id', $this->scope->tenantId())
                    ->where('loan_id', $loan->id)->whereKey($penalty->schedule_id)->lockForUpdate()->firstOrFail();
                $schedule->penalty_due = Decimal::fmt(Decimal::max($schedule->penalty_paid, Decimal::sub($schedule->penalty_due, $amount)));
                $schedule->save();
            }
            $this->scope->audit('loan.penalty.waived', 'loan_penalties', $penalty->id, $before,
                array_merge($penalty->toArray(), ['waiver_journal_id' => $waiverJournalId]));
            return $penalty;
        });
    }

    private function assertAmount(string $amount): void
    {
        abort_unless(Decimal::isValid($amount) && Decimal::isPositive($amount), 422, 'Positive amount with up to four decimal places required.');
    }
}
