<?php
namespace App\Services\Savings;

use App\Models\Clients\ClientProfile;
use App\Models\Savings\{SavingsAccount, SavingsProduct};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SavingsAccountService
{
    public function __construct(private readonly SavingsAccess $scope) {}
    public function open(array $data): SavingsAccount
    {
        $this->scope->authorize('savings.accounts.create');
        $this->scope->assertBranch((int) $data['branch_id']);
        $tenant = $this->scope->tenantId();
        return DB::transaction(function () use ($data, $tenant) {
            $product = SavingsProduct::query()->where('tenant_id', $tenant)->findOrFail($data['savings_product_id']);
            abort_unless($product->status === 'active', 422, 'Savings product is inactive.');
            $client = ClientProfile::query()->where('tenant_id', $tenant)->where('branch_id', $data['branch_id'])->findOrFail($data['client_id']);
            $uuid = (string) Str::uuid();
            $account = SavingsAccount::query()->create([
                'tenant_id' => $tenant, 'branch_id' => $data['branch_id'], 'uuid' => $uuid,
                'account_number' => 'PENDING-' . $uuid, 'client_id' => $client->id,
                'savings_product_id' => $product->id, 'currency_code' => $product->currency_code,
                'ledger_balance' => '0.0000', 'available_balance' => '0.0000',
                'accrued_interest' => '0.0000', 'status' => 'active', 'opened_at' => now(), 'closed_at' => null,
            ]);
            $account->update(['account_number' => 'SA-' . str_pad((string) $account->id, 8, '0', STR_PAD_LEFT)]);
            $this->scope->audit('savings.account.opened', 'savings_accounts', $account->id, null, $account->toArray());
            return $account->fresh();
        }, 3);
    }
    public function close(int $id): SavingsAccount
    {
        $this->scope->authorize('savings.accounts.close');
        return DB::transaction(function () use ($id) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($id);
            abort_unless($account->status === 'active', 422, 'Account is not active.');
            $zero = fn ($v) => SavingsMoney::units((string) $v) === 0;
            if (!$zero($account->ledger_balance) || !$zero($account->available_balance) || !$zero($account->accrued_interest)
                || $account->savingsHolds()->where('status', 'active')->exists()
                || $account->savingsTransactions()->whereIn('status', ['pending','approved'])->exists()
                || $account->savingsInterestAccruals()->where('posted', false)->exists()) {
                throw ValidationException::withMessages(['account' => 'Settle all balances, holds and pending activity before closing.']);
            }
            $before = $account->toArray();
            $account->update(['status' => 'closed', 'closed_at' => now()]);
            $this->scope->audit('savings.account.closed', 'savings_accounts', $account->id, $before, $account->toArray());
            return $account;
        }, 3);
    }
}
