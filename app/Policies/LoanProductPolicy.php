<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Loans\LoanProduct;
use App\Policies\Concerns\ChecksTenantAccess;
class LoanProductPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'loan_products.view'); }
    public function view(SysUser $user,LoanProduct $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loan_products.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'loan_products.create'); }
    public function update(SysUser $user,LoanProduct $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loan_products.update'); }
    public function delete(SysUser $user,LoanProduct $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'loan_products.delete'); }
}
