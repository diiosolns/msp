<?php
namespace App\Services\Savings;

use App\Models\Savings\SavingsAccount;
use App\Services\Loans\LoanAccountService;
use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Shared authorization, tenant and branch boundary for all savings operations. */
final class SavingsAccess
{
    public function __construct(private readonly TenantAccess $access, private readonly LoanAccountService $branches) {}
    public function tenantId(): int { return $this->access->id(); }
    public function authorize(string $permission = 'savings.view'): void { $this->access->manage($permission); }
    public function can(string $permission): bool { return $this->access->canManage($permission); }
    public function branchIds(): array { return $this->branches->accessibleBranchIds(); }
    public function assertBranch(int $branchId): void { abort_unless(in_array($branchId, $this->branchIds(), true), 403, 'Branch access denied.'); }
    public function accounts(): Builder
    {
        return SavingsAccount::query()->where('tenant_id', $this->tenantId())->whereIn('branch_id', $this->branchIds());
    }
    public function account(int $id, string $permission = 'savings.view'): SavingsAccount
    {
        $this->authorize($permission);
        return $this->accounts()->findOrFail($id);
    }
    public function related(string $model, string $foreignKey = 'savings_account_id'): Builder
    {
        return $model::query()->where('tenant_id', $this->tenantId())
            ->whereHas('savingsAccount', fn (Builder $q) => $q->where('tenant_id', $this->tenantId())
                ->whereIn('branch_id', $this->branchIds()));
    }
    public function audit(string $event, string $table, int $id, ?array $before = null, ?array $after = null): void
    {
        $this->access->record($event, $table, $id, $before, $after);
    }
}
