<?php

use App\Services\Scheduling\SystemIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Decision D-41 (Phase 9C): the system identity scheduled tasks run under. One sys_users row with status "system",
 * an unusable password and no membership, role or permission row; it cannot sign in. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('sys_users')->where('email', SystemIdentity::EMAIL)->exists()) {
            DB::table('sys_users')->insert(SystemIdentity::row());
        }
    }

    public function down(): void
    {
        // Kept: audit rows and scheduled-run rows reference it.
    }
};
