<?php

namespace App\Services\Access;

use App\Models\Access\{SysRole, SysPermission, SysRolePermission, SysUserRole, SysUserPermission, SysApprovalLimit};
use App\Support\TenantAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** Tenant-scoped role, permission, user grant and approval-limit management. */
final class AccessManagementService
{
    public function __construct(private readonly TenantAccess $access) {}
    public function tenantId(): int { return $this->access->id(); }
    // Catalogue codes (config/microfinance_access.php); the retired access.* / settings.approval-limits.*
    // codes are translated to these by the 2026_12_12 migration (see legacy_code_map).
    public function canManage(): bool { return $this->access->canManage('roles.update'); }
    public function canCreateRoles(): bool { return $this->access->canManage('roles.create'); }
    public function canAssignPermissionsToRoles(): bool { return $this->access->canManage('roles.assign_permissions'); }
    public function canManageGrants(): bool { return $this->canAssignRoles() || $this->canGrantPermissions(); }
    public function canAssignRoles(): bool { return $this->access->canManage('users.assign_roles'); }
    public function canGrantPermissions(): bool { return $this->access->canManage('users.grant_permissions'); }
    public function canManageLimits(): bool { return $this->access->canManage('approvals.manage_limits'); }
    public function viewRoles(): void { abort_unless($this->access->canManage('roles.view') || $this->canManage() || $this->canAssignRoles(), 403); }
    public function viewPermissions(): void { abort_unless($this->access->canManage('permissions.view') || $this->canManage() || $this->canGrantPermissions(), 403); }
    public function viewRoleAssignments(): void { abort_unless($this->canAssignRoles() || $this->access->canManage('roles.view'), 403); }
    public function viewGrants(): void { abort_unless($this->canGrantPermissions() || $this->access->canManage('permissions.view'), 403); }
    public function viewLimits(): void { abort_unless($this->canManageLimits() || $this->access->canManage('approvals.view'), 403); }
    public function manageRoles(?SysRole $role = null): void
    {
        $this->access->manage($role ? 'roles.update' : 'roles.create');
        // Changing which permissions a role carries is its own capability.
        $this->access->manage('roles.assign_permissions');
    }
    public function manageGrants(): void { $this->access->manage('users.assign_roles'); }
    public function manageDirectGrants(): void { $this->access->manage('users.grant_permissions'); }
    public function manageLimits(): void { $this->access->manage('approvals.manage_limits'); }

    public function roles() { return SysRole::query()->where('tenant_id',$this->tenantId())->orderBy('name')->get(); }
    public function role(int $id): SysRole { return SysRole::query()->where('tenant_id',$this->tenantId())->findOrFail($id); }
    public function permissions() { return SysPermission::query()->where('code','not like','platform.%')->orderBy('module')->orderBy('code')->get(); }
    public function permission(int $id): SysPermission { return SysPermission::query()->where('code','not like','platform.%')->findOrFail($id); }
    public function limit(int $id): SysApprovalLimit { return SysApprovalLimit::query()->where('tenant_id',$this->tenantId())->findOrFail($id); }
    public function userRole(int $id): SysUserRole { return SysUserRole::query()->where('tenant_id',$this->tenantId())->findOrFail($id); }
    public function userPermission(int $id): SysUserPermission { return SysUserPermission::query()->where('tenant_id',$this->tenantId())->findOrFail($id); }

