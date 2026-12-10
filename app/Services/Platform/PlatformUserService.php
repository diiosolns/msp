<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Query\Builder;

class PlatformUserService
{
    private function users(): Builder { return DB::table('sys_users'); }

    public function get(int $id): object
    {
        return $this->users()->where('id', $id)->first() ?? abort(404);
    }

    public function list(array $filters)
    {
        $query = $this->users()->select('id','uuid','name','email','phone','is_platform_admin','status','email_verified_at','last_login_at','created_at');
        if (!empty($filters['search'])) {
            $search = trim((string)$filters['search']);
            $query->where(fn($q) => $q->where('name','like','%'.$search.'%')->orWhere('email','like','%'.$search.'%')->orWhere('phone','like','%'.$search.'%'));
        }
        if (!empty($filters['status'])) $query->where('status', $filters['status']);
        if (isset($filters['admin']) && $filters['admin'] !== '') $query->where('is_platform_admin', (int)$filters['admin']);
        return $query->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function create(array $data, int $actorId): int
    {
        return DB::transaction(function () use ($data, $actorId) {
            $id = $this->users()->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => trim($data['name']),
                'email' => mb_strtolower(trim($data['email'])),
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'password_changed_at' => now(),
                'is_platform_admin' => (bool)($data['is_platform_admin'] ?? false),
                'status' => $data['status'],
                'email_verified_at' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->log('created', $actorId, $id);
            return (int)$id;
        });
    }

    public function update(int $id, array $data, int $actorId): void
    {
        DB::transaction(function () use ($id,$data,$actorId) {
            $user = $this->users()->where('id',$id)->lockForUpdate()->first();
            abort_unless($user,404);
            $newAdmin = (bool)($data['is_platform_admin'] ?? false);
            $newStatus = $data['status'];
            if ($id === $actorId && (!$newAdmin || $newStatus !== 'active')) {
                throw ValidationException::withMessages(['status'=>'You cannot remove your own platform access or deactivate your own account.']);
            }
            if ($user->is_platform_admin && $user->status === 'active' && (!$newAdmin || $newStatus !== 'active')) {
                $this->ensureAnotherActiveAdmin($id);
            }
            $update = [
                'name'=>trim($data['name']), 'email'=>mb_strtolower(trim($data['email'])),
                'phone'=>$data['phone'] ?? null, 'is_platform_admin'=>$newAdmin,
                'status'=>$newStatus, 'updated_at'=>now(),
            ];
            if (!empty($data['password'])) {
                $update['password']=Hash::make($data['password']);
                $update['password_changed_at']=now();
                $update['remember_token']=null;
            }
            if (mb_strtolower((string)$user->email) !== $update['email']) $update['email_verified_at'] = null;
            $this->users()->where('id',$id)->update($update);
            $this->log('updated', $actorId, $id, ['password_changed'=>!empty($data['password'])]);
        });
    }

    public function verifyEmail(int $id, int $actorId): void
    {
        DB::transaction(function () use ($id,$actorId) {
            $this->get($id);
            $this->users()->where('id',$id)->update(['email_verified_at'=>now(),'updated_at'=>now()]);
            $this->log('email_verified_manually',$actorId,$id);
        });
    }

    public function delete(int $id, int $actorId): void
    {
        DB::transaction(function () use ($id,$actorId) {
            $user=$this->users()->where('id',$id)->lockForUpdate()->first();
            abort_unless($user,404);
            if ($id === $actorId) throw ValidationException::withMessages(['user'=>'You cannot delete your own account.']);
            if ($user->is_platform_admin && $user->status === 'active') $this->ensureAnotherActiveAdmin($id);
            // Do not erase user identities referenced by tenant data or audit records.
            foreach (['tenant_users'=>'user_id','branch_user_assignments'=>'user_id','sys_user_roles'=>'user_id','sys_user_permissions'=>'user_id','audit_logs'=>'actor_user_id','audit_security_events'=>'user_id','sys_approval_limits'=>'user_id','notif_messages'=>'user_id'] as $table=>$column) {
                if (\Illuminate\Support\Facades\Schema::hasTable($table) && DB::table($table)->where($column,$id)->exists()) {
                    throw ValidationException::withMessages(['user'=>'User has related records. Set status to inactive instead of deleting.']);
                }
            }
            $this->users()->where('id',$id)->delete();
            $this->log('deleted',$actorId,$id);
        });
    }

    private function ensureAnotherActiveAdmin(int $excludeId): void
    {
        $exists=$this->users()->where('is_platform_admin',1)->where('status','active')->where('id','!=',$excludeId)->exists();
        if (!$exists) throw ValidationException::withMessages(['is_platform_admin'=>'At least one other active platform administrator is required.']);
    }

    private function log(string $action,int $actorId,int $userId,array $extra=[]): void
    {
        // Platform-wide events cannot be written to tenant-required audit_logs without inventing tenant_id.
        Log::notice('platform.user.'.$action, ['actor_user_id'=>$actorId,'target_user_id'=>$userId]+$extra);
    }
}
