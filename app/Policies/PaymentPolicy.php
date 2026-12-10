<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Payments\PayTransaction;
use App\Policies\Concerns\ChecksTenantAccess;
class PaymentPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'payments.view'); }
    public function view(SysUser $user,PayTransaction $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'payments.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'payments.create'); }
    public function update(SysUser $user,PayTransaction $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'payments.update'); }
    public function delete(SysUser $user,PayTransaction $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'payments.delete'); }
}
