<?php
namespace App\Policies;
use App\Models\System\SysUser;
use App\Models\Accounting\AccJournalEntry;
use App\Policies\Concerns\ChecksTenantAccess;
class JournalPolicy {
    use ChecksTenantAccess;
    public function viewAny(SysUser $user): bool { return $this->permitted($user,'accounting.view'); }
    public function view(SysUser $user,AccJournalEntry $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'accounting.view'); }
    public function create(SysUser $user): bool { return $this->permitted($user,'accounting.create'); }
    public function update(SysUser $user,AccJournalEntry $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'accounting.update'); }
    public function delete(SysUser $user,AccJournalEntry $record): bool { return $this->sameTenant($user,$record) && $this->permitted($user,'accounting.delete'); }
}
