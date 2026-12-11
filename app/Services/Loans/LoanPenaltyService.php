<?php
namespace App\Services\Loans;

use App\Models\Loans\{LoanAccount, LoanPenalty, LoanSchedule};
use App\Support\Money\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Late-payment penalties from the loan product's rule, and waivers with an independent checker.
 *
 * Penalties are contractual receivables tracked on the schedule (penalty_due) and the loan
 * (penalty_outstanding). Like interest and fees they are recognised as income when received
 * (loan.repayment.penalty component of the receipt journal, decision D-24), so assessment and waiver post
 * no journal. Product rule: penalty_method 'fixed' charges penalty_rate once per late installment;
 * 'percentage' charges penalty_rate % of the installment's unpaid principal, interest and fees, once; an
 * installment is late when it is still unpaid grace_period_days after its due date. 'none' (and legacy
 * unrecognised methods) assess nothing.
 */
final class LoanPenaltyService
{
    public const METHODS = ['fixed', 'percentage'];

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

    /** Waiver requests of a penalty, newest first. */
    public function waivers(int $penaltyId)
    {
        return DB::table('loan_penalty_waivers')->where('tenant_id', $this->scope->tenantId())->where('penalty_id', $penaltyId)
            ->orderByDesc('id')->get();
    }

    /**
     * Assess the product's penalty on every installment of the loan that is late as of $asOf and has not been
     * penalised yet. Idempotent per installment (unique tenant/schedule/rule_code). Returns the new penalties.
     *
     * @return list<LoanPenalty>
     */
    public function assessDue(int $loanId, ?string $asOf = null): array
    {
        $this->scope->authorize('loans.penalties.assess');
        $date = $asOf ? CarbonImmutable::parse($asOf)->startOfDay() : CarbonImmutable::today();
        abort_if($date->greaterThan(CarbonImmutable::today()), 422, 'Penalties cannot be assessed for a future date.');
        return DB::transaction(function () use ($loanId, $date) {
            $loan = $this->scope->loans()->whereKey($loanId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($loan->status, LoanDelinquency::OPEN, true), 422, 'Loan is not assessable.');
            $product = DB::table('loan_products')->where('tenant_id', $this->scope->tenantId())->where('id', $loan->loan_product_id)->first();
            $method = strtolower((string) ($product->penalty_method ?? 'none'));
            if (!in_array($method, self::METHODS, true)) {
                throw ValidationException::withMessages(['loan_id' => 'The loan product has no supported penalty rule (method "' . $method . '").']);
            }
            $rate = (string) ($product->penalty_rate ?? '0');
            abort_unless(Decimal::isPositive($rate) && ($method === 'fixed' || Decimal::cmp($rate, '100') <= 0), 422,
                'The loan product penalty rate is invalid.');
            $cutoff = $date->subDays(max(0, (int) $product->grace_period_days))->toDateString();
            $scale = LoanTerms::scale((string) $loan->currency_code);
            $late = LoanSchedule::query()->where('tenant_id', $this->scope->tenantId())->where('loan_id', $loan->id)
                ->whereDate('due_date', '<', $cutoff)
                ->whereRaw('(principal_due + interest_due + fees_due) > (principal_paid + interest_paid + fees_paid) + 0.00005')
                ->orderBy('due_date')->lockForUpdate()->get();
            $created = [];
            foreach ($late as $schedule) {
                $rule = 'late_payment:S' . $schedule->id;
                if (LoanPenalty::query()->where('tenant_id', $this->scope->tenantId())->where('schedule_id', $schedule->id)->where('rule_code', $rule)->exists()) {
                    continue;
                }
                $base = Decimal::sub(Decimal::add($schedule->principal_due, $schedule->interest_due, $schedule->fees_due),
                    Decimal::add($schedule->principal_paid, $schedule->interest_paid, $schedule->fees_paid));
                $amount = $method === 'fixed' ? Decimal::fmt($rate)
                    : Decimal::fmt(Decimal::mul($base, $rate, 12)->dividedBy(100, $scale, \Brick\Math\RoundingMode::HalfUp));
                if (!Decimal::isPositive($amount)) {
                    continue;
                }
                $penalty = LoanPenalty::query()->create([
                    'tenant_id' => $this->scope->tenantId(), 'loan_id' => $loan->id, 'schedule_id' => $schedule->id,
                    'rule_code' => $rule, 'assessed_amount' => $amount, 'waived_amount' => '0.0000', 'paid_amount' => '0.0000',
                    'assessed_at' => now(), 'journal_entry_id' => null, 'status' => 'assessed',
                ]);
                $schedule->penalty_due = Decimal::fmt(Decimal::add($schedule->penalty_due, $amount));
                $schedule->save();
                $loan->penalty_outstanding = Decimal::fmt(Decimal::add($loan->penalty_outstanding, $amount));
                $this->scope->audit('loan.penalty.assessed', 'loan_penalties', $penalty->id, null,
                    $penalty->toArray() + ['method' => $method, 'rate' => $rate, 'as_of' => $date->toDateString()]);
                $created[] = $penalty;
            }
            LoanDelinquency::apply($loan);
            $loan->version = (int) $loan->version + 1;
            $loan->save();
            return $created;
        }, 3);
    }

