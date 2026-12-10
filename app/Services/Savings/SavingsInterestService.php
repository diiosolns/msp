<?php
namespace App\Services\Savings;

use App\Models\Savings\{SavingsInterestAccrual, SavingsTransaction};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Records calculated accruals. Actual interest calculation and GL posting are external. */
final class SavingsInterestService
{
    public function __construct(private readonly SavingsAccess $scope) {}
    public function recordCalculated(int $accountId, string $date, string $openingBalance, string $amount, string $annualRate): SavingsInterestAccrual
    {
        $this->scope->authorize('savings.interest.manage');
        $units = SavingsMoney::units($amount);
        abort_unless($units >= 0, 422);
        return DB::transaction(function () use ($accountId, $date, $openingBalance, $amount, $annualRate, $units) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($accountId);
            abort_unless($account->status === 'active', 422);
            abort_unless(!SavingsInterestAccrual::query()->where('tenant_id', $this->scope->tenantId())
                ->where('savings_account_id', $account->id)->where('accrual_date', $date)->exists(), 422,
                'Accrual already exists for this date.');
            $accrual = SavingsInterestAccrual::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'savings_account_id' => $account->id,
                'accrual_date' => $date, 'opening_balance' => $openingBalance,
                'interest_amount' => SavingsMoney::format($units), 'annual_rate' => $annualRate,
                'posted' => false, 'journal_entry_id' => null,
            ]);
            $current = SavingsMoney::units((string) $account->accrued_interest);
            $account->update(['accrued_interest' => SavingsMoney::format($current + $units)]);
            $this->scope->audit('savings.interest.accrued', 'savings_interest_accruals', $accrual->id);
            return $accrual;
        }, 3);
    }
    /** Trusted accounting integration only. Must verify the journal was posted, balanced, and not reused. */
    public function postConfirmed(int $id, int $journalId): SavingsInterestAccrual
    {
        $this->scope->authorize('savings.interest.post');
        throw ValidationException::withMessages(['journal' => 'Connect and verify the posted accounting journal before enabling interest capitalization.']);
    }
}
