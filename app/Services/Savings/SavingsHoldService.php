<?php
namespace App\Services\Savings;

use App\Models\Savings\SavingsHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Holds restrict the available balance; they never move money. A hold is active until released (by a user other
 * than the one who placed it) or until its optional expiry passes; expiry is applied under the account lock whenever
 * the account is used (SavingsBalances::refresh), so an expired hold never restricts a later withdrawal.
 */
final class SavingsHoldService
{
    public function __construct(private readonly SavingsAccess $scope) {}

    public function place(int $accountId, array $data): SavingsHold
    {
        $this->scope->authorize('savings.holds.create');
        $amount = SavingsMoney::units((string) $data['amount']);
        abort_unless($amount > 0, 422);
        $expires = filled($data['expires_at'] ?? null) ? \Carbon\CarbonImmutable::parse($data['expires_at']) : null;
        if ($expires && $expires->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['expires_at' => 'The expiry must be in the future.']);
        }
        return DB::transaction(function () use ($accountId, $data, $amount, $expires) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($accountId);
            SavingsBalances::assertBacked($account);
            abort_unless($account->status === 'active', 422, 'Account is not active.');
            $available = SavingsBalances::refresh($account, $this->scope);
            $free = $available - SavingsBalances::pendingWithdrawalUnits((int) $account->tenant_id, (int) $account->id);
            if ($amount > $free) {
                throw ValidationException::withMessages(['amount' => 'The hold exceeds the available balance not already committed to pending withdrawals (' . SavingsMoney::format(max(0, $free)) . ').']);
            }
            $hold = SavingsHold::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'savings_account_id' => $account->id,
                'reason' => $data['reason'], 'amount' => SavingsMoney::format($amount),
                'placed_by' => auth()->id(), 'placed_at' => now(), 'status' => 'active',
                'released_by' => null, 'released_at' => null,
            ]);
            $hold->forceFill(['expires_at' => $expires])->save();
            SavingsBalances::refresh($account, $this->scope);
            $this->scope->audit('savings.hold.placed', 'savings_holds', $hold->id, null, $hold->fresh()->toArray());
            return $hold;
        }, 3);
    }

    public function release(int $id, ?string $note = null): SavingsHold
    {
        $this->scope->authorize('savings.holds.release');
        return DB::transaction(function () use ($id, $note) {
            $hold = $this->scope->related(SavingsHold::class)->findOrFail($id);
            $account = $this->scope->accounts()->whereKey($hold->savings_account_id)->lockForUpdate()->firstOrFail();
            SavingsBalances::refresh($account, $this->scope); // an expired hold becomes 'expired' here
            $hold = $this->scope->related(SavingsHold::class)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($hold->status === 'active', 422, 'Hold is no longer active (' . $hold->status . ').');
            abort_if((int) $hold->placed_by === (int) auth()->id(), 403, 'The user who placed the hold cannot release it.');
            $hold->forceFill(['status' => 'released', 'released_by' => auth()->id(), 'released_at' => now(), 'release_note' => $note])->save();
            $available = SavingsBalances::refresh($account, $this->scope);
            abort_unless($available <= SavingsMoney::units((string) $account->ledger_balance), 422, 'Balance reconciliation required.');
            $this->scope->audit('savings.hold.released', 'savings_holds', $hold->id, ['status' => 'active'], ['status' => 'released', 'note' => $note]);
            return $hold;
        }, 3);
    }
}
