<?php
namespace App\Services\Loans;

use App\Models\Loans\LoanAccount;
use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;

/** Common tenant/branch boundary for the five collections modules. */
final class LoanCollectionsAccess
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanAccountService $accounts
    ) {}

    public function tenantId(): int { return $this->access->id(); }
    public function authorize(string $permission = 'loans.view'): void { $this->access->manage($permission); }
    public function branchIds(): array { return $this->accounts->accessibleBranchIds(); }

    public function loans(): Builder
    {
        return LoanAccount::query()->where('tenant_id', $this->tenantId())
            ->whereIn('branch_id', $this->branchIds());
    }

    public function loan(int $id, string $permission = 'loans.view'): LoanAccount
    {
        $this->authorize($permission);
        return $this->loans()->findOrFail($id);
    }

    public function scoped(string $model, string $loanForeignKey = 'loan_id'): Builder
    {
        return $model::query()->where('tenant_id', $this->tenantId())
            ->whereHas('loan', fn (Builder $q) => $q->where('tenant_id', $this->tenantId())
                ->whereIn('branch_id', $this->branchIds()));
    }

    public function audit(string $action, string $table, int $id, ?array $before, ?array $after): void
    {
        app(TenantAccess::class)->record($action, $table, $id, $before, $after);
    }
}
