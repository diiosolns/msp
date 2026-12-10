<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Platform\TenantEffectivePermissionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Read-only diagnostics. Does not assign roles or change permissions. */
final class DiagnoseTenantAccess extends Command
{
    protected $signature = 'access:diagnose {tenantId : Existing institution ID} {userId : Existing user ID} {--branch= : Optional branch ID}';
    protected $description = 'Diagnose missing tenant sidebar menus and role assignments';

    public function handle(TenantEffectivePermissionService $permissions): int
    {
        $tenantId = filter_var($this->argument('tenantId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $userId = filter_var($this->argument('userId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $branchRaw = $this->option('branch');
        $branchId = $branchRaw === null ? null : filter_var($branchRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$tenantId || !$userId || ($branchRaw !== null && !$branchId)) {
            $this->error('IDs must be positive integers.');
            return self::FAILURE;
        }

        $member = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->first();
        $roles = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', function ($join): void {
                $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
            })
            ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->get(['r.name', 'r.scope', 'ur.branch_id']);
        $branchAssignments = DB::table('branch_user_assignments')
            ->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->whereNull('ended_at')->count();
        $direct = DB::table('sys_user_permissions')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->count();
        $all = $permissions->resolve((int) $tenantId, (int) $userId, $branchId ? (int) $branchId : null);
        $navigation = $permissions->navigationAbilities((int) $tenantId, (int) $userId, $branchId ? (int) $branchId : null);
        $this->table(['Check', 'Value'], [
            ['Tenant ID', $tenantId], ['User ID', $userId],
            ['Membership', $member ? ($member->status ?? 'unknown') : 'MISSING'],
            ['Owner flag', ($member->is_owner ?? false) ? 'yes' : 'no'],
            ['Assigned roles', $roles->count()], ['Active branch assignments', $branchAssignments],
            ['Direct overrides', $direct], ['Catalogue permissions', $all['permissions']->count()],
            ['Allowed in current context', $all['allowed']],
            ['Visible abilities (including assigned branches)', count($navigation)],
            ['Institution role scope', config('platform_access.tenant_role_scope', 'institution')],
            ['Branch role scope', config('platform_access.branch_role_scope', 'branch')],
        ]);
        foreach ($roles as $role) {
            $this->line('Role: ' . $role->name . ' | scope=' . $role->scope . ' | branch=' . ($role->branch_id ?? 'none'));
        }
        if (!$member || ($member->status ?? null) !== 'active') {
            $this->warn('No active tenant membership: the sidebar must remain hidden.');
        } elseif (!($member->is_owner ?? false) && $roles->isEmpty() && $direct === 0) {
            $this->warn('No role assignment or direct permission. Seeders create roles but do not assign them.');
        } elseif (count($navigation) === 0) {
            $this->warn('No effective abilities. Check role scope, role grants, branch assignments, and explicit denies.');
        }
        return self::SUCCESS;
    }
}
