<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Clients\ClientProfile;
use App\Policies\Concerns\ChecksTenantAccess;
class ClientPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'clients.view'); }
    public function view(SysUser $user,ClientProfile $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'clients.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'clients.create'); }
    public function update(SysUser $user,ClientProfile $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'clients.update'); }
    public function delete(SysUser $user,ClientProfile $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'clients.delete'); }
}
