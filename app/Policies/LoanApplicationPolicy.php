<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Loans\LoanApplication;
use App\Policies\Concerns\ChecksTenantAccess;
class LoanApplicationPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'loans.view'); }
    public function view(SysUser $user,LoanApplication $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loans.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'loans.create'); }
    public function update(SysUser $user,LoanApplication $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loans.update'); }
    public function delete(SysUser $user,LoanApplication $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loans.delete'); }
}
