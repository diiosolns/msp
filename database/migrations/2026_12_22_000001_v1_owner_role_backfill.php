<?php

declare(strict_types=1);

use App\Services\Tenancy\InstitutionOwnerProvisioner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9F: owners made through Platform > Users > memberships before this release have the owner flag but not the
 * institution-wide "Institution Owner" role. Grant it to every active owner membership that lacks it. Idempotent;
 * adds rows only (no role is removed, nothing else changes).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tenant_users') || !Schema::hasTable('sys_user_roles') || !Schema::hasTable('sys_roles')) {
            return;
        }
        $owners = DB::table('tenant_users as m')
            ->join('tenant_institutions as t', 't.id', '=', 'm.tenant_id')
            ->where('m.is_owner', true)->where('m.status', 'active')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('sys_user_roles as ur')
                ->join('sys_roles as r', 'r.id', '=', 'ur.role_id')
                ->whereColumn('ur.tenant_id', 'm.tenant_id')->whereColumn('ur.user_id', 'm.user_id')
                ->whereNull('ur.branch_id')->where('r.name', 'Institution Owner'))
            ->orderBy('m.id')->get(['m.tenant_id', 'm.user_id']);
        $provisioner = app(InstitutionOwnerProvisioner::class);
        foreach ($owners as $owner) {
            $provisioner->syncOwnerRole((int) $owner->tenant_id, (int) $owner->user_id, true);
        }
    }

    public function down(): void
    {
        // Additive backfill: nothing to undo.
    }
};
