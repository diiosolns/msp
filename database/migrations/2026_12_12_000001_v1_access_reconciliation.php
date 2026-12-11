<?php

declare(strict_types=1);

use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * V1 access reconciliation (forward only, idempotent, re-runnable).
 *
 * 1. Inserts catalogue permission codes that are missing (never renames or deletes codes).
 * 2. Adds missing baseline grants to each institution's system default roles, keyed by
 *    (tenant, role, permission code). Custom roles, custom grants and assignments are untouched.
 * 3. Copies explicit grants and denies on retired, non-catalogue codes that callers used to check
 *    (config microfinance_access.legacy_code_map) to their catalogue equivalents with the same
 *    tenant, user/role, branch and effect. An existing rule for the same key always wins; the
 *    original rows are kept for history. Unknown effects (anything but allow/deny) are not copied.
 *
 * No user is assigned a role, no financial or customer row is read or written.
 */
return new class extends Migration {
    public function up(): void
    {
        foreach (['sys_permissions', 'sys_roles', 'sys_role_permissions', 'sys_user_permissions', 'tenant_institutions'] as $table) {
            if (!Schema::hasTable($table)) {
                return; // Partial schema (should not happen after the base migrations).
            }
        }
        $provisioner = app(TenantRoleProvisioner::class);
        $created = $provisioner->syncCatalogue();

        $skipped = [];
        foreach (DB::table('tenant_institutions')->orderBy('id')->pluck('id') as $tenantId) {
            try {
                $provisioner->ensureDefaultRoles((int) $tenantId);
            } catch (\RuntimeException $e) {
                // A role whose scope differs from configuration is reported, never rewritten.
                $skipped[] = (int) $tenantId;
                Log::warning('v1.access.default_roles_skipped', ['tenant_id' => $tenantId, 'reason' => $e->getMessage()]);
            }
        }

        $ids = DB::table('sys_permissions')->pluck('id', 'code')->all();
        $copied = ['user' => 0, 'role' => 0];
        foreach (config('microfinance_access.legacy_code_map', []) as $legacy => $targets) {
            if (!isset($ids[$legacy])) {
                continue;
            }
            $targetIds = array_values(array_filter(array_map(static fn ($c) => $ids[$c] ?? null, $targets)));
            DB::table('sys_user_permissions')->where('permission_id', $ids[$legacy])->orderBy('id')
                ->get()->each(function ($rule) use ($targetIds, &$copied): void {
                    $effect = strtolower((string) $rule->effect);
                    if (!in_array($effect, ['allow', 'deny'], true)) {
                        return;
                    }
                    foreach ($targetIds as $pid) {
                        $exists = DB::table('sys_user_permissions')->where('tenant_id', $rule->tenant_id)
                            ->where('user_id', $rule->user_id)->where('permission_id', $pid)
                            ->where(fn ($q) => $rule->branch_id === null ? $q->whereNull('branch_id') : $q->where('branch_id', $rule->branch_id))
                            ->exists();
                        if ($exists) {
                            continue;
                        }
                        DB::table('sys_user_permissions')->insert([
                            'tenant_id' => $rule->tenant_id, 'user_id' => $rule->user_id, 'permission_id' => $pid,
                            'effect' => $effect, 'branch_id' => $rule->branch_id,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $copied['user']++;
                    }
                });
            DB::table('sys_role_permissions')->where('permission_id', $ids[$legacy])->orderBy('id')
                ->get()->each(function ($grant) use ($targetIds, &$copied): void {
                    foreach ($targetIds as $pid) {
                        $exists = DB::table('sys_role_permissions')->where('role_id', $grant->role_id)
                            ->where('permission_id', $pid)->exists();
                        if ($exists) {
                            continue;
                        }
                        DB::table('sys_role_permissions')->insert([
                            'tenant_id' => $grant->tenant_id, 'role_id' => $grant->role_id, 'permission_id' => $pid,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $copied['role']++;
                    }
                });
        }

        Log::notice('v1.access.reconciled', ['catalogue_codes_added' => $created, 'tenants_skipped' => $skipped,
            'user_rules_copied' => $copied['user'], 'role_grants_copied' => $copied['role']]);
    }

    public function down(): void
    {
        // Forward only: grants added here may since have been relied on or edited by administrators.
    }
};
