<?php
namespace App\Services\Payments;

use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PaymentsAccess
{
    public function __construct(public readonly TenantAccess $access) {}
    public function tenant(): int { return $this->access->id(); }
    public function view(string $code): void { $this->access->manage($code); }
    public function write(string $code): void { $this->access->manage($code); }
    public function approve(string $code): void { $this->access->manage($code); }
    public function branchIds(): array
    {
        return app(\App\Support\TenantAccess::class)->accessibleBranchIds();
    }
    public function branch(int $branch): void { abort_unless(in_array($branch,$this->branchIds(),true),403,'Branch access denied.'); }
    public function transactions(Builder $q): Builder { return $q->where('tenant_id',$this->tenant())->whereIn('branch_id',$this->branchIds()); }
    public function visiblePaymentsSubquery() { return DB::table('pay_transactions')->select('id')->where('tenant_id',$this->tenant())->whereIn('branch_id',$this->branchIds()); }
    public function dates(Builder $q,array $f,string $col): void
    { if(!empty($f['from']))$q->whereDate($col,'>=',$f['from']);if(!empty($f['to']))$q->whereDate($col,'<=',$f['to']); }
    public function filters(\Illuminate\Http\Request $r): array
    { return $r->validate(['q'=>'nullable|string|max:120','status'=>'nullable|string|max:60','provider'=>'nullable|string|max:100','method_type'=>'nullable|string|max:80','direction'=>'nullable|string|max:30','branch_id'=>'nullable|integer','from'=>'nullable|date','to'=>'nullable|date|after_or_equal:from','per_page'=>'nullable|integer|in:10,25,50,100']); }
    public function size(array $f): int { return (int)($f['per_page']??25); }
    public function audit(string $action,string $table,int $id,array $before=[],array $after=[]): void
    { $this->access->record($action,$table,$id,$before,$after); }
    /** MyISAM silently ignores row locks and transaction rollback. Fail closed for money writes. */
    public function transactionalTables(array $tables): void
    {
        if (!in_array(DB::getDriverName(),['mysql','mariadb'],true)) return;
        $rows=DB::table('information_schema.TABLES')->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->whereIn('TABLE_NAME',$tables)->pluck('ENGINE','TABLE_NAME');
        foreach($tables as $table) {
            if(strtoupper((string)($rows[$table]??''))!=='INNODB')
                throw ValidationException::withMessages(['database'=>"Financial operation blocked: {$table} must use InnoDB for atomic writes and row locking."]);
        }
    }
}
