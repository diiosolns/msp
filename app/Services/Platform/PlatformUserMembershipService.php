<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PlatformUserMembershipService
{
    public function tenants()
    {
        return DB::table('tenant_institutions')->select('id','legal_name','code','status')->orderBy('legal_name')->get();
    }

    public function memberships(int $userId)
    {
        return DB::table('tenant_users as m')->leftJoin('tenant_institutions as t','t.id','=','m.tenant_id')
            ->where('m.user_id',$userId)->select('m.*','t.legal_name as tenant_name','t.code as tenant_code')
            ->orderBy('t.legal_name')->get();
    }

    public function add(int $userId,array $data,int $actorId): void
    {
        DB::transaction(function () use ($userId,$data,$actorId) {
            abort_unless(DB::table('sys_users')->where('id',$userId)->exists(),404);
            abort_unless(DB::table('tenant_institutions')->where('id',$data['tenant_id'])->exists(),404);
            $exists=DB::table('tenant_users')->where('user_id',$userId)->where('tenant_id',$data['tenant_id'])->exists();
            if ($exists) throw ValidationException::withMessages(['tenant_id'=>'This user already belongs to that institution. Edit the existing membership.']);
            if (($data['status'] ?? null) === 'active') app(\App\Services\Platform\PlanQuota::class)->assertCanAdd((int)$data['tenant_id'],'users');
            DB::table('tenant_users')->insert([
                'tenant_id'=>$data['tenant_id'],'user_id'=>$userId,
                'employee_number'=>$data['employee_number'] ?? null,'job_title'=>$data['job_title'] ?? null,
                'status'=>$data['status'],'joined_at'=>$data['joined_at'] ?? null,
                'left_at'=>$data['left_at'] ?? null,'is_owner'=>(bool)($data['is_owner'] ?? false),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            // An owner membership carries the institution-wide Institution Owner role from the start.
            if (!empty($data['is_owner'])) {
                app(\App\Services\Tenancy\InstitutionOwnerProvisioner::class)->syncOwnerRole((int) $data['tenant_id'], $userId, true, $actorId);
            }
            Log::notice('platform.membership.created',['actor_user_id'=>$actorId,'user_id'=>$userId,'tenant_id'=>$data['tenant_id']]);
        });
    }

    public function update(int $userId,int $membershipId,array $data,int $actorId): void
    {
        DB::transaction(function () use ($userId,$membershipId,$data,$actorId) {
            $membership=DB::table('tenant_users')->where('id',$membershipId)->where('user_id',$userId)->lockForUpdate()->first();
            abort_unless($membership,404);
            if ($membership->is_owner && empty($data['is_owner'])) {
                $other=DB::table('tenant_users')->where('tenant_id',$membership->tenant_id)->where('is_owner',1)->where('status','active')->where('id','!=',$membershipId)->exists();
                if (!$other) throw ValidationException::withMessages(['is_owner'=>'Cannot remove the last active owner of the institution.']);
            }
            if ($membership->is_owner && $membership->status === 'active' && $data['status'] !== 'active') {
                $other=DB::table('tenant_users')->where('tenant_id',$membership->tenant_id)->where('is_owner',1)->where('status','active')->where('id','!=',$membershipId)->exists();
                if (!$other) throw ValidationException::withMessages(['status'=>'Cannot deactivate the last active institution owner.']);
            }
            if ($membership->status !== 'active' && $data['status'] === 'active') {
                // D-40: reactivating a staff member counts as adding an active user.
                app(\App\Services\Platform\PlanQuota::class)->assertCanAdd((int) $membership->tenant_id, 'users');
            }
            if ($data['status'] !== 'active') {
                DB::table('branch_user_assignments')->where('tenant_id',$membership->tenant_id)->where('user_id',$userId)->whereNull('ended_at')->update(['ended_at'=>now(),'is_primary'=>0,'updated_at'=>now()]);
            }
            DB::table('tenant_users')->where('id',$membershipId)->update([
                'employee_number'=>$data['employee_number'] ?? null,'job_title'=>$data['job_title'] ?? null,
                'status'=>$data['status'],'joined_at'=>$data['joined_at'] ?? null,'left_at'=>$data['left_at'] ?? null,
                'is_owner'=>(bool)($data['is_owner'] ?? false),'updated_at'=>now(),
            ]);
            // Owner flag and Institution Owner role move together: granted while owner, removed when ownership ends.
            $owner = !empty($data['is_owner']);
            if ($owner || (bool) $membership->is_owner) {
                app(\App\Services\Tenancy\InstitutionOwnerProvisioner::class)->syncOwnerRole((int) $membership->tenant_id, $userId, $owner, $actorId);
            }
            Log::notice('platform.membership.updated',['actor_user_id'=>$actorId,'user_id'=>$userId,'membership_id'=>$membershipId]);
        });
    }

    public function branches(int $tenantId)
    {
        return DB::table('branch_offices')->where('tenant_id',$tenantId)->orderBy('id')->get();
    }

    public function branchesForUser(int $userId)
    {
        $tenantIds=DB::table('tenant_users')->where('user_id',$userId)->where('status','active')->pluck('tenant_id');
        if ($tenantIds->isEmpty()) return collect();
        return DB::table('branch_offices')->whereIn('tenant_id',$tenantIds)->orderBy('tenant_id')->orderBy('id')->get();
    }

    public function assignments(int $userId)
    {
        $q=DB::table('branch_user_assignments as a')
            ->leftJoin('tenant_institutions as t','t.id','=','a.tenant_id')
            ->where('a.user_id',$userId)
            ->select('a.*','t.legal_name as tenant_name');
        if (Schema::hasColumn('branch_offices','name')) {
            $q->leftJoin('branch_offices as b','b.id','=','a.branch_id')->addSelect('b.name as branch_name');
        }
        return $q->orderByDesc('a.assigned_at')->get();
    }

    public function assignBranch(int $userId,array $data,int $actorId): void
    {
        DB::transaction(function () use ($userId,$data,$actorId) {
            $tenantId=(int)$data['tenant_id'];$branchId=(int)$data['branch_id'];
            $membership=DB::table('tenant_users')->where('tenant_id',$tenantId)->where('user_id',$userId)->where('status','active')->first();
            if (!$membership) throw ValidationException::withMessages(['tenant_id'=>'An active institution membership is required.']);
            if (!DB::table('branch_offices')->where('id',$branchId)->where('tenant_id',$tenantId)->exists()) throw ValidationException::withMessages(['branch_id'=>'Invalid branch for this institution.']);
            $existing=DB::table('branch_user_assignments')->where('tenant_id',$tenantId)->where('user_id',$userId)->where('branch_id',$branchId)->whereNull('ended_at')->exists();
            if ($existing) throw ValidationException::withMessages(['branch_id'=>'This user is already actively assigned to the branch.']);
            if (!empty($data['is_primary'])) DB::table('branch_user_assignments')->where('tenant_id',$tenantId)->where('user_id',$userId)->whereNull('ended_at')->update(['is_primary'=>0,'updated_at'=>now()]);
            DB::table('branch_user_assignments')->insert([
                'tenant_id'=>$tenantId,'branch_id'=>$branchId,'user_id'=>$userId,
                'is_primary'=>(bool)($data['is_primary'] ?? false),'assigned_at'=>now(),
                'ended_at'=>null,'created_at'=>now(),'updated_at'=>now(),
            ]);
            Log::notice('platform.branch_assignment.created',['actor_user_id'=>$actorId,'user_id'=>$userId,'tenant_id'=>$tenantId,'branch_id'=>$branchId]);
        });
    }

    public function endBranch(int $userId,int $assignmentId,int $actorId): void
    {
        DB::transaction(function () use ($userId,$assignmentId,$actorId) {
            $row=DB::table('branch_user_assignments')->where('id',$assignmentId)->where('user_id',$userId)->lockForUpdate()->first();
            abort_unless($row,404);
            if ($row->ended_at !== null) throw ValidationException::withMessages(['assignment'=>'This assignment has already ended.']);
            DB::table('branch_user_assignments')->where('id',$assignmentId)->update(['ended_at'=>now(),'is_primary'=>0,'updated_at'=>now()]);
            Log::notice('platform.branch_assignment.ended',['actor_user_id'=>$actorId,'user_id'=>$userId,'assignment_id'=>$assignmentId]);
        });
    }
}
