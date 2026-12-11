<?php

declare(strict_types=1);

namespace App\Services\Access;

use Illuminate\Support\Facades\DB;

/**
 * Finds the active sys_approval_limits rows that apply to a user in a branch; business policy
 * decides how to combine them. A role's limit applies only where the role itself applies, using
 * the PermissionResolver rules: institution-scoped roles assigned without a branch apply in every
 * branch; a role assigned to a branch, or a branch-scoped role without a branch, applies only in
 * branches where the user has a current assignment (owners: every branch). A limit granted to the
 * user directly applies everywhere. Inactive users and memberships have no limits.
 */
final class ApprovalLimitResolver
{
    public function applicable(int $tenantId, int $userId, string $transactionType, string $currencyCode, ?int $branchId = null)
    {
        $none = collect();
        $member = DB::table('tenant_users as tu')->join('sys_users as u', 'u.id', '=', 'tu.user_id')
            ->where('tu.tenant_id', $tenantId)->where('tu.user_id', $userId)
            ->where('tu.status', 'active')->where('u.status', 'active')->first(['tu.is_owner']);
        if ($member === null) return $none;

        $now = now();
        $assigned = (bool) $member->is_owner
            || ($branchId !== null && DB::table('branch_user_assignments')->where('tenant_id', $tenantId)
                ->where('user_id', $userId)->where('branch_id', $branchId)
                ->where(fn ($q) => $q->whereNull('assigned_at')->orWhere('assigned_at', '<=', $now))
                ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $now))->exists());
        $institutionScopes = array_unique(['institution', 'tenant', (string) config('microfinance_access.tenant_scope_value', 'institution')]);
        $branchScopes = array_unique(['branch', (string) config('microfinance_access.branch_scope_value', 'branch')]);

        $roleIds = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', fn ($j) => $j->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id'))
            ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->get(['ur.role_id', 'ur.branch_id', 'r.scope'])
            ->filter(function ($g) use ($branchId, $assigned, $institutionScopes, $branchScopes): bool {
                $scope = (string) $g->scope;
                if ($g->branch_id === null && in_array($scope, $institutionScopes, true)) return true;
                if ($branchId === null || !$assigned) return false;
                if ($g->branch_id !== null) return (int) $g->branch_id === $branchId;
                return in_array($scope, $branchScopes, true);
            })
            ->pluck('role_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        return DB::table('sys_approval_limits')->where('tenant_id', $tenantId)->where('active', true)
            ->where('transaction_type', $transactionType)->where('currency_code', strtoupper($currencyCode))
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhereIn('role_id', $roleIds ?: [0]))
            ->get(['id', 'role_id', 'user_id', 'transaction_type', 'currency_code', 'maximum_amount']);
    }
}
