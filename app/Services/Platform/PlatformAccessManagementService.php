<?php

declare(strict_types=1);

namespace App\Services\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Central, fail-closed platform-owner authorization and tenant-scoped access writes.
 * All writes use the existing sys_* authorization tables; no global Spatie grants
 * are used to authorize a tenant operation.
 */
final class PlatformAccessManagementService
{
    public function assertOwner(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && is_numeric($user->getAuthIdentifier()), 403);
        $actor = (int) $user->getAuthIdentifier();
        $admin = DB::table('sys_users')->where('id', $actor)->where('is_platform_admin', 1);
        if (Schema::hasColumn('sys_users', 'status')) {
            $admin->where('status', 'active');
        }
        abort_unless($admin->exists(), 403, 'Platform administrator account required.');

        $ids = array_map('intval', config('platform_access.owner_user_ids', []));
        if (in_array($actor, $ids, true)) {
            return $actor;
        }

        // Optional Spatie-style owner role; must be assigned to the *platform*
        // user model, not to a tenant membership. No ordinary platform admin bypass.
        if (Schema::hasTable('roles') && Schema::hasTable('model_has_roles')) {
            $morph = method_exists($user, 'getMorphClass') ? $user->getMorphClass() : get_class($user);
            $role = DB::table('model_has_roles as m')
                ->join('roles as r', 'r.id', '=', 'm.role_id')
                ->where('m.model_id', $actor)
                ->where('m.model_type', $morph)
                ->where('r.guard_name', config('platform_access.permission_guard', 'web'))
                ->whereIn('r.name', config('platform_access.owner_role_names', []));
            if ($role->exists()) {
                return $actor;
            }
        }
        abort(403, 'Only the platform owner can manage institution access.');
    }

    public function tenant(int $tenantId): object
    {
        $tenant = DB::table('tenant_institutions')->where('id', $tenantId)->first();
        abort_unless($tenant, 404, 'Institution not found.');
        return $tenant;
    }

    public function member(int $tenantId, int $userId, bool $active = true): object
    {
        $query = DB::table('tenant_users')->where('tenant_id', $tenantId)->where('user_id', $userId);
        if ($active) {
            $query->where('status', 'active');
        }
        $member = $query->first();
        abort_unless($member, 404, 'Active institution membership not found.');
        return $member;
    }

    public function role(int $tenantId, int $roleId): object
    {
        $role = DB::table('sys_roles')->where('tenant_id', $tenantId)->where('id', $roleId)->first();
        abort_unless($role, 404, 'Institution role not found.');
        return $role;
    }

    public function branch(int $tenantId, int $branchId): object
    {
        $branch = DB::table('branch_offices')->where('tenant_id', $tenantId)->where('id', $branchId)->first();
        abort_unless($branch, 404, 'Branch does not belong to this institution.');
        return $branch;
    }

    public function scopes(): array
    {
        return [
            (string) config('platform_access.tenant_role_scope', 'institution'),
            (string) config('platform_access.branch_role_scope', 'branch'),
        ];
    }

    public function availablePermissions()
    {
        // A tenant role can NEVER receive a platform-level permission.
        return DB::table('sys_permissions')
            ->where('code', 'not like', 'platform.%')
            ->orderBy('module')->orderBy('code')
            ->get(['id', 'code', 'module', 'description']);
    }

    public function createRole(int $tenantId, array $data, int $actor): int
    {
        $this->tenant($tenantId);
        $this->assertRoleNameAvailable($tenantId, $data['name']);
        $this->assertScope($data['scope']);
        return DB::transaction(function () use ($tenantId, $data, $actor): int {
            $id = DB::table('sys_roles')->insertGetId([
                'tenant_id' => $tenantId, 'name' => trim($data['name']),
                'description' => $data['description'] ?? null,
                'scope' => $data['scope'], 'is_system' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->syncRolePermissionsInternal($tenantId, (int) $id, $data['permissions'] ?? []);
            $this->audit('role.created', $actor, $tenantId, ['role_id' => $id]);
            return (int) $id;
        });
    }

    public function updateRole(int $tenantId, int $roleId, array $data, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $roleId, $data, $actor): void {
            $role = DB::table('sys_roles')->where('tenant_id', $tenantId)->where('id', $roleId)->lockForUpdate()->first();
            abort_unless($role, 404);
            if ((int) $role->is_system === 1) {
                throw ValidationException::withMessages(['name' => 'System role name and scope are protected. You may edit its permission grants separately.']);
            }
            $this->assertScope($data['scope']);
            $this->assertRoleNameAvailable($tenantId, $data['name'], $roleId);
            $existingAssignments = DB::table('sys_user_roles')->where('tenant_id', $tenantId)->where('role_id', $roleId)->exists();
            if ($existingAssignments && $role->scope !== $data['scope']) {
                throw ValidationException::withMessages(['scope' => 'Remove existing role assignments before changing its scope.']);
            }
            DB::table('sys_roles')->where('tenant_id', $tenantId)->where('id', $roleId)->update([
                'name' => trim($data['name']), 'description' => $data['description'] ?? null,
                'scope' => $data['scope'], 'updated_at' => now(),
            ]);
            $this->syncRolePermissionsInternal($tenantId, $roleId, $data['permissions'] ?? []);
            $this->audit('role.updated', $actor, $tenantId, ['role_id' => $roleId]);
        });
    }

    public function syncRolePermissions(int $tenantId, int $roleId, array $permissionIds, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $roleId, $permissionIds, $actor): void {
            $this->role($tenantId, $roleId);
            $this->syncRolePermissionsInternal($tenantId, $roleId, $permissionIds);
            $this->audit('role.permissions_synced', $actor, $tenantId, ['role_id' => $roleId, 'permission_ids' => $permissionIds]);
        });
    }

    private function syncRolePermissionsInternal(int $tenantId, int $roleId, array $permissionIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $permissionIds)));
        $valid = $ids === [] ? [] : $this->availablePermissions()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($valid) !== count($ids)) {
            throw ValidationException::withMessages(['permissions' => 'One or more permissions are invalid or platform-only.']);
        }
        DB::table('sys_role_permissions')->where('tenant_id', $tenantId)->where('role_id', $roleId)
            ->whereNotIn('permission_id', $ids ?: [-1])->delete();
        $existing = DB::table('sys_role_permissions')->where('tenant_id', $tenantId)->where('role_id', $roleId)
            ->pluck('permission_id')->map(fn ($id) => (int) $id)->all();
        foreach (array_diff($ids, $existing) as $id) {
            DB::table('sys_role_permissions')->insert([
                'tenant_id' => $tenantId, 'role_id' => $roleId, 'permission_id' => $id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function deleteRole(int $tenantId, int $roleId, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $roleId, $actor): void {
            $role = DB::table('sys_roles')->where('tenant_id', $tenantId)->where('id', $roleId)->lockForUpdate()->first();
            abort_unless($role, 404);
            if ((int) $role->is_system === 1) {
                throw ValidationException::withMessages(['role' => 'System roles cannot be deleted.']);
            }
            if (DB::table('sys_user_roles')->where('tenant_id', $tenantId)->where('role_id', $roleId)->exists()) {
                throw ValidationException::withMessages(['role' => 'Unassign this role from users before deleting it.']);
            }
            DB::table('sys_role_permissions')->where('tenant_id', $tenantId)->where('role_id', $roleId)->delete();
            DB::table('sys_roles')->where('tenant_id', $tenantId)->where('id', $roleId)->delete();
            $this->audit('role.deleted', $actor, $tenantId, ['role_id' => $roleId]);
        });
    }

    public function assignRole(int $tenantId, int $userId, int $roleId, ?int $branchId, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $userId, $roleId, $branchId, $actor): void {
            $this->tenant($tenantId);
            $this->member($tenantId, $userId);
            $role = $this->role($tenantId, $roleId);
            $tenantScope = (string) config('platform_access.tenant_role_scope', 'institution');
            $branchScope = (string) config('platform_access.branch_role_scope', 'branch');
            if ($role->scope === $tenantScope && $branchId !== null) {
                throw ValidationException::withMessages(['branch_id' => 'Institution-level roles must not specify a branch.']);
            }
            if ($role->scope === $branchScope) {
                if ($branchId === null) {
                    throw ValidationException::withMessages(['branch_id' => 'Select a branch for this role.']);
                }
                $this->branch($tenantId, $branchId);
                $this->assertActiveBranchAssignment($tenantId, $userId, $branchId);
            }
            if (!in_array($role->scope, [$tenantScope, $branchScope], true)) {
                throw ValidationException::withMessages(['role_id' => 'Unsupported role scope.']);
            }
            if ($role->name === 'Institution Owner') {
                throw ValidationException::withMessages(['role_id' => 'Use the dedicated institution ownership control to grant or remove the owner role.']);
            }
            $q = DB::table('sys_user_roles')->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('role_id', $roleId)->where('branch_id', $branchId);
            if (!$q->exists()) {
                DB::table('sys_user_roles')->insert([
                    'tenant_id' => $tenantId, 'user_id' => $userId, 'role_id' => $roleId,
                    'branch_id' => $branchId, 'assigned_by' => $actor,
                    'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->audit('user.role_assigned', $actor, $tenantId, compact('userId', 'roleId', 'branchId'));
            }
        });
    }

    public function revokeRole(int $tenantId, int $userId, int $assignmentId, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $userId, $assignmentId, $actor): void {
            $assignment = DB::table('sys_user_roles as ur')->join('sys_roles as r', function ($join) {
                $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
            })->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
                ->where('ur.id', $assignmentId)->select('ur.*', 'r.name as role_name')->lockForUpdate()->first();
            abort_unless($assignment, 404);
            if ($assignment->role_name === 'Institution Owner') {
                throw ValidationException::withMessages(['role' => 'Use the dedicated ownership control to revoke owner access.']);
            }
            DB::table('sys_user_roles')->where('tenant_id', $tenantId)->where('user_id', $userId)->where('id', $assignmentId)->delete();
            $this->audit('user.role_revoked', $actor, $tenantId, ['assignment_id' => $assignmentId, 'user_id' => $userId]);
        });
    }

    public function setOwner(int $tenantId, int $userId, bool $owner, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $userId, $owner, $actor): void {
            // Serialize ownership changes for the entire institution to protect
            // against concurrent removal of its last two owners.
            DB::table('tenant_institutions')->where('id', $tenantId)->lockForUpdate()->first();
            $member = DB::table('tenant_users')->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->lockForUpdate()->first();
            abort_unless($member, 404);
            if ($member->status !== 'active') {
                throw ValidationException::withMessages(['owner' => 'Only active institution members may be owners.']);
            }
            $role = DB::table('sys_roles')->where('tenant_id', $tenantId)->where('name', 'Institution Owner')->first();
            if (!$role || $role->scope !== config('platform_access.tenant_role_scope', 'institution')) {
                throw ValidationException::withMessages(['owner' => 'Seed the institution-level Institution Owner role before changing ownership.']);
            }
            if (!$owner && (int) $member->is_owner === 1) {
                $others = DB::table('tenant_users')->where('tenant_id', $tenantId)->where('status', 'active')
                    ->where('is_owner', 1)->where('user_id', '!=', $userId)->count();
                if ($others === 0) {
                    throw ValidationException::withMessages(['owner' => 'Cannot remove the last active institution owner.']);
                }
            }
            DB::table('tenant_users')->where('id', $member->id)->where('tenant_id', $tenantId)
                ->update(['is_owner' => $owner ? 1 : 0, 'updated_at' => now()]);
            $assignment = DB::table('sys_user_roles')->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('role_id', $role->id)->whereNull('branch_id');
            if ($owner && !$assignment->exists()) {
                DB::table('sys_user_roles')->insert([
                    'tenant_id' => $tenantId, 'user_id' => $userId, 'role_id' => $role->id,
                    'branch_id' => null, 'assigned_by' => $actor, 'assigned_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif (!$owner) {
                $assignment->delete();
            }
            $this->audit($owner ? 'owner.granted' : 'owner.revoked', $actor, $tenantId, ['user_id' => $userId]);
        });
    }

    public function setDirectPermission(int $tenantId, int $userId, int $permissionId, string $effect, ?int $branchId, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $userId, $permissionId, $effect, $branchId, $actor): void {
            $this->member($tenantId, $userId);
            if (!in_array($effect, ['allow', 'deny'], true)) {
                throw ValidationException::withMessages(['effect' => 'Effect must be allow or deny.']);
            }
            $permission = $this->availablePermissions()->firstWhere('id', $permissionId);
            if (!$permission) {
                throw ValidationException::withMessages(['permission_id' => 'Invalid or platform-only permission.']);
            }
            if ($branchId !== null) {
                $this->branch($tenantId, $branchId);
                $this->assertActiveBranchAssignment($tenantId, $userId, $branchId);
            }
            $query = DB::table('sys_user_permissions')->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('permission_id', $permissionId)->where('branch_id', $branchId);
            $existing = $query->first();
            if ($existing) {
                $query->update(['effect' => $effect, 'updated_at' => now()]);
            } else {
                DB::table('sys_user_permissions')->insert([
                    'tenant_id' => $tenantId, 'user_id' => $userId, 'permission_id' => $permissionId,
                    'effect' => $effect, 'branch_id' => $branchId,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->audit('user.permission_override', $actor, $tenantId, compact('userId', 'permissionId', 'effect', 'branchId'));
        });
    }

    public function revokeDirectPermission(int $tenantId, int $userId, int $grantId, int $actor): void
    {
        $count = DB::table('sys_user_permissions')->where('tenant_id', $tenantId)->where('user_id', $userId)->where('id', $grantId)->delete();
        abort_unless($count > 0, 404);
        $this->audit('user.permission_override_removed', $actor, $tenantId, ['user_id' => $userId, 'grant_id' => $grantId]);
    }

    public function assignBranch(int $tenantId, int $userId, int $branchId, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $userId, $branchId, $actor): void {
            $this->member($tenantId, $userId);
            $this->branch($tenantId, $branchId);
            $exists = DB::table('branch_user_assignments')->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('branch_id', $branchId)->whereNull('ended_at')->exists();
            if ($exists) {
                throw ValidationException::withMessages(['branch_id' => 'User is already assigned to this branch.']);
            }
            DB::table('branch_user_assignments')->insert([
                'tenant_id' => $tenantId, 'user_id' => $userId, 'branch_id' => $branchId,
                'is_primary' => 0, 'assigned_at' => now(), 'ended_at' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit('user.branch_assigned', $actor, $tenantId, compact('userId', 'branchId'));
        });
    }

    public function endBranch(int $tenantId, int $userId, int $assignmentId, int $actor): void
    {
        DB::transaction(function () use ($tenantId, $userId, $assignmentId, $actor): void {
            $assignment = DB::table('branch_user_assignments')->where('tenant_id', $tenantId)
                ->where('user_id', $userId)->where('id', $assignmentId)->whereNull('ended_at')
                ->lockForUpdate()->first();
            abort_unless($assignment, 404);
            // Prevent orphaned branch-specific role grants and direct overrides.
            DB::table('sys_user_roles')->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('branch_id', $assignment->branch_id)->delete();
            DB::table('sys_user_permissions')->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('branch_id', $assignment->branch_id)->delete();
            DB::table('branch_user_assignments')->where('id', $assignmentId)->where('tenant_id', $tenantId)
                ->update(['ended_at' => now(), 'is_primary' => 0, 'updated_at' => now()]);
            $this->audit('user.branch_ended', $actor, $tenantId, ['user_id' => $userId, 'assignment_id' => $assignmentId]);
        });
    }

    private function assertActiveBranchAssignment(int $tenantId, int $userId, int $branchId): void
    {
        $assigned = DB::table('branch_user_assignments')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('branch_id', $branchId)->whereNull('ended_at')->exists();
        if (!$assigned) {
            throw ValidationException::withMessages(['branch_id' => 'Assign the user to this branch before granting branch-level access.']);
        }
    }

    private function assertScope(string $scope): void
    {
        if (!in_array($scope, $this->scopes(), true)) {
            throw ValidationException::withMessages(['scope' => 'Invalid role scope.']);
        }
    }

    private function assertRoleNameAvailable(int $tenantId, string $name, ?int $except = null): void
    {
        $query = DB::table('sys_roles')->where('tenant_id', $tenantId)->where('name', trim($name));
        if ($except !== null) {
            $query->where('id', '!=', $except);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['name' => 'This role already exists for the institution.']);
        }
        if (trim($name) === 'Institution Owner') {
            throw ValidationException::withMessages(['name' => 'Institution Owner is a protected system role.']);
        }
    }

    private function audit(string $action, int $actor, int $tenantId, array $details): void
    {
        Log::notice('platform.access.' . $action, [
            'actor_user_id' => $actor, 'tenant_id' => $tenantId,
            'details' => $details,
        ]);
    }
}