    public function users()
    {
        return DB::table('tenant_users as tu')->join('sys_users as u','u.id','=','tu.user_id')
            ->where('tu.tenant_id',$this->tenantId())->where('tu.status','active')->where('u.status','active')
            ->orderBy('u.name')->distinct()->get(['u.id','u.name','u.email']);
    }
    public function branches()
    {
        return DB::table('branch_offices')->where('tenant_id',$this->tenantId())->where('status','active')->orderBy('name')->get(['id','name','code']);
    }
    public function member(int $id): object
    {
        $member=DB::table('tenant_users as tu')->join('sys_users as u','u.id','=','tu.user_id')
            ->where('tu.tenant_id',$this->tenantId())->where('tu.user_id',$id)
            ->where('tu.status','active')->where('u.status','active')
            ->select('u.id','u.name','u.email','tu.is_owner')->first();
        if (!$member) throw ValidationException::withMessages(['user_id'=>'Select an active user belonging to this institution.']);
        return $member;
    }
    private function assertAssignedBranch(int $userId, ?int $branchId): void
    {
        if ($branchId !== null && !DB::table('branch_user_assignments')->where('tenant_id',$this->tenantId())
            ->where('user_id',$userId)->where('branch_id',$branchId)->whereNull('ended_at')->exists()) {
            throw ValidationException::withMessages(['branch_id'=>'Assign the user to this branch before granting branch-scoped access.']);
        }
    }
    private function branch(?int $id): void
    {
        if ($id !== null && !DB::table('branch_offices')->where('tenant_id',$this->tenantId())->where('id',$id)->where('status','active')->exists()) {
            throw ValidationException::withMessages(['branch_id'=>'Select an active branch of this institution.']);
        }
    }
    private function requireInnoDB(array $tables): void
    {
        if (!\App\Support\Database\MySqlFamily::is()) return; // SQLite/Postgres have transactional support.
        foreach (array_unique($tables) as $table) {
            $engine=DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',DB::getDatabaseName())->where('TABLE_NAME',$table)->value('ENGINE');
            if (strtolower((string)$engine)!=='innodb') throw new RuntimeException("Convert {$table} to InnoDB before managing access controls.");
        }
    }
    private function audit(string $event,string $table,Model $model,?array $before=null): void
    {
        $this->access->record($event,$table,(int)$model->getKey(),$before,$model->getAttributes());
    }
    private function uniqueRole(string $name,?int $except=null): void
    {
        $q=SysRole::query()->where('tenant_id',$this->tenantId())->where('name',$name);
        if ($except) $q->where('id','!=',$except);
        if ($q->exists()) throw ValidationException::withMessages(['name'=>'A role with this name already exists.']);
    }
    private function validPermissionIds(array $ids): array
    {
        $ids=array_values(array_unique(array_map('intval',$ids)));
        $codes=SysPermission::query()->whereIn('id',$ids)->where('code','not like','platform.%')->pluck('code','id');
        if ($codes->count() !== count($ids)) throw ValidationException::withMessages(['permission_ids'=>'One or more permissions do not exist or are reserved for the platform.']);
        $this->assertDelegable($codes->all(),'permission_ids');
        return $ids;
    }
    /** A non-owner may only hand out institution codes they hold institution-wide themselves (no escalation). */
    private function assertDelegable(array $codes,string $field): void
    {
        if ($this->access->isOwner()) return;
        $resolver=app(PermissionResolver::class);
        $missing=array_values(array_filter($codes,fn($c)=>!$resolver->allowsInstitutionWide($this->tenantId(),(int)auth()->id(),$c)));
        if ($missing) throw ValidationException::withMessages([$field=>'You cannot delegate permissions you do not hold institution-wide: '.implode(', ',array_slice($missing,0,10)).'.']);
    }
    private function assertMutableRole(SysRole $role): void
    {
        if ($role->is_system) throw ValidationException::withMessages(['name'=>'System roles are protected and cannot be modified.']);
    }
    public function roleList(Request $request)
    {
        $data=$request->validate(['q'=>'nullable|string|max:120','scope'=>'nullable|string|max:255','per_page'=>'nullable|in:10,25,50,100']);
        return SysRole::query()->where('tenant_id',$this->tenantId())
            ->when($data['q']??null,fn($q,$s)=>$q->where(fn($b)=>$b->where('name','like',"%{$s}%")->orWhere('description','like',"%{$s}%")))
            ->when($data['scope']??null,fn($q,$s)=>$q->where('scope',$s))
            ->withCount(['sysRolePermissions','sysUserRoles'])->orderBy('name')
            ->paginate((int)($data['per_page']??25))->withQueryString();
    }
    public function saveRole(array $data,?SysRole $role=null): SysRole
    {
        $this->manageRoles($role);
        if ($role) $this->assertMutableRole($role);
        $this->requireInnoDB(['sys_roles','sys_role_permissions']);
        $ids=$this->validPermissionIds($data['permission_ids']??[]);
        if ($role && $role->scope !== $data['scope'] && $role->sysUserRoles()->exists()) {
            throw ValidationException::withMessages(['scope'=>'Revoke existing user role assignments before changing the role scope.']);
        }
        return DB::transaction(function() use ($data,$role,$ids) {
            $this->uniqueRole(trim($data['name']),$role?->id);
            $before=$role?->getAttributes();
            $role??=new SysRole();
            $role->fill(['tenant_id'=>$this->tenantId(),'name'=>trim($data['name']),
                'description'=>$data['description']??null,'scope'=>$data['scope'],'is_system'=>false]);
            $role->save();
            SysRolePermission::query()->where('tenant_id',$this->tenantId())->where('role_id',$role->id)
                ->whereNotIn('permission_id',$ids ?: [0])->delete();
            $existing=SysRolePermission::query()->where('tenant_id',$this->tenantId())->where('role_id',$role->id)->pluck('permission_id')->map(fn($x)=>(int)$x)->all();
            foreach (array_diff($ids,$existing) as $id) SysRolePermission::query()->create(['tenant_id'=>$this->tenantId(),'role_id'=>$role->id,'permission_id'=>$id]);
            $this->audit($before?'role.updated':'role.created','sys_roles',$role,$before);
            return $role;
        },3);
    }
    public function assignRole(array $data): SysUserRole
    {
        $this->manageGrants();
        $this->requireInnoDB(['sys_user_roles','tenant_users','branch_offices']);
        return DB::transaction(function() use($data) {
            $userId=(int)$data['user_id']; $role=$this->role((int)$data['role_id']);
            $this->assertDelegable(DB::table('sys_role_permissions as rp')->join('sys_permissions as p','p.id','=','rp.permission_id')
                ->where('rp.tenant_id',$this->tenantId())->where('rp.role_id',$role->id)->pluck('p.code')->all(),'role_id');
            $member=$this->member($userId);
            if ($userId === (int)auth()->id()) throw ValidationException::withMessages(['user_id'=>'You cannot change your own role assignments.']);
            if ($member->is_owner) throw ValidationException::withMessages(['user_id'=>'Owner role assignments are managed through institution ownership.']);
            $branchId=isset($data['branch_id']) && $data['branch_id']!=='' ? (int)$data['branch_id']:null;
            $this->branch($branchId);
            $this->assertAssignedBranch($userId,$branchId);
            if ($role->scope==='branch' && $branchId===null) throw ValidationException::withMessages(['branch_id'=>'A branch-scoped role requires a branch.']);
            if ($role->scope==='tenant' && $branchId!==null) throw ValidationException::withMessages(['branch_id'=>'Institution-wide roles must not be restricted to a branch.']);
            DB::table('tenant_users')->where('tenant_id',$this->tenantId())->where('user_id',$userId)->lockForUpdate()->first();
            $exists=SysUserRole::query()->where('tenant_id',$this->tenantId())->where('user_id',$userId)->where('role_id',$role->id)
                ->where('branch_id',$branchId)->exists();
            if ($exists) throw ValidationException::withMessages(['role_id'=>'This role is already assigned to the user in this scope.']);
            $assignment=SysUserRole::query()->create(['tenant_id'=>$this->tenantId(),'user_id'=>$userId,'role_id'=>$role->id,
                'branch_id'=>$branchId,'assigned_by'=>auth()->id(),'assigned_at'=>now()]);
            $this->audit('user_role.assigned','sys_user_roles',$assignment);
            return $assignment;
        },3);
    }
    public function revokeRole(SysUserRole $assignment): void
    {
        $this->manageGrants(); $this->requireInnoDB(['sys_user_roles','tenant_users']);
        DB::transaction(function() use($assignment) {
            $assignment=$this->userRole((int)$assignment->id);
            $member=$this->member((int)$assignment->user_id);
            if ($member->is_owner || (int)$assignment->user_id === (int)auth()->id()) throw ValidationException::withMessages(['user_id'=>'Cannot revoke owner access or your own role assignment.']);
            DB::table('tenant_users')->where('tenant_id',$this->tenantId())->where('user_id',$assignment->user_id)->lockForUpdate()->first();
            $before=$assignment->getAttributes();
            $this->access->record('user_role.revoked','sys_user_roles',$assignment->id,$before,null);
            $assignment->delete();
        },3);
    }
    public function assignPermission(array $data): SysUserPermission
    {
        $this->manageDirectGrants();
        $this->requireInnoDB(['sys_user_permissions','tenant_users','branch_offices']);
        return DB::transaction(function() use($data) {
            $userId=(int)$data['user_id']; $member=$this->member($userId);
            if ($userId === (int)auth()->id()) throw ValidationException::withMessages(['user_id'=>'You cannot change your own direct permissions.']);
            if ($member->is_owner) throw ValidationException::withMessages(['user_id'=>'Owner permissions cannot be overridden.']);
            $permission=$this->permission((int)$data['permission_id']);
            if (($data['effect']??null)==='allow') $this->assertDelegable([$permission->code],'permission_id');
            $branchId=isset($data['branch_id']) && $data['branch_id']!=='' ? (int)$data['branch_id']:null;
            $this->branch($branchId);
            $this->assertAssignedBranch($userId,$branchId);
            DB::table('tenant_users')->where('tenant_id',$this->tenantId())->where('user_id',$userId)->lockForUpdate()->first();
            $existing=SysUserPermission::query()->where('tenant_id',$this->tenantId())->where('user_id',$userId)
                ->where('permission_id',$permission->id)->where('branch_id',$branchId)->first();
            if ($existing) throw ValidationException::withMessages(['permission_id'=>'A direct permission rule already exists for this user and scope. Revoke it first.']);
            $grant=SysUserPermission::query()->create(['tenant_id'=>$this->tenantId(),'user_id'=>$userId,
                'permission_id'=>$permission->id,'branch_id'=>$branchId,'effect'=>$data['effect']]);
            $this->audit('user_permission.assigned','sys_user_permissions',$grant);
            return $grant;
        },3);
    }
    public function revokePermission(SysUserPermission $grant): void
    {
        $this->manageDirectGrants(); $this->requireInnoDB(['sys_user_permissions','tenant_users']);
        DB::transaction(function() use($grant) {
            $grant=$this->userPermission((int)$grant->id);
            $member=$this->member((int)$grant->user_id);
            if ($member->is_owner || (int)$grant->user_id === (int)auth()->id()) throw ValidationException::withMessages(['user_id'=>'Cannot revoke owner permissions or your own direct permission.']);
            DB::table('tenant_users')->where('tenant_id',$this->tenantId())->where('user_id',$grant->user_id)->lockForUpdate()->first();
            $this->access->record('user_permission.revoked','sys_user_permissions',$grant->id,$grant->getAttributes(),null);
            $grant->delete();
        },3);
    }
    public function roleAssignments(Request $request)
    {
        $f=$request->validate(['user_id'=>'nullable|integer|min:1','role_id'=>'nullable|integer|min:1','branch_id'=>'nullable|integer|min:1','q'=>'nullable|string|max:120']);
        return SysUserRole::query()->where('sys_user_roles.tenant_id',$this->tenantId())
            ->join('sys_users as u','u.id','=','sys_user_roles.user_id')
            ->join('sys_roles as r',fn($j)=>$j->on('r.id','=','sys_user_roles.role_id')->on('r.tenant_id','=','sys_user_roles.tenant_id'))
            ->leftJoin('branch_offices as b',fn($j)=>$j->on('b.id','=','sys_user_roles.branch_id')->on('b.tenant_id','=','sys_user_roles.tenant_id'))
            ->when($f['user_id']??null,fn($q,$v)=>$q->where('sys_user_roles.user_id',$v))
            ->when($f['role_id']??null,fn($q,$v)=>$q->where('sys_user_roles.role_id',$v))
            ->when($f['branch_id']??null,fn($q,$v)=>$q->where('sys_user_roles.branch_id',$v))
            ->when($f['q']??null,fn($q,$v)=>$q->where(fn($x)=>$x->where('u.name','like',"%{$v}%")->orWhere('r.name','like',"%{$v}%")))
            ->select('sys_user_roles.*','u.name as user_name','u.email as user_email','r.name as role_name','r.scope as role_scope','b.name as branch_name')
            ->orderByDesc('sys_user_roles.assigned_at')->paginate(25)->withQueryString();
    }
    public function directGrants(Request $request)
    {
        $f=$request->validate(['user_id'=>'nullable|integer|min:1','q'=>'nullable|string|max:120']);
        return SysUserPermission::query()->where('sys_user_permissions.tenant_id',$this->tenantId())
            ->join('sys_users as u','u.id','=','sys_user_permissions.user_id')
            ->join('sys_permissions as p','p.id','=','sys_user_permissions.permission_id')
            ->leftJoin('branch_offices as b',fn($j)=>$j->on('b.id','=','sys_user_permissions.branch_id')->on('b.tenant_id','=','sys_user_permissions.tenant_id'))
            ->when($f['user_id']??null,fn($q,$v)=>$q->where('sys_user_permissions.user_id',$v))
            ->when($f['q']??null,fn($q,$v)=>$q->where(fn($x)=>$x->where('u.name','like',"%{$v}%")->orWhere('p.code','like',"%{$v}%")))
            ->select('sys_user_permissions.*','u.name as user_name','p.code as permission_code','p.module as permission_module','b.name as branch_name')
            ->orderByDesc('sys_user_permissions.id')->paginate(25)->withQueryString();
    }
    public function limitList(Request $request)
    {
        $f=$request->validate(['q'=>'nullable|string|max:120','active'=>'nullable|in:all,1,0','per_page'=>'nullable|in:10,25,50,100']);
        return SysApprovalLimit::query()->where('tenant_id',$this->tenantId())->with(['role','user'])
            ->when($f['q']??null,fn($q,$s)=>$q->where(fn($b)=>$b->where('transaction_type','like',"%{$s}%")->orWhere('currency_code','like',"%{$s}%")))
            ->when(isset($f['active']) && $f['active']!=='all',fn($q)=>$q->where('active',(bool)$f['active']))
            ->orderByDesc('id')->paginate((int)($f['per_page']??25))->withQueryString();
    }
    public function saveLimit(array $data,?SysApprovalLimit $limit=null): SysApprovalLimit
    {
        $this->manageLimits(); $this->requireInnoDB(['sys_approval_limits']);
        return DB::transaction(function() use($data,$limit) {
            $roleId=isset($data['role_id']) && $data['role_id']!==''?(int)$data['role_id']:null;
            $userId=isset($data['user_id']) && $data['user_id']!==''?(int)$data['user_id']:null;
            if (($roleId===null)==($userId===null)) throw ValidationException::withMessages(['role_id'=>'Select exactly one target: a role or a user.']);
            if ($roleId!==null) $this->role($roleId);
            if ($userId!==null) $this->member($userId);
            $duplicate=SysApprovalLimit::query()->where('tenant_id',$this->tenantId())
                ->where('role_id',$roleId)->where('user_id',$userId)
                ->where('transaction_type',$data['transaction_type'])->where('currency_code',strtoupper($data['currency_code']))
                ->when($limit,fn($q)=>$q->where('id','!=',$limit->id))->exists();
            if ($duplicate) throw ValidationException::withMessages(['transaction_type'=>'A limit for this target, transaction type and currency already exists.']);
            $before=$limit?->getAttributes();
            $limit??=new SysApprovalLimit();
            $limit->fill(['tenant_id'=>$this->tenantId(),'role_id'=>$roleId,'user_id'=>$userId,
                'transaction_type'=>trim($data['transaction_type']),'currency_code'=>strtoupper($data['currency_code']),
                'maximum_amount'=>$data['maximum_amount'],'active'=>(bool)($data['active']??false)]);
            $limit->save(); $this->audit($before?'approval_limit.updated':'approval_limit.created','sys_approval_limits',$limit,$before);
            return $limit;
        },3);
    }
    public function deleteLimit(SysApprovalLimit $limit): void
    {
        $this->manageLimits(); $this->requireInnoDB(['sys_approval_limits']);
        DB::transaction(function() use($limit) {
            $limit=$this->limit($limit->id);
            $this->access->record('approval_limit.deleted','sys_approval_limits',$limit->id,$limit->getAttributes(),null);
            $limit->delete();
        },3);
    }
}
