<?php
namespace App\Services\Savings;

use App\Models\Savings\SavingsAccount;
use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Shared authorization, tenant and branch boundary for all savings operations. */
final class SavingsAccess
{
    public function __construct(private readonly TenantAccess $access) {}
    public function tenantId(): int { return $this->access->id(); }
    /** Codes authorized in this request: record queries are narrowed to branches where each one is held. */
    private array $codes = [];
    public function authorize(string $permission): void
    {
        $this->access->manage($permission);
        $this->codes[$permission] = true;
    }
    public function can(string $permission): bool { return $this->access->canManage($permission); }
    public function branchIds(): array
    {
        $ids = $this->access->accessibleBranchIds();
        foreach (array_keys($this->codes) as $code) {
            $ids = array_values(array_intersect($ids, $this->access->branchIdsFor($code)));
        }
        return $ids;
    }
    public function assertBranch(int $branchId): void { abort_unless(in_array($branchId, $this->branchIds(), true), 403, 'Branch access denied.'); }
    public function accounts(): Builder
    {
        return SavingsAccount::query()->where('tenant_id', $this->tenantId())->whereIn('branch_id', $this->branchIds());
    }
    public function account(int $id, string $permission): SavingsAccount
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
