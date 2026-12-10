<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Tenancy\TenantInstitution;
use App\Policies\Concerns\ChecksTenantAccess;
class TenantPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'tenants.view'); }
    public function view(SysUser $user,TenantInstitution $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'tenants.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'tenants.create'); }
    public function update(SysUser $user,TenantInstitution $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'tenants.update'); }
    public function delete(SysUser $user,TenantInstitution $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'tenants.delete'); }
}
