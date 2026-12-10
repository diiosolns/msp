<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Loans\LoanRepayment;
use App\Policies\Concerns\ChecksTenantAccess;
class LoanRepaymentPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'repayments.view'); }
    public function view(SysUser $user,LoanRepayment $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'repayments.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'repayments.create'); }
    public function update(SysUser $user,LoanRepayment $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'repayments.update'); }
    public function delete(SysUser $user,LoanRepayment $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'repayments.delete'); }
}
