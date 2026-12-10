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
    public function view(): void { $this->access->manage('payments.view'); }
    public function write(): void { $this->access->manage('payments.update'); }
    public function approve(): void { $this->access->manage('payments.approve'); }
    public function branchIds(): array
    {
        $tenant=$this->tenant(); $user=(int)auth()->id();
        $member=DB::table('tenant_users')->where('tenant_id',$tenant)->where('user_id',$user)->where('status','active')->first(['is_owner']);
        abort_unless($member,403,'Active tenant membership required.');
        $admin=DB::table('sys_user_roles as ur')->join('sys_roles as r',function($j){
            $j->on('r.id','=','ur.role_id')->on('r.tenant_id','=','ur.tenant_id');
        })->where('ur.tenant_id',$tenant)->where('ur.user_id',$user)->where('r.name','tenant_admin')->exists();
        if ($member->is_owner || $admin) return DB::table('branch_offices')->where('tenant_id',$tenant)->pluck('id')->map(fn($x)=>(int)$x)->all();
        return DB::table('branch_user_assignments as a')->join('branch_offices as b',function($j){
            $j->on('b.id','=','a.branch_id')->on('b.tenant_id','=','a.tenant_id');
        })->where('a.tenant_id',$tenant)->where('a.user_id',$user)
          ->where(fn($q)=>$q->whereNull('a.ended_at')->orWhere('a.ended_at','>',now()))
          ->distinct()->pluck('a.branch_id')->map(fn($x)=>(int)$x)->all();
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
