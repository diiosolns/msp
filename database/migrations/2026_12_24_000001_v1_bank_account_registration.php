<?php

declare(strict_types=1);

use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Bank account registration: adds accounting.bank_accounts.create and .update to the permission catalogue and
 * grants them to the managed default roles that already cover them (Institution Owner, Accountant).
 * Inserts only; nothing is revoked, and custom roles are left for owners to grant.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sys_permissions') || !Schema::hasTable('tenant_institutions') || !Schema::hasTable('sys_role_permissions')) {
            return;
        }
        $provisioner = app(TenantRoleProvisioner::class);
        $provisioner->syncCatalogue();
        foreach (DB::table('tenant_institutions')->orderBy('id')->pluck('id') as $tenantId) {
            try {
                $provisioner->ensureDefaultRoles((int) $tenantId);
            } catch (\RuntimeException $e) {
                Log::warning('v1.bank_accounts.default_roles_skipped', ['tenant_id' => $tenantId, 'reason' => $e->getMessage()]);
            }
        }
    }

    public function down(): void
    {
        // Additive: the codes stay so explicit grants or denies made on them are not lost.
    }
};
