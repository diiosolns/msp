<?php
namespace App\Services\Loans;

use App\Models\Loans\{LoanRecovery, LoanWriteOff};
use App\Support\Money\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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

    /** Trusted settlement callback only: a confirmed receipt AND a posted journal. */
    public function recordConfirmed(int $writeOffId, string $amount, int $paymentId, int $journalId): LoanRecovery
    {
        $this->scope->authorize('loans.recoveries.create');
        abort_unless(Decimal::isValid($amount) && Decimal::isPositive($amount), 422);
        return DB::transaction(function () use ($writeOffId, $amount, $paymentId, $journalId) {
            $writeOff = LoanWriteOff::query()->where('tenant_id', $this->scope->tenantId())
                ->whereKey($writeOffId)->lockForUpdate()->firstOrFail();
            abort_unless($writeOff->status === 'posted', 422, 'Recovery requires a posted write-off.');
            $loan = $this->scope->loans()->whereKey($writeOff->loan_id)->lockForUpdate()->firstOrFail();
            $existing = LoanRecovery::query()->where('tenant_id', $this->scope->tenantId())
                ->where('payment_transaction_id', $paymentId)->first();
            if ($existing) {
                abort_unless((int) $existing->write_off_id === $writeOffId && Decimal::eq($existing->amount, $amount), 422,
                    'Payment is already linked to another recovery.');
                return $existing;
            }
            $payment = DB::table('pay_transactions')->where('tenant_id', $this->scope->tenantId())
                ->where('branch_id', $loan->branch_id)->where('currency_code', $loan->currency_code)
                ->where('id', $paymentId)->where('status', 'completed')->whereNotNull('completed_at')
                ->where('purpose', 'loan_recovery')->where('source_type', 'loan_write_off')
                ->where('source_id', $writeOff->id)->first();
            abort_unless($payment && Decimal::eq($payment->amount, $amount), 422,
                'A confirmed payment of the matching amount is required.');
            $journal = DB::table('acc_journal_entries')->where('tenant_id', $this->scope->tenantId())
                ->where('branch_id', $loan->branch_id)->where('currency_code', $loan->currency_code)
                ->where('id', $journalId)->where('status', 'posted')->whereNotNull('posted_at')
                ->where('source_module', 'loans')->where('source_type', 'loan_recovery')
                ->where('source_id', $writeOff->id)->first();
            abort_unless($journal && Decimal::eq($journal->total_debit, $amount)
                && Decimal::eq($journal->total_credit, $amount), 422, 'Matching posted recovery journal required.');
            abort_if(LoanRecovery::query()->where('tenant_id', $this->scope->tenantId())
                ->where('journal_entry_id', $journalId)->exists(), 422, 'Journal already used.');
            $totalWrittenOff = Decimal::add(...array_map(fn ($c) => $writeOff->{$c.'_amount'}, ['principal', 'interest', 'fees', 'penalty']));
            // SUM() of a DECIMAL column is an exact decimal string; never cast it to float.
            $already = (string) (LoanRecovery::query()->where('tenant_id', $this->scope->tenantId())
                ->where('write_off_id', $writeOffId)->sum('amount') ?? '0');
            abort_unless(Decimal::cmp(Decimal::add($already, $amount), $totalWrittenOff) <= 0, 422, 'Recovery exceeds written-off balance.');
            $record = LoanRecovery::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'loan_id' => $loan->id,
                'write_off_id' => $writeOff->id, 'amount' => $amount, 'recovered_at' => $payment->completed_at,
                'payment_transaction_id' => $paymentId, 'journal_entry_id' => $journalId,
            ]);
            $this->scope->audit('loan.recovery.recorded', 'loan_recoveries', $record->id, null, $record->toArray());
            return $record;
        });
    }
}
