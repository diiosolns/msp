<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Loans\LoanAccount;
use App\Policies\Concerns\ChecksTenantAccess;
class LoanAccountPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'loans.view'); }
    public function view(SysUser $user,LoanAccount $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loans.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'loans.create'); }
    public function update(SysUser $user,LoanAccount $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loans.update'); }
    public function delete(SysUser $user,LoanAccount $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loans.delete'); }
}
