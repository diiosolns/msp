<?php
namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Authorization for the designated checker/poster, in the current tenant and branch. */
final class JournalWorkflowAccess
{
    public function __construct(private readonly BankingAccess $access) {}

    public function assertWriter(): void
    {
        if ($this->owner((int)auth()->id())) return;
        $this->access->update();
    }

    /** Institution ownership is tenant-scoped, active, and never inferred from a platform role. */
    public function owner(int $userId): bool
    {
        return DB::table('tenant_users')->where('tenant_id', $this->access->tenantId())
            ->where('user_id', $userId)->where('status', 'active')->where('is_owner', 1)->exists();
    }

    public function manager(int $userId): bool
    {
        $tenant=$this->access->tenantId();
        $member=DB::table('tenant_users')->where('tenant_id',$tenant)->where('user_id',$userId)->where('status','active')->first(['is_owner']);
        if (!$member) return false;
        if ((bool)$member->is_owner) return true;
        return DB::table('sys_user_roles as ur')->join('sys_roles as r',function($j){
            $j->on('r.id','=','ur.role_id')->on('r.tenant_id','=','ur.tenant_id');
        })->where('ur.tenant_id',$tenant)->where('ur.user_id',$userId)
          ->where('r.name','tenant_admin')->exists();
    }

    public function eligible(int $userId, int $branchId): bool
    {
        $tenant=$this->access->tenantId();
        $member=DB::table('tenant_users')->where('tenant_id',$tenant)->where('user_id',$userId)->where('status','active')->first(['is_owner']);
        if (!$member) return false;
        // An inactive login must not remain an eligible checker even with an active membership.
        if (!DB::table($this->userTable())->where('id',$userId)->where('status','active')->exists()) return false;
        if ((bool)$member->is_owner) return true; // Active owner may act across their own branches.
        $permission=DB::table('sys_permissions')->where('code','accounting.update')->value('id');
        if (!$permission) return false;
        // Match TenantAccess::canManage(): direct deny wins, followed by user/role allow.
        // Do not ignore direct grants merely because their branch_id is non-null.
        $direct=DB::table('sys_user_permissions')->where('tenant_id',$tenant)->where('user_id',$userId)
            ->where('permission_id',$permission);
        if ((clone $direct)->where('effect','deny')->exists()) return false;
        $hasGrant=(clone $direct)->where('effect','allow')->exists() || DB::table('sys_user_roles as ur')
            ->join('sys_role_permissions as rp',function($j){$j->on('rp.tenant_id','=','ur.tenant_id')->on('rp.role_id','=','ur.role_id');})
            ->where('ur.tenant_id',$tenant)->where('ur.user_id',$userId)->where('rp.permission_id',$permission)->exists();
        if (!$hasGrant) return false;
        if ($this->manager($userId)) return true;
        return DB::table('branch_user_assignments')->where('tenant_id',$tenant)->where('user_id',$userId)
            ->where('branch_id',$branchId)->where(function($q){$q->whereNull('ended_at')->orWhere('ended_at','>',now());})->exists();
    }

    public function assertEligible(int $userId,int $branchId,string $field='assigned_to'): void
    {
        if (!$this->eligible($userId,$branchId)) {
            throw ValidationException::withMessages([$field=>'Select an active institution user with accounting.update permission and access to this branch.']);
        }
    }

    /**
     * Resolve the actual authenticated model's table (SysUser => sys_users).
     * Never assume that the app authenticates from Laravel's default users table.
     */
    public function userTable(): string
    {
        $user = auth()->user();
        abort_unless($user && method_exists($user, 'getTable'), 403, 'An authenticated institution user is required.');
        return $user->getTable();
    }

    public function candidates(int $branchId): array
    {
        $tenant=$this->access->tenantId();
        $table = $this->userTable();
        $currentUserId = (int) auth()->id();
        return DB::table($table.' as u')->join('tenant_users as tu',function($j){$j->on('tu.user_id','=','u.id');})
            ->where('tu.tenant_id',$tenant)->where('tu.status','active')
            ->where('u.status','active')->distinct()->orderBy('u.name')
            ->get(['u.id','u.name','tu.is_owner'])
            ->filter(fn($u)=>$this->eligible((int)$u->id,$branchId))
            ->map(fn($u)=>[
                'id'=>(int)$u->id,
                'label'=>$u->name.((bool)$u->is_owner ? ((int)$u->id===$currentUserId ? ' (You — institution owner)' : ' (Institution owner)') : ''),
            ])->values()->all();
    }

    public function event(int $journalId,string $event,?int $old=null,?int $new=null,?string $note=null): void
    {
        DB::table('acc_journal_events')->insert([
            'tenant_id'=>$this->access->tenantId(),'journal_entry_id'=>$journalId,'actor_id'=>(int)auth()->id(),
            'event'=>$event,'previous_assignee_id'=>$old,'new_assignee_id'=>$new,
            'note'=>$note,'created_at'=>now(),
        ]);
        $this->access->audit('accounting.journal.'.$event,'acc_journal_entries',$journalId,
            ['assigned_to'=>$old],['assigned_to'=>$new,'note'=>$note]);
    }
}
