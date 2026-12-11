<?php
namespace App\Services\Savings;

use App\Models\Savings\SavingsHold;
use Illuminate\Support\Facades\DB;

final class SavingsHoldService
{
    public function __construct(private readonly SavingsAccess $scope) {}
    public function place(int $accountId, array $data): SavingsHold
    {
        $this->scope->authorize('savings.holds.create');
        $amount = SavingsMoney::units((string) $data['amount']);
        abort_unless($amount > 0, 422);
        return DB::transaction(function () use ($accountId, $data, $amount) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($accountId);
            abort_unless($account->status === 'active', 422);
            $available = SavingsMoney::units((string) $account->available_balance);
            abort_unless($amount <= $available, 422, 'Insufficient available funds.');
            $hold = SavingsHold::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'savings_account_id' => $account->id,
                'reason' => $data['reason'], 'amount' => SavingsMoney::format($amount),
                'placed_by' => auth()->id(), 'placed_at' => now(), 'status' => 'active',
                'released_by' => null, 'released_at' => null,
            ]);
            $account->update(['available_balance' => SavingsMoney::format($available - $amount)]);
            $this->scope->audit('savings.hold.placed', 'savings_holds', $hold->id, null, $hold->toArray());
            return $hold;
        }, 3);
    }
    public function release(int $id): SavingsHold
    {
        $this->scope->authorize('savings.holds.release');
        return DB::transaction(function () use ($id) {
            $hold = $this->scope->related(SavingsHold::class)->findOrFail($id);
            $account = $this->scope->accounts()->whereKey($hold->savings_account_id)->lockForUpdate()->firstOrFail();
            $hold = $this->scope->related(SavingsHold::class)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($hold->status === 'active', 422, 'Hold has already been released.');
            $newAvailable = SavingsMoney::units((string) $account->available_balance) + SavingsMoney::units((string) $hold->amount);
            abort_unless($newAvailable <= SavingsMoney::units((string) $account->ledger_balance), 422, 'Balance reconciliation required.');
            $account->update(['available_balance' => SavingsMoney::format($newAvailable)]);
            $hold->update(['status' => 'released', 'released_by' => auth()->id(), 'released_at' => now()]);
            $this->scope->audit('savings.hold.released', 'savings_holds', $hold->id);
            return $hold;
        }, 3);
    }
}
