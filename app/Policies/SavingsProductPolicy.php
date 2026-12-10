<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Savings\SavingsProduct;
use App\Policies\Concerns\ChecksTenantAccess;
class SavingsProductPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'savings_products.view'); }
    public function view(SysUser $user,SavingsProduct $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'savings_products.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'savings_products.create'); }
    public function update(SysUser $user,SavingsProduct $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'savings_products.update'); }
    public function delete(SysUser $user,SavingsProduct $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'savings_products.delete'); }
}
