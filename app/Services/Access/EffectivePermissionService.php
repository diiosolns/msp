<?php
namespace App\Services\Access;

use Illuminate\Support\Facades\DB;

/** Read-only permission resolver for application authorization integration. */
final class EffectivePermissionService
{
    public function allows(int $tenantId, int $userId, string $code, ?int $branchId=null): bool
    {
        $member=DB::table('tenant_users')->where('tenant_id',$tenantId)->where('user_id',$userId)
            ->where('status','active')->first();
        if (!$member) return false;
        if ((bool)$member->is_owner) return true;
        $permissionId=DB::table('sys_permissions')->where('code',$code)->value('id');
        if (!$permissionId) return false;
        if ($branchId !== null && !DB::table('branch_user_assignments')->where('tenant_id',$tenantId)
            ->where('user_id',$userId)->where('branch_id',$branchId)->whereNull('ended_at')->exists()) return false;
        // Explicit user deny takes precedence over direct allow and role grants.
        $rules=DB::table('sys_user_permissions')->where('tenant_id',$tenantId)
            ->where('user_id',$userId)->where('permission_id',$permissionId)
            ->where(fn($q)=>$q->whereNull('branch_id')->when($branchId!==null,fn($q)=>$q->orWhere('branch_id',$branchId)))
            ->pluck('effect');
        if ($rules->contains('deny')) return false;
        if ($rules->contains('allow')) return true;
        return DB::table('sys_user_roles as ur')
            ->join('sys_roles as r',fn($j)=>$j->on('r.id','=','ur.role_id')->on('r.tenant_id','=','ur.tenant_id'))
            ->join('sys_role_permissions as rp',fn($j)=>$j->on('rp.role_id','=','ur.role_id')->on('rp.tenant_id','=','ur.tenant_id'))
            ->where('ur.tenant_id',$tenantId)->where('ur.user_id',$userId)->where('rp.permission_id',$permissionId)
            ->where(function($q) use($branchId) {
                $q->where(fn($x)=>$x->where('r.scope','tenant')->whereNull('ur.branch_id'));
                if ($branchId!==null) $q->orWhere(fn($x)=>$x->where('r.scope','branch')->where('ur.branch_id',$branchId));
            })->exists();
    }
}
