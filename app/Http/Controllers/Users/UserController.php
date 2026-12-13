<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\System\SysUser;
use App\Models\Tenancy\TenantUser;
use App\Models\Access\BranchOffice;
use App\Models\Access\BranchUserAssignment;
use App\Models\Access\SysRole;
use App\Models\Access\SysUserRole;
use App\Support\TenantAccess;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access
    ) {}

    /**
     * Display institution users.
     */
    public function index(Request $request): View
    {
        $this->access->manage('users.view');

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $tenantId = $this->access->id();

        $query = TenantUser::query()
            ->with('user')
            ->where('tenant_id', $tenantId);

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where(function ($q) use ($search) {
                $q->where('employee_number', 'like', "%{$search}%")
                    ->orWhere('job_title', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $users = $query
            ->orderByDesc('id')
            ->paginate(24)
            ->withQueryString();

        return view('users.index', compact('users'));
    }

    /**
     * Show user registration form.
     */
    public function create(): View
    {
        $this->access->manage('users.create');

        return view('users.create', [
            'branches' => $this->availableBranches(),
            'roles' => $this->availableRoles(),
            'formAction' => route('users.store'),
            'formMethod' => 'POST',
        ]);
    }

    /**
     * Register a user and assign institution membership.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('users.create');

        $data = $this->validateUser($request);
        $tenantId = $this->access->id();

        $membership = DB::transaction(function () use ($data, $tenantId) {
            if (($data['status'] ?? null) === 'active') app(\App\Services\Platform\PlanQuota::class)->assertCanAdd($tenantId, 'users');
            $user = User::create([
                'uuid' => (string) Str::uuid(),
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'status' => 'active',
                'is_platform_admin' => false,
            ]);

            $membership = TenantUser::create([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'employee_number' => $data['employee_number'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'status' => $data['status'],
                'is_owner' => false,
                'joined_at' => now()->toDateString(),
            ]);

            $this->assignBranch($user->id, (int) $data['branch_id']);
            $this->assignRole($user->id, (int) $data['role_id']);

            return $membership;
        });

        return redirect()
            ->route('users.show', $membership->id)
            ->with('success', 'User registered successfully.');
    }

    /**
     * Display user details.
     */
    public function show(string $id): View
    {
        $this->access->manage('users.view');

        $membership = $this->findMembership($id);
        $record = $membership->user;

        abort_unless($record, 404);

        $tenantId = $this->access->id();

        $branches = BranchUserAssignment::query()
            ->with('branch')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $record->id)
            ->whereNull('ended_at')
            ->whereHas('branch', fn ($q) => $q->where('tenant_id', $tenantId))
            ->get()
            ->pluck('branch')
            ->filter()
            ->values();

        $roles = SysUserRole::query()
            ->with('role')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $record->id)
            ->whereHas('role', fn ($q) => $q->where('tenant_id', $tenantId))
            ->get()
            ->pluck('role')
            ->filter()
            ->values();

        return view('users.show', compact(
            'record',
            'membership',
            'branches',
            'roles'
        ) + $this->accessRights($tenantId, (int) $record->id, (bool) $membership->is_owner));
    }

    /**
     * Phase 9F: the "Access rights" panel of a user's page. Role assignments and direct allow/deny rules with their
     * revoke actions, the forms to grant more, and the effective permissions (what PermissionResolver allows, and
     * where). Granting and revoking go through AccessManagementService, which enforces every rule (delegation,
     * owner and self protection, branch scope).
     *
     * @return array<string, mixed>
     */
    private function accessRights(int $tenantId, int $userId, bool $isOwner): array
    {
        $manager = app(\App\Services\Access\AccessManagementService::class);
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        $branchNames = DB::table('branch_offices')->where('tenant_id', $tenantId)->pluck('name', 'id')->all();

        $assignments = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', fn ($j) => $j->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id'))
            ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->orderBy('r.name')->get(['ur.id', 'ur.branch_id', 'ur.assigned_at', 'r.name', 'r.scope']);
        $overrides = DB::table('sys_user_permissions as up')
            ->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
            ->where('up.tenant_id', $tenantId)->where('up.user_id', $userId)
            ->orderBy('p.code')->get(['up.id', 'up.effect', 'up.branch_id', 'p.code', 'p.description']);

        $effective = [];
        foreach (array_keys($resolver->abilities($tenantId, $userId)) as $code) {
            if ($resolver->allowsInstitutionWide($tenantId, $userId, $code)) {
                $where = 'All branches';
            } else {
                $where = implode(', ', array_map(fn ($id) => $branchNames[$id] ?? ('Branch #' . $id), $resolver->branchIdsFor($tenantId, $userId, $code)));
            }
            $effective[explode('.', $code)[0]][$code] = $where;
        }
        ksort($effective);

        $self = (int) auth()->id() === $userId;
        return [
            'accessIsOwner' => $isOwner,
            'accessAssignments' => $assignments,
            'accessOverrides' => $overrides,
            'accessEffective' => $effective,
            'accessBranchNames' => $branchNames,
            'accessUserBranches' => DB::table('branch_user_assignments')->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->whereNull('ended_at')->pluck('branch_id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
            'accessRoles' => $manager->roles(),
            'accessPermissions' => $manager->permissions(),
            'accessCanAssignRoles' => !$self && !$isOwner && $manager->canAssignRoles(),
            'accessCanGrant' => !$self && !$isOwner && $manager->canGrantPermissions(),
            'accessIsSelf' => $self,
        ];
    }

    /**
     * Show user edit form.
     */
    public function edit(int $id): View
    {
        $this->access->manage('users.update');

        $membership = $this->findMembership($id);
        $record = $membership->user;

        abort_unless($record, 404);

        $tenantId = $this->access->id();

        $assignedBranchId = BranchUserAssignment::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $record->id)
            ->whereNull('ended_at')
            ->where('is_primary', true)
            ->value('branch_id');

        $assignedRoleId = SysUserRole::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $record->id)
            ->value('role_id');

        return view('users.edit', [
            'record' => $record,
            'membership' => $membership,
            'branches' => $this->availableBranches(),
            'roles' => $this->availableRoles(),
            'assignedBranchId' => $assignedBranchId,
            'assignedRoleId' => $assignedRoleId,
            'formAction' => route('users.update', $membership->id),
            'formMethod' => 'PUT',
        ]);
    }

   
    /**
     * Update user and institution membership.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $this->access->manage('users.update');
    
        $membership = $this->findMembership($id);
        $user = $membership->user;
    
        abort_unless($user, 404);
    
        // Exclude the current user and membership from uniqueness checks.
        $data = $this->validateUserUpdate($request, $user, $membership);
    
        if ($membership->is_owner && $data['status'] !== 'active') {
            throw ValidationException::withMessages([
                'status' => 'The institution owner cannot be deactivated.',
            ]);
        }
    
        DB::transaction(function () use ($user, $membership, $data) {
            // D-40: reactivating a staff member counts as adding an active user.
            if ($membership->status !== 'active' && $data['status'] === 'active') {
                app(\App\Services\Platform\PlanQuota::class)->assertCanAdd((int) $membership->tenant_id, 'users');
            }
            $userData = [
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
            ];
    
            if (!empty($data['password'])) {
                $userData['password'] = $data['password'];
            }
    
            $user->update($userData);
    
            $membership->update([
                'employee_number' => $data['employee_number'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'status' => $data['status'],
            ]);
    
            $this->assignBranch($user->id, (int) $data['branch_id']);
    
            if (!$membership->is_owner) {
                $this->assignRole($user->id, (int) $data['role_id']);
            }
        });
    
        return redirect()
            ->route('users.show', $membership->id)
            ->with('success', 'User updated successfully.');
    }


    /**
     * Remove user from the current institution.
     * Preserve the global user account.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->access->manage('users.delete');

        $membership = $this->findMembership($id);

        if ($membership->is_owner) {
            throw ValidationException::withMessages([
                'user' => 'The institution owner cannot be removed.',
            ]);
        }

        if ((int) $membership->user_id === (int) $request->user()->getAuthIdentifier()) {
            throw ValidationException::withMessages([
                'user' => 'You cannot remove your own institution membership.',
            ]);
        }

        DB::transaction(function () use ($membership) {
            $tenantId = $this->access->id();

            BranchUserAssignment::query()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $membership->user_id)
                ->delete();

            SysUserRole::query()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $membership->user_id)
                ->delete();

            $membership->delete();
        });

        return redirect()
            ->route('users.index')
            ->with('success', 'User removed from the institution successfully.');
    }

    /**
     * Find membership belonging to the current institution.
     */
    private function findMembership(int $id): TenantUser
    {
        return TenantUser::query()
            ->with('user')
            ->where('tenant_id', $this->access->id())
            ->findOrFail($id);
    }

    /**
     * Retrieve active branches belonging to the current institution.
     */
    private function availableBranches()
    {
        return BranchOffice::query()
            ->where('tenant_id', $this->access->id())
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);
    }

    /**
     * Retrieve assignable institution roles.
     */
    private function availableRoles()
    {
        return SysRole::query()
            ->where('tenant_id', $this->access->id())
            ->whereNotIn('name', [
                'platform_admin',
                'super_admin',
                'tenant_owner',
            ])
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Validate user registration and updates.
     */
    private function validateUser(
        Request $request,
        ?User $user = null,
        ?TenantUser $membership = null
    ): array {
        $tenantId = $this->access->id();

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('sys_users', 'email')->ignore($user?->id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'employee_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('tenant_users', 'employee_number')
                    ->where('tenant_id', $tenantId)
                    ->ignore($membership?->id),
            ],
            'job_title' => ['nullable', 'string', 'max:50'],
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branch_offices', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active'),
            ],
            'role_id' => [
                'required',
                'integer',
                Rule::exists('sys_roles', 'id')
                    ->where('tenant_id', $tenantId)
                    ->whereNotIn('name', [
                        'platform_admin',
                        'super_admin',
                        'tenant_owner',
                    ]),
            ],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => [
                $user ? 'nullable' : 'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);
    }
    
    
    private function validateUserUpdate(
        Request $request,
        ?SysUser $user = null,
        ?TenantUser $membership = null
    ): array {
        $tenantId = $this->access->id();
    
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
    
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('sys_users', 'email')
                    ->ignore($user?->id),
            ],
    
            'phone' => ['nullable', 'string', 'max:30'],
    
            'employee_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('tenant_users', 'employee_number')
                    ->where('tenant_id', $tenantId)
                    ->ignore($membership?->id),
            ],
    
            'job_title' => ['nullable', 'string', 'max:50'],
    
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branch_offices', 'id')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active'),
            ],
    
            'role_id' => [
                'required',
                'integer',
                Rule::exists('sys_roles', 'id')
                    ->where('tenant_id', $tenantId)
                    ->whereNotIn('name', [
                        'platform_admin',
                        'super_admin',
                        'tenant_owner',
                    ]),
            ],
    
            'status' => ['required', Rule::in(['active', 'inactive'])],
    
            'password' => [
                $user ? 'nullable' : 'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);
    }

    /**
     * Assign or update user's primary branch.
     */
    private function assignBranch(int $userId, int $branchId): void
    {
        $tenantId = $this->access->id();

        $current = BranchUserAssignment::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->whereNull('ended_at')
            ->where('is_primary', true)
            ->first();

        if ($current && (int) $current->branch_id === $branchId) {
            return;
        }

        BranchUserAssignment::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->whereNull('ended_at')
            ->where('is_primary', true)
            ->update([
                'ended_at' => now(),
                'is_primary' => false,
            ]);

        BranchUserAssignment::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'branch_id' => $branchId,
            'is_primary' => true,
            'assigned_at' => now(),
        ]);
    }

    /**
     * Assign institution role.
     */
    private function assignRole(int $userId, int $roleId): void
    {
        $tenantId = $this->access->id();

        $existing = SysUserRole::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->pluck('role_id');

        if ($existing->count() === 1 && (int) $existing->first() === $roleId) {
            return;
        }

        SysUserRole::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->delete();

        SysUserRole::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'role_id' => $roleId,
            'assigned_at' => now(),
        ]);
    }
}
