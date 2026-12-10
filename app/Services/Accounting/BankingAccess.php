<?php
namespace App\Services\Accounting;

use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;

final class BankingAccess
{
    public function __construct(private readonly TenantAccess $access) {}
    public function tenantId(): int { return $this->access->id(); }
    public function view(): void { $this->access->manage('accounting.view'); }
    public function update(): void { $this->access->manage('accounting.update'); }
    public function audit(string $event, string $table, int $id, ?array $before=null, ?array $after=null): void
    { $this->access->record($event, $table, $id, $before, $after); }

    public function branchIds(): array
    {
        $tenant = $this->tenantId(); $user = (int) auth()->id();
        $membership = DB::table('tenant_users')->where('tenant_id',$tenant)->where('user_id',$user)
            ->where('status','active')->first(['is_owner']);
        abort_unless($membership,403,'Active institution membership is required.');
        $admin = DB::table('sys_user_roles as ur')->join('sys_roles as r',function($j){
            $j->on('r.id','=','ur.role_id')->on('r.tenant_id','=','ur.tenant_id');
        })->where('ur.tenant_id',$tenant)->where('ur.user_id',$user)->where('r.name','tenant_admin')->exists();
        if ($membership->is_owner || $admin) {
            return DB::table('branch_offices')->where('tenant_id',$tenant)->pluck('id')->map(fn($v)=>(int)$v)->all();
        }
        return DB::table('branch_user_assignments as a')->join('branch_offices as b',function($j){
            $j->on('b.id','=','a.branch_id')->on('b.tenant_id','=','a.tenant_id');
        })->where('a.tenant_id',$tenant)->where('a.user_id',$user)
          ->where(function($q){$q->whereNull('a.ended_at')->orWhere('a.ended_at','>',now());})
          ->distinct()->pluck('a.branch_id')->map(fn($v)=>(int)$v)->all();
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
