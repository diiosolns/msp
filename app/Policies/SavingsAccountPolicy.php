<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Savings\SavingsAccount;
use App\Policies\Concerns\ChecksTenantAccess;
class SavingsAccountPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'savings.view'); }
    public function view(SysUser $user,SavingsAccount $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'savings.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'savings.create'); }
    public function update(SysUser $user,SavingsAccount $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'savings.update'); }
    public function delete(SysUser $user,SavingsAccount $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'savings.delete'); }
}
