<?php
namespace App\Services\Savings;

use App\Models\Clients\ClientProfile;
use App\Models\Savings\{SavingsAccount, SavingsProduct};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Account lifecycle (Phase 7): open (maker) -> pending_approval -> approve (independent checker) -> approved, awaiting
 * the opening deposit (or active at once when the product has no minimum opening balance) -> active once the opening
 * deposit is posted -> closed (zero balances) through close() or a posted closing withdrawal. Reject ends a request.
 */
final class SavingsAccountService
{
    public const OPEN = ['active'];

    public function __construct(private readonly SavingsAccess $scope) {}

    public function open(array $data): SavingsAccount
    {
        $this->scope->authorize('savings.accounts.create');
        $this->scope->assertBranch((int) $data['branch_id']);
        $tenant = $this->scope->tenantId();
        return DB::transaction(function () use ($data, $tenant) {
            $product = SavingsProduct::query()->where('tenant_id', $tenant)->findOrFail($data['savings_product_id']);
            abort_unless($product->status === 'active', 422, 'Savings product is inactive.');
            SavingsTerms::interest($product); // refuse products whose interest terms V1 cannot apply
            $client = ClientProfile::query()->where('tenant_id', $tenant)->where('branch_id', $data['branch_id'])->lockForUpdate()->findOrFail($data['client_id']);
            if ($client->status !== 'active' || $client->kyc_status !== 'approved') {
                throw ValidationException::withMessages(['client_id' => 'Only an active client with approved KYC can open a savings account.']);
            }
            $uuid = (string) Str::uuid();
            $account = SavingsAccount::query()->create([
                'tenant_id' => $tenant, 'branch_id' => $data['branch_id'], 'uuid' => $uuid,
                'account_number' => 'PENDING-' . $uuid, 'client_id' => $client->id,
                'savings_product_id' => $product->id, 'currency_code' => $product->currency_code,
                'ledger_balance' => '0.0000', 'available_balance' => '0.0000',
                'accrued_interest' => '0.0000', 'status' => 'pending_approval', 'opened_at' => now(), 'closed_at' => null,
            ]);
            $account->forceFill(['account_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $tenant, 'savings_account'), 'opened_by' => auth()->id()])->save();
            $this->scope->audit('savings.account.opened', 'savings_accounts', $account->id, null, $account->fresh()->toArray());
            return $account->fresh();
        }, 3);
    }

    /** Independent checker approves or rejects an account opening. */
    public function decide(int $id, string $decision, ?string $note = null): SavingsAccount
    {
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);
        $this->scope->authorize('savings.accounts.approve');
        return DB::transaction(function () use ($id, $decision, $note) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($id);
            abort_unless($account->status === 'pending_approval', 422, 'Only an account awaiting approval can be decided.');
            abort_if((int) $account->opened_by === (int) auth()->id(), 403, 'The officer who opened the account cannot approve it.');
            $before = $account->only(['status']);
            $minimum = SavingsMoney::units((string) $account->savingsProduct->min_opening_balance);
            $status = $decision === 'rejected' ? 'rejected' : ($minimum > 0 ? 'approved' : 'active');
            $account->forceFill(['status' => $status, 'approved_by' => auth()->id(), 'approved_at' => now(),
                'activated_at' => $status === 'active' ? now() : null, 'closed_at' => $status === 'rejected' ? now() : null])->save();
            $this->scope->audit('savings.account.' . $decision, 'savings_accounts', $account->id, $before,
                ['status' => $status, 'note' => $note, 'min_opening_balance' => SavingsMoney::format($minimum)]);
            return $account;
        }, 3);
    }

    public function close(int $id): SavingsAccount
    {
        $this->scope->authorize('savings.accounts.close');
        return DB::transaction(function () use ($id) {
            $account = $this->scope->accounts()->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($account->status, ['active', 'approved'], true), 422, 'Account is not open.');
            SavingsBalances::refresh($account, $this->scope);
            $this->assertClosable($account);
            $before = $account->toArray();
            $account->update(['status' => 'closed', 'closed_at' => now()]);
            $this->scope->audit('savings.account.closed', 'savings_accounts', $account->id, $before, $account->toArray());
            return $account;
        }, 3);
    }

    /** Zero balances, no active hold, nothing pending, no unposted interest. Call with the account locked. */
    public function assertClosable(SavingsAccount $account, ?int $exceptTransaction = null): void
    {
        $zero = fn ($v) => SavingsMoney::units((string) $v) === 0;
        if (!$zero($account->ledger_balance) || !$zero($account->available_balance) || !$zero($account->accrued_interest)
            || $account->savingsHolds()->where('status', 'active')->exists()
            || $account->savingsTransactions()->whereIn('status', ['pending', 'approved'])->when($exceptTransaction, fn ($q) => $q->where('id', '<>', $exceptTransaction))->exists()
            || $account->savingsInterestAccruals()->where('posted', false)->exists()) {
            throw ValidationException::withMessages(['account' => 'Settle all balances, holds, pending activity and accrued interest before closing.']);
        }
    }
}
