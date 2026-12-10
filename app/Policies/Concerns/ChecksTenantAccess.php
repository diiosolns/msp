<?php
namespace App\Policies\Concerns;
use App\Models\System\SysUser;
trait ChecksTenantAccess {
    protected function sameTenant(SysUser $user, object $model): bool {
        if($user->isPlatformAdmin()) return true;
        if(!isset($model->tenant_id)) return true;
        return $user->tenantUsers()->where('tenant_id',$model->tenant_id)->where('status','active')->exists();
    }
    protected function permitted(SysUser $user,string $permission): bool {
        if($user->isPlatformAdmin()) return true;
        return $user->sysUserPermissions()->whereHas('permission',fn($q)=>$q->where('name',$permission))->where('is_allowed',true)->exists()
            || $user->sysUserRoles()->whereHas('role.sysRolePermissions.permission',fn($q)=>$q->where('name',$permission))->exists();
    }
}
