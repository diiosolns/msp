<?php
namespace App\Services\Access;

use Illuminate\Support\Facades\DB;

/** Finds applicable active limits; business approval policy decides how to combine them. */
final class ApprovalLimitResolver
{
    public function applicable(int $tenantId,int $userId,string $transactionType,string $currencyCode,?int $branchId=null)
    {
        $roleIds=DB::table('sys_user_roles as ur')->join('sys_roles as r',fn($j)=>$j->on('r.id','=','ur.role_id')->on('r.tenant_id','=','ur.tenant_id'))
            ->where('ur.tenant_id',$tenantId)->where('ur.user_id',$userId)
            ->where(fn($q)=>$q->where(fn($x)=>$x->where('r.scope','tenant')->whereNull('ur.branch_id'))
                ->when($branchId!==null,fn($x)=>$x->orWhere(fn($y)=>$y->where('r.scope','branch')->where('ur.branch_id',$branchId))))
            ->pluck('ur.role_id')->all();
        return DB::table('sys_approval_limits')->where('tenant_id',$tenantId)->where('active',true)
            ->where('transaction_type',$transactionType)->where('currency_code',strtoupper($currencyCode))
            ->where(fn($q)=>$q->where('user_id',$userId)->orWhereIn('role_id',$roleIds ?: [0]))
            ->get(['id','role_id','user_id','transaction_type','currency_code','maximum_amount']);
    }
}
