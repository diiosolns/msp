<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Access\BranchOffice;
use App\Policies\Concerns\ChecksTenantAccess;
class BranchPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'branches.view'); }
    public function view(SysUser $user,BranchOffice $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'branches.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'branches.create'); }
    public function update(SysUser $user,BranchOffice $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'branches.update'); }
    public function delete(SysUser $user,BranchOffice $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'branches.delete'); }
}
