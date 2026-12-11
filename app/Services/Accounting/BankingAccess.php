<?php
namespace App\Services\Accounting;

use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;

final class BankingAccess
{
    public function __construct(private readonly TenantAccess $access) {}
    public function tenantId(): int { return $this->access->id(); }
    public function view(string $code): void { $this->access->manage($code); }
    public function update(string $code): void { $this->access->manage($code); }
    public function can(string $code): bool { return $this->access->canManage($code); }

    /**
     * Catalogue code for an accounting register ('chart-of-accounts' or route 'accounting.chart-of-accounts')
     * and action (view|create|update). Fiscal periods have a single manage code; journal edits are
     * draft edits and need journals.create. Unknown modules yield codes outside the catalogue: denied.
     */
    public static function code(string $module, string $action): string
    {
        $module = str_replace('-', '_', preg_replace('/^accounting\./', '', $module));
        if ($module === 'periods' && $action !== 'view') return 'accounting.periods.manage';
        if ($module === 'journals' && $action === 'update') return 'accounting.journals.create';
        return 'accounting.'.$module.'.'.$action;
    }
    public function audit(string $event, string $table, int $id, ?array $before=null, ?array $after=null): void
    { $this->access->record($event, $table, $id, $before, $after); }

    public function branchIds(): array
    {
        return app(\App\Support\TenantAccess::class)->accessibleBranchIds();
    }
    public function scope(Builder $query, string $column='branch_id'): Builder
    {
        return $query->where('tenant_id',$this->tenantId())->whereIn($column,$this->branchIds());
    }
    public function assertBranch(int $id): void
    { abort_unless(in_array($id,$this->branchIds(),true),403,'Branch access denied.'); }
    public function branches()
    { return DB::table('branch_offices')->where('tenant_id',$this->tenantId())
        ->whereIn('id',$this->branchIds())->orderBy('name')->get(['id','name']); }
    public function pageSize(): int
    { $n=(int)request('per_page',25);return in_array($n,[10,25,50,100],true)?$n:25; }
}
