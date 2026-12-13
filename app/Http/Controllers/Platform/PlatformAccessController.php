<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformAccessManagementService;
use App\Services\Platform\TenantEffectivePermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PlatformAccessController extends Controller
{
    public function __construct(
        private readonly PlatformAccessManagementService $access,
        private readonly TenantEffectivePermissionService $effectivePermissions
    ) {}

    private function id(string $value): int
    {
        abort_unless(ctype_digit($value), 404);
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_unless($id !== false, 404);
        return $id;
    }

    private function actor(Request $request): int
    {
        return $this->access->assertOwner($request, $request->isMethodSafe() ? 'platform.access.view' : 'platform.access.manage');
    }

    public function index(Request $request): View
    {
        $this->actor($request);
        $search = trim((string) $request->query('search', ''));
        abort_if(mb_strlen($search) > 100, 422);
        $tenants = DB::table('tenant_institutions as t')
            ->select('t.id', 't.legal_name', 't.code', 't.status')
            ->selectSub(DB::table('tenant_users as m')->selectRaw('count(*)')
                ->whereColumn('m.tenant_id', 't.id')->where('m.status', 'active'), 'users_count')
            ->selectSub(DB::table('sys_roles as r')->selectRaw('count(*)')
                ->whereColumn('r.tenant_id', 't.id'), 'roles_count')
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('t.legal_name', 'like', '%' . $search . '%')
                    ->orWhere('t.code', 'like', '%' . $search . '%');
            }))
            ->orderBy('t.legal_name')->paginate(20)->withQueryString();
        // Phase 9F: find a person across institutions and open their access page in one step.
        $person = trim((string) $request->query('user', ''));
        abort_if(mb_strlen($person) > 100, 422);
        $people = $person === '' ? collect() : DB::table('tenant_users as m')
            ->join('sys_users as u', 'u.id', '=', 'm.user_id')
            ->join('tenant_institutions as t', 't.id', '=', 'm.tenant_id')
            ->where(fn ($w) => $w->where('u.name', 'like', '%' . $person . '%')->orWhere('u.email', 'like', '%' . $person . '%'))
            ->select('m.tenant_id', 'm.user_id', 'm.status', 'm.is_owner', 'm.job_title', 'u.name', 'u.email', 't.legal_name', 't.code')
            ->orderBy('u.name')->orderBy('t.legal_name')->limit(50)->get();
        $roleNames = $people->isEmpty() ? collect() : DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', fn ($j) => $j->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id'))
            ->whereIn('ur.user_id', $people->pluck('user_id')->unique()->all())
            ->orderBy('r.name')->get(['ur.tenant_id', 'ur.user_id', 'r.name'])
            ->groupBy(fn ($row) => $row->tenant_id . ':' . $row->user_id)
            ->map(fn ($rows) => $rows->pluck('name')->unique()->values()->all());
        return view('platform.access.index', compact('tenants', 'search', 'person', 'people', 'roleNames'));
    }

    /**
     * Phase 9F: every role and permission the system has, in one place. Platform roles (decision D-5) with their
     * codes and holders, the institution role templates every institution is provisioned with, and the permission
     * catalogue by module with the roles that include each code.
     */
    public function catalogue(Request $request): View
    {
        $this->actor($request);
        $catalogue = \App\Support\Seeders\PermissionCatalogue::all();
        $platformRoles = [];
        foreach (\App\Services\Access\PlatformPermissionResolver::definitions() as $name => $codes) {
            $platformRoles[$name] = ['codes' => $codes, 'holders' => collect()];
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('model_has_roles')) {
            DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')
                ->join('sys_users as u', 'u.id', '=', 'm.model_id')
                ->whereIn('m.model_type', [\App\Models\User::class, \App\Models\System\SysUser::class])
                ->where('r.name', 'like', 'Platform %')
                ->orderBy('u.name')->get(['r.name as role', 'u.id', 'u.name', 'u.email', 'u.status', 'u.is_platform_admin'])
                ->each(function ($row) use (&$platformRoles): void {
                    if (isset($platformRoles[$row->role])) {
                        $platformRoles[$row->role]['holders']->push($row);
                    }
                });
        }
        $institutionRoles = [];
        $institutionScope = (string) config('microfinance_access.tenant_scope_value', 'institution');
        foreach (config('microfinance_access.roles', []) as $name => $patterns) {
            if (!str_starts_with((string) $name, 'Platform ')) {
                $institutionRoles[$name] = [
                    'codes' => \App\Support\Seeders\PermissionCatalogue::forRole($patterns),
                    'scope' => in_array($name, ['Institution Owner', 'Institution Administrator'], true) ? $institutionScope : 'branch',
                    'assignments' => 0,
                ];
            }
        }
        DB::table('sys_user_roles as ur')->join('sys_roles as r', fn ($j) => $j->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id'))
            ->selectRaw('r.name, count(*) as total')->groupBy('r.name')->get()
            ->each(function ($row) use (&$institutionRoles): void {
                if (isset($institutionRoles[$row->name])) {
                    $institutionRoles[$row->name]['assignments'] = (int) $row->total;
                }
            });
        $customRoles = DB::table('sys_roles')->where('is_system', 0)->count();
        $modules = [];
        foreach ($catalogue as $code => $item) {
            $roles = [];
            foreach ($platformRoles as $name => $role) {
                if (in_array($code, $role['codes'], true)) {
                    $roles[] = $name;
                }
            }
            foreach ($institutionRoles as $name => $role) {
                if (in_array($code, $role['codes'], true)) {
                    $roles[] = $name;
                }
            }
            $modules[explode('.', $code)[0]][$code] = ['description' => $item['description'], 'roles' => $roles];
        }
        ksort($modules);
        $staff = DB::table('sys_users')->where('is_platform_admin', true)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']);
        return view('platform.access.catalogue', compact('platformRoles', 'institutionRoles', 'modules', 'customRoles', 'staff', 'catalogue'));
    }

    public function tenant(Request $request, string $tenant): View
    {
        $this->actor($request);
        $tenantId = $this->id($tenant);
        $institution = $this->access->tenant($tenantId);
        $roles = DB::table('sys_roles as r')
            ->select('r.*')
            ->selectSub(DB::table('sys_role_permissions as rp')->selectRaw('count(*)')
                ->whereColumn('rp.role_id', 'r.id')->whereColumn('rp.tenant_id', 'r.tenant_id'), 'permissions_count')
            ->selectSub(DB::table('sys_user_roles as ur')->selectRaw('count(*)')
                ->whereColumn('ur.role_id', 'r.id')->whereColumn('ur.tenant_id', 'r.tenant_id'), 'assignments_count')
            ->where('r.tenant_id', $tenantId)->orderBy('r.is_system', 'desc')->orderBy('r.name')->get();
        $members = DB::table('tenant_users as m')->join('sys_users as u', 'u.id', '=', 'm.user_id')
            ->where('m.tenant_id', $tenantId)
            ->select('m.id as membership_id', 'm.user_id', 'm.is_owner', 'm.status', 'm.job_title', 'u.name', 'u.email')
            ->orderByDesc('m.is_owner')->orderBy('u.name')->paginate(25)->withQueryString();
        $branches = DB::table('branch_offices')->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name']);
        return view('platform.access.tenant', compact('institution', 'roles', 'members', 'branches'));
    }

    public function createRole(Request $request, string $tenant): View
    {
        $this->actor($request);
        $institution = $this->access->tenant($this->id($tenant));
        $role = null;
        $selected = [];
        $permissions = $this->access->availablePermissions()->groupBy('module');
        $scopes = $this->access->scopes();
        return view('platform.access.role', compact('institution', 'role', 'selected', 'permissions', 'scopes'));
    }

    public function storeRole(Request $request, string $tenant): RedirectResponse
    {
        $actor = $this->actor($request);
        $tenantId = $this->id($tenant);
        $data = $this->roleRules($request);
        $id = $this->access->createRole($tenantId, $data, $actor);
        return redirect()->route('platform.access.roles.edit', ['tenant' => $tenantId, 'role' => $id])
            ->with('success', 'Institution role created.');
    }

    public function editRole(Request $request, string $tenant, string $role): View
    {
        $this->actor($request);
        $tenantId = $this->id($tenant);
        $institution = $this->access->tenant($tenantId);
        $role = $this->access->role($tenantId, $this->id($role));
        $selected = DB::table('sys_role_permissions')->where('tenant_id', $tenantId)
            ->where('role_id', $role->id)->pluck('permission_id')->map(fn ($id) => (int) $id)->all();
        $permissions = $this->access->availablePermissions()->groupBy('module');
        $scopes = $this->access->scopes();
        return view('platform.access.role', compact('institution', 'role', 'selected', 'permissions', 'scopes'));
    }

    public function updateRole(Request $request, string $tenant, string $role): RedirectResponse
    {
        $actor = $this->actor($request);
        $tenantId = $this->id($tenant);
        $roleId = $this->id($role);
        $this->access->updateRole($tenantId, $roleId, $this->roleRules($request), $actor);
        return back()->with('success', 'Role updated.');
    }

    public function syncPermissions(Request $request, string $tenant, string $role): RedirectResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'permissions' => ['sometimes', 'array', 'max:500'],
            'permissions.*' => ['integer', 'distinct', 'min:1'],
        ]);
        $this->access->syncRolePermissions($this->id($tenant), $this->id($role), $data['permissions'] ?? [], $actor);
        return back()->with('success', 'Role permissions updated.');
    }

    public function destroyRole(Request $request, string $tenant, string $role): RedirectResponse
    {
        $actor = $this->actor($request);
        $tenantId = $this->id($tenant);
        $this->access->deleteRole($tenantId, $this->id($role), $actor);
        return redirect()->route('platform.access.tenants.show', $tenantId)->with('success', 'Role deleted.');
    }

    public function user(Request $request, string $tenant, string $user): View
    {
        $this->actor($request);
        $tenantId = $this->id($tenant);
        $userId = $this->id($user);
        $institution = $this->access->tenant($tenantId);
        $member = $this->access->member($tenantId, $userId, false);
        $person = DB::table('sys_users')->where('id', $userId)->first(['id', 'name', 'email']);
        abort_unless($person, 404);
        $roles = DB::table('sys_roles')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $branches = DB::table('branch_offices')->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name']);
        $assignments = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', function ($join) {
                $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
            })->leftJoin('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'ur.branch_id')->on('b.tenant_id', '=', 'ur.tenant_id');
            })->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->select('ur.id', 'ur.branch_id', 'ur.assigned_at', 'r.name as role_name', 'r.scope', 'b.name as branch_name')
            ->orderBy('r.name')->get();
        $overrides = DB::table('sys_user_permissions as up')
            ->join('sys_permissions as p', 'p.id', '=', 'up.permission_id')
            ->leftJoin('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'up.branch_id')->on('b.tenant_id', '=', 'up.tenant_id');
            })->where('up.tenant_id', $tenantId)->where('up.user_id', $userId)
            ->select('up.id', 'up.effect', 'up.branch_id', 'p.code', 'b.name as branch_name')
            ->orderBy('p.code')->get();
        $branchAssignments = DB::table('branch_user_assignments as a')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'a.branch_id')->on('b.tenant_id', '=', 'a.tenant_id');
            })->where('a.tenant_id', $tenantId)->where('a.user_id', $userId)->whereNull('a.ended_at')
            ->select('a.id', 'a.branch_id', 'a.is_primary', 'b.name as branch_name')->orderBy('b.name')->get();
        $roleGrants = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', function ($join) {
                $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
            })->join('sys_role_permissions as rp', function ($join) {
                $join->on('rp.role_id', '=', 'r.id')->on('rp.tenant_id', '=', 'r.tenant_id');
            })->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->select('r.name as role_name', 'ur.branch_id', 'p.code')
            ->orderBy('r.name')->orderBy('p.code')->get();
        $permissions = $this->access->availablePermissions()->groupBy('module');
        $requestedBranch = $request->query('branch_id');
        $previewBranchId = null;
        if ($requestedBranch !== null && $requestedBranch !== '') {
            abort_unless(is_scalar($requestedBranch) && ctype_digit((string) $requestedBranch), 422);
            $previewBranchId = $this->id((string) $requestedBranch);
            $this->access->branch($tenantId, $previewBranchId);
        }
        $effective = $this->effectivePermissions->resolve($tenantId, $userId, $previewBranchId);
        $rolePermissionMap = DB::table('sys_role_permissions as rp')
            ->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.tenant_id', $tenantId)->where('p.code', 'not like', 'platform.%')
            ->orderBy('p.code')->get(['rp.role_id', 'p.code'])
            ->groupBy('role_id')->map(fn ($items) => $items->pluck('code')->all())->all();
        return view('platform.access.user', compact('institution', 'member', 'person', 'roles', 'branches', 'assignments', 'overrides', 'branchAssignments', 'permissions', 'roleGrants', 'effective', 'previewBranchId', 'rolePermissionMap'));
    }

    public function assignRole(Request $request, string $tenant, string $user): RedirectResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'role_id' => ['required', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $this->access->assignRole($this->id($tenant), $this->id($user), (int) $data['role_id'],
            isset($data['branch_id']) ? (int) $data['branch_id'] : null, $actor);
        return back()->with('success', 'Role assigned.');
    }

    public function revokeRole(Request $request, string $tenant, string $user, string $assignment): RedirectResponse
    {
        $this->access->revokeRole($this->id($tenant), $this->id($user), $this->id($assignment), $this->actor($request));
        return back()->with('success', 'Role assignment removed.');
    }

    public function setOwner(Request $request, string $tenant, string $user): RedirectResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate(['owner' => ['required', 'boolean']]);
        $this->access->setOwner($this->id($tenant), $this->id($user), (bool) $data['owner'], $actor);
        return back()->with('success', 'Institution ownership updated.');
    }

    public function grantPermission(Request $request, string $tenant, string $user): RedirectResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'permission_id' => ['required', 'integer', 'min:1'],
            'effect' => ['required', Rule::in(['allow', 'deny'])],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $this->access->setDirectPermission($this->id($tenant), $this->id($user), (int) $data['permission_id'],
            $data['effect'], isset($data['branch_id']) ? (int) $data['branch_id'] : null, $actor);
        return back()->with('success', 'Direct permission override saved.');
    }

    public function revokePermission(Request $request, string $tenant, string $user, string $grant): RedirectResponse
    {
        $this->access->revokeDirectPermission($this->id($tenant), $this->id($user), $this->id($grant), $this->actor($request));
        return back()->with('success', 'Direct permission override removed.');
    }

    public function assignBranch(Request $request, string $tenant, string $user): RedirectResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate(['branch_id' => ['required', 'integer', 'min:1']]);
        $this->access->assignBranch($this->id($tenant), $this->id($user), (int) $data['branch_id'], $actor);
        return back()->with('success', 'Branch access assigned.');
    }

    public function endBranch(Request $request, string $tenant, string $user, string $assignment): RedirectResponse
    {
        $this->access->endBranch($this->id($tenant), $this->id($user), $this->id($assignment), $this->actor($request));
        return back()->with('success', 'Branch assignment ended and branch-specific grants removed.');
    }

    private function roleRules(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scope' => ['required', Rule::in($this->access->scopes())],
            'permissions' => ['sometimes', 'array', 'max:500'],
            'permissions.*' => ['integer', 'distinct', 'min:1'],
        ]);
    }
}
