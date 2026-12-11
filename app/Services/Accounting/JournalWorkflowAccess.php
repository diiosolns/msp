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
        $this->access->update('accounting.journals.create');
    }

    /** Institution ownership is tenant-scoped, active, and never inferred from a platform role. */
    public function owner(int $userId): bool
    {
        return DB::table('tenant_users')->where('tenant_id', $this->access->tenantId())
            ->where('user_id', $userId)->where('status', 'active')->where('is_owner', 1)->exists();
    }

    public function manager(int $userId): bool
    {
        // Workflow configuration and reassignment need institution-wide period management.
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        $tenant = $this->access->tenantId();
        return $resolver->isOwner($tenant, $userId) || $resolver->allowsInstitutionWide($tenant, $userId, 'accounting.periods.manage');
    }

    /**
     * A checker/poster must be an active member (active login) who may approve journals in this branch.
     * Delegates to PermissionResolver: direct deny wins, ended/future assignments do not count.
     */
    public function eligible(int $userId, int $branchId): bool
    {
        return app(\App\Services\Access\PermissionResolver::class)
            ->allows($this->access->tenantId(), $userId, 'accounting.journals.approve', $branchId);
    }

    public function assertEligible(int $userId,int $branchId,string $field='assigned_to'): void
    {
        if (!$this->eligible($userId,$branchId)) {
            throw ValidationException::withMessages([$field=>'Select an active institution user who may approve journals (accounting.journals.approve) in this branch.']);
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