    /** Maker: request a waiver of part or all of a penalty's unpaid amount. Changes no balance. */
    public function requestWaiver(int $penaltyId, string $amount, string $reason): int
    {
        $this->scope->authorize('loans.penalties.assess');
        $this->assertAmount($amount);
        abort_unless(mb_strlen(trim($reason)) >= 10, 422, 'Provide a waiver reason of at least ten characters.');
        return DB::transaction(function () use ($penaltyId, $amount, $reason) {
            $penalty = $this->query()->whereKey($penaltyId)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('loan_penalty_waivers')->where('tenant_id', $this->scope->tenantId())->where('penalty_id', $penalty->id)
                ->where('status', 'pending')->exists(), 422, 'A waiver request for this penalty is already pending.');
            $available = Decimal::sub($penalty->assessed_amount, $penalty->waived_amount, $penalty->paid_amount);
            abort_unless(Decimal::cmp($amount, $available) <= 0, 422, 'Waiver exceeds the unpaid penalty (' . Decimal::fmt($available) . ').');
            $id = DB::table('loan_penalty_waivers')->insertGetId([
                'tenant_id' => $this->scope->tenantId(), 'penalty_id' => $penalty->id, 'loan_id' => $penalty->loan_id,
                'amount' => Decimal::fmt($amount), 'reason' => trim($reason), 'status' => 'pending',
                'requested_by' => (int) auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->scope->audit('loan.penalty.waiver_requested', 'loan_penalty_waivers', $id, null,
                ['penalty_id' => $penalty->id, 'amount' => Decimal::fmt($amount), 'reason' => trim($reason)]);
            return (int) $id;
        }, 3);
    }

    /** Checker: approve or reject a pending waiver. The requester cannot decide it. */
    public function decideWaiver(int $waiverId, string $decision, ?string $note = null): object
    {
        $this->scope->authorize('loans.penalties.waive');
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422, 'Invalid decision.');
        return DB::transaction(function () use ($waiverId, $decision, $note) {
            $waiver = DB::table('loan_penalty_waivers')->where('tenant_id', $this->scope->tenantId())->where('id', $waiverId)->lockForUpdate()->first();
            abort_unless($waiver, 404);
            $loan = $this->scope->loans()->whereKey($waiver->loan_id)->lockForUpdate()->firstOrFail();
            $penalty = $this->query()->whereKey($waiver->penalty_id)->lockForUpdate()->firstOrFail();
            abort_unless($waiver->status === 'pending', 422, 'This waiver has already been decided.');
            abort_if((int) $waiver->requested_by === (int) auth()->id(), 403, 'The requester cannot decide their own waiver.');
            $amount = Decimal::fmt($waiver->amount);
            if ($decision === 'approved') {
                $available = Decimal::sub($penalty->assessed_amount, $penalty->waived_amount, $penalty->paid_amount);
                abort_unless(Decimal::cmp($amount, $available) <= 0, 422,
                    'The penalty was paid or waived since the request; only ' . Decimal::fmt($available) . ' is still waivable.');
                $before = $penalty->toArray();
                $penalty->waived_amount = Decimal::fmt(Decimal::add($penalty->waived_amount, $amount));
                $penalty->waived_by = auth()->id();
                $penalty->waiver_reason = $waiver->reason;
                $open = Decimal::sub($penalty->assessed_amount, $penalty->waived_amount, $penalty->paid_amount);
                $penalty->status = $open->isPositive() ? 'partially_waived' : 'settled';
                $penalty->save();
                $loan->penalty_outstanding = Decimal::fmt(Decimal::sub($loan->penalty_outstanding, $amount));
                abort_if(Decimal::of($loan->penalty_outstanding)->isNegative(), 422, 'Penalty balance does not reconcile.');
                if ($penalty->schedule_id) {
                    $schedule = LoanSchedule::query()->where('tenant_id', $this->scope->tenantId())
                        ->where('loan_id', $loan->id)->whereKey($penalty->schedule_id)->lockForUpdate()->firstOrFail();
                    $schedule->penalty_due = Decimal::fmt(Decimal::sub($schedule->penalty_due, $amount));
                    abort_if(Decimal::cmp($schedule->penalty_due, $schedule->penalty_paid) < 0, 422, 'Installment penalty does not reconcile.');
                    $remaining = Decimal::sub(Decimal::add($schedule->principal_due, $schedule->interest_due, $schedule->fees_due, $schedule->penalty_due),
                        Decimal::add($schedule->principal_paid, $schedule->interest_paid, $schedule->fees_paid, $schedule->penalty_paid));
                    if (!$remaining->isPositive()) {
                        $schedule->status = 'paid';
                        $schedule->paid_at ??= now();
                    }
                    $schedule->save();
                }
                LoanDelinquency::apply($loan);
                // A waiver of the last open amount settles the loan the same way a final receipt does.
                $allZero = collect(['principal', 'interest', 'fees', 'penalty'])->every(fn ($c) => Decimal::isZero($loan->{$c . '_outstanding'}));
                if ($allZero && in_array($loan->status, LoanDelinquency::OPEN, true)) {
                    $loan->status = 'closed';
                    $loan->closed_at = now();
                    $loan->days_past_due = 0;
                    $this->scope->audit('loan.account.closed', 'loan_accounts', $loan->id, ['status' => 'active'], ['status' => 'closed', 'closing_waiver_id' => $waiver->id]);
                }
                $loan->version = (int) $loan->version + 1;
                $loan->save();
                $this->scope->audit('loan.penalty.waived', 'loan_penalties', $penalty->id, $before, $penalty->toArray() + ['waiver_id' => $waiver->id]);
            }
            DB::table('loan_penalty_waivers')->where('id', $waiver->id)->update(['status' => $decision, 'decided_by' => (int) auth()->id(),
                'decided_at' => now(), 'decision_note' => $note, 'updated_at' => now()]);
            $this->scope->audit('loan.penalty.waiver_' . $decision, 'loan_penalty_waivers', $waiver->id, ['status' => 'pending'], ['status' => $decision]);
            return DB::table('loan_penalty_waivers')->where('id', $waiver->id)->first();
        }, 3);
    }

    private function assertAmount(string $amount): void
    {
        abort_unless(Decimal::isValid($amount) && Decimal::isPositive($amount), 422, 'Positive amount with up to four decimal places required.');
    }
}
