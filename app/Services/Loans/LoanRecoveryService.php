<?php
namespace App\Services\Loans;

use App\Models\Loans\{LoanRecovery, LoanWriteOff};
use App\Support\Money\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Recoveries on written-off loans: pending record -> trusted settlement (source loan_recovery, journal
 * loan.recovery: Dr channel / Cr recoveries income) -> posted. The loan stays written off; recoveries never
 * revive balances. Total recoveries (posted and pending) may not exceed the amount written off.
 * Legacy rows (status NULL) are shown as they are.
 */
final class LoanRecoveryService
{
    public function __construct(private readonly LoanCollectionsAccess $scope) {}

    public function query(): Builder
    {
        $this->scope->authorize('loans.recoveries.view');
        return $this->scope->scoped(LoanRecovery::class);
    }

    public function find(int $id): LoanRecovery
    {
        return $this->query()->with(['loan.client', 'writeOff', 'paymentTransaction', 'journalEntry'])->findOrFail($id);
    }

    /** Posted write-offs the user may record recoveries on, with what is still recoverable. */
    public function recoverable()
    {
        $this->scope->authorize('loans.recoveries.create');
        return LoanWriteOff::query()->where('tenant_id', $this->scope->tenantId())->where('status', 'posted')
            ->whereHas('loan', fn (Builder $q) => $q->whereIn('branch_id', $this->scope->branchIds()))
            ->with('loan.client')->orderByDesc('id')->limit(500)->get()
            ->map(fn ($w) => [$w, $this->remaining($w)])->filter(fn ($p) => Decimal::isPositive($p[1]))->values();
    }

    public function remaining(LoanWriteOff $writeOff): string
    {
        $total = Decimal::add(...array_map(fn ($c) => $writeOff->{$c . '_amount'}, ['principal', 'interest', 'fees', 'penalty']));
        // SUM() of a DECIMAL column is an exact decimal string; never cast it to float.
        $used = (string) (LoanRecovery::query()->where('tenant_id', $this->scope->tenantId())->where('write_off_id', $writeOff->id)
            ->where(fn ($q) => $q->whereIn('status', ['pending', 'posted'])->orWhereNull('status'))->sum('amount') ?: '0');
        return Decimal::fmt(Decimal::sub($total, $used));
    }

    /** Records an expected recovery receipt; settlement and journal follow through the payments workflow. */
    public function request(int $writeOffId, string $amount): LoanRecovery
    {
        $this->scope->authorize('loans.recoveries.create');
        if (!Decimal::isValid($amount) || !Decimal::isPositive($amount)) {
            throw ValidationException::withMessages(['amount' => 'A positive amount with up to four decimals is required.']);
        }
        return DB::transaction(function () use ($writeOffId, $amount) {
            $writeOff = LoanWriteOff::query()->where('tenant_id', $this->scope->tenantId())->whereKey($writeOffId)->lockForUpdate()->firstOrFail();
            $loan = $this->scope->loans()->whereKey($writeOff->loan_id)->firstOrFail();
            abort_unless($writeOff->status === 'posted' && $loan->status === 'written_off', 422, 'Recovery requires a posted write-off.');
            $left = $this->remaining($writeOff);
            if (Decimal::cmp($amount, $left) > 0) {
                throw ValidationException::withMessages(['amount' => "Recovery exceeds the written-off balance still recoverable ({$left})."]);
            }
            $record = LoanRecovery::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'loan_id' => $loan->id, 'write_off_id' => $writeOff->id,
                'branch_id' => $loan->branch_id, 'currency_code' => $loan->currency_code,
                'amount' => Decimal::fmt($amount), 'recovered_at' => now(), 'status' => 'pending', 'requested_by' => auth()->id(),
            ]);
            $this->scope->audit('loan.recovery.requested', 'loan_recoveries', $record->id, null, $record->toArray());
            return $record;
        }, 3);
    }

    /** Trusted settlement entry point (SettlementSources::finalize): confirmed receipt AND posted journal. */
    public function postConfirmed(int $recoveryId, int $paymentId, int $journalId): LoanRecovery
    {
        $this->scope->authorize('loans.recoveries.create');
        return DB::transaction(function () use ($recoveryId, $paymentId, $journalId) {
            $record = $this->query()->whereKey($recoveryId)->lockForUpdate()->firstOrFail();
            if ($record->status === 'posted' && (int) $record->payment_transaction_id === $paymentId && (int) $record->journal_entry_id === $journalId) {
                return $record; // Retry.
            }
            abort_unless($record->status === 'pending', 422, 'Recovery is not awaiting settlement.');
            $writeOff = LoanWriteOff::query()->where('tenant_id', $this->scope->tenantId())->whereKey($record->write_off_id)->lockForUpdate()->firstOrFail();
            abort_unless($writeOff->status === 'posted', 422, 'Recovery requires a posted write-off.');
            $facts = app(\App\Services\Settlement\SettlementSources::class)->facts('loan_recovery', $record->id);
            app(\App\Services\Settlement\SettlementSources::class)->assertEvidence($facts, $paymentId, $journalId);
            abort_if(LoanRecovery::query()->where('tenant_id', $this->scope->tenantId())->where('id', '<>', $record->id)
                ->where(fn ($q) => $q->where('payment_transaction_id', $paymentId)->orWhere('journal_entry_id', $journalId))->exists(),
                422, 'Settlement evidence is already linked to another recovery.');
            $completed = DB::table('pay_transactions')->where('id', $paymentId)->value('completed_at');
            $before = $record->toArray();
            $record->update(['status' => 'posted', 'payment_transaction_id' => $paymentId, 'journal_entry_id' => $journalId,
                'recovered_at' => $completed ?? now()]);
            $this->scope->audit('loan.recovery.recorded', 'loan_recoveries', $record->id, $before, $record->toArray());
            return $record;
        }, 3);
    }
}
