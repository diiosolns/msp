<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: a client may leave a group and join it again later. The original unique key
 * (tenant_id, group_id, client_id) allowed only one membership row ever, so a second period
 * failed with a duplicate-key error. Periods are kept as separate rows; overlaps are refused by
 * ClientGroupMemberController under a row lock. No rows are changed. Resumable: each step checks
 * the current index state first.
 */
return new class extends Migration
{
    private const UNIQUE = 'client_group_members_tenant_id_group_id_client_id_unique';
    private const PERIOD = 'client_group_members_period_index';

    public function up(): void
    {
        if (!Schema::hasTable('client_group_members')) return;
        if (!$this->hasIndex(self::PERIOD)) {
            // Added first: it also serves any foreign key that relied on the unique key's prefix.
            Schema::table('client_group_members', fn (Blueprint $t) => $t->index(['tenant_id', 'group_id', 'client_id', 'joined_at'], self::PERIOD));
        }
        if ($this->hasIndex(self::UNIQUE)) {
            Schema::table('client_group_members', fn (Blueprint $t) => $t->dropUnique(self::UNIQUE));
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('client_group_members')) return;
        // Only reversible while no client has more than one period in a group.
        $repeated = DB::table('client_group_members')->select('tenant_id', 'group_id', 'client_id')
            ->groupBy('tenant_id', 'group_id', 'client_id')->havingRaw('COUNT(*) > 1')->exists();
        if ($repeated) {
            throw new RuntimeException('Cannot restore the single-membership unique key: some clients have several membership periods.');
        }
        if (!$this->hasIndex(self::UNIQUE)) {
            Schema::table('client_group_members', fn (Blueprint $t) => $t->unique(['tenant_id', 'group_id', 'client_id'], self::UNIQUE));
        }
        if ($this->hasIndex(self::PERIOD)) {
            Schema::table('client_group_members', fn (Blueprint $t) => $t->dropIndex(self::PERIOD));
        }
    }

    private function hasIndex(string $name): bool
    {
        return collect(Schema::getIndexes('client_group_members'))->contains(fn (array $i) => $i['name'] === $name);
    }
};
