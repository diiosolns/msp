<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: loan lifecycle.
 *
 * Additive only. No existing row is changed or deleted: legacy disbursements keep a NULL net amount (their payout
 * was the full amount), legacy recoveries keep a NULL status (shown as legacy), journals without a stored line
 * composition keep the two-line domain rule. A unique index is only added when the existing rows already satisfy
 * it; otherwise the conflict is logged and reported by v1:schema-audit, never "fixed" by deleting records.
 * Resumable: every column, table and index is checked before it is added.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->columns('loan_disbursements', [
            'fee_amount' => fn (Blueprint $t) => $t->decimal('fee_amount', 20, 4)->nullable(),
            'net_amount' => fn (Blueprint $t) => $t->decimal('net_amount', 20, 4)->nullable(),
        ]);
        $this->columns('acc_journal_entries', [
            'domain_lines' => fn (Blueprint $t) => $t->longText('domain_lines')->nullable(),
        ]);
        $this->columns('loan_recoveries', [
            'status' => fn (Blueprint $t) => $t->string('status', 40)->nullable(),
            'requested_by' => fn (Blueprint $t) => $t->unsignedBigInteger('requested_by')->nullable(),
            'branch_id' => fn (Blueprint $t) => $t->unsignedBigInteger('branch_id')->nullable(),
            'currency_code' => fn (Blueprint $t) => $t->string('currency_code', 3)->nullable(),
        ]);

        if (!Schema::hasTable('loan_penalty_waivers')) {
            Schema::create('loan_penalty_waivers', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->unsignedBigInteger('penalty_id');
                $t->unsignedBigInteger('loan_id');
                $t->decimal('amount', 20, 4);
                $t->text('reason');
                $t->string('status', 20)->default('pending');
                $t->unsignedBigInteger('requested_by');
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->text('decision_note')->nullable();
                $t->timestamps();
                $t->index(['tenant_id', 'penalty_id'], 'loan_pen_waiver_penalty_index');
                $t->index(['tenant_id', 'loan_id', 'status'], 'loan_pen_waiver_loan_index');
            });
        }

        $this->uniqueIfClean('loan_disbursements', 'loan_disb_loan_unique', ['tenant_id', 'loan_id']);
        $this->uniqueIfClean('loan_penalties', 'loan_pen_schedule_rule_unique', ['tenant_id', 'schedule_id', 'rule_code']);
        $this->uniqueIfClean('loan_recoveries', 'loan_recoveries_payment_unique', ['tenant_id', 'payment_transaction_id']);

        // New permission codes (loans.penalties.assess, loans.penalties.waive) and default-role grants; inserts only.
        if (Schema::hasTable('sys_permissions') && Schema::hasTable('tenant_institutions') && Schema::hasTable('sys_role_permissions')) {
            $provisioner = app(\App\Services\Access\TenantRoleProvisioner::class);
            $provisioner->syncCatalogue();
            foreach (DB::table('tenant_institutions')->orderBy('id')->pluck('id') as $tenantId) {
                try {
                    $provisioner->ensureDefaultRoles((int) $tenantId);
                } catch (\RuntimeException $e) {
                    Log::warning('v1.phase6.default_roles_skipped', ['tenant_id' => $tenantId, 'reason' => $e->getMessage()]);
                }
            }
        }
    }

    public function down(): void
    {
        $used = (Schema::hasTable('loan_penalty_waivers') && DB::table('loan_penalty_waivers')->exists())
            || (Schema::hasColumn('loan_disbursements', 'net_amount') && DB::table('loan_disbursements')->whereNotNull('net_amount')->exists())
            || (Schema::hasColumn('acc_journal_entries', 'domain_lines') && DB::table('acc_journal_entries')->whereNotNull('domain_lines')->exists())
            || (Schema::hasColumn('loan_recoveries', 'status') && DB::table('loan_recoveries')->whereNotNull('status')->exists());
        if ($used) {
            throw new RuntimeException('Phase 6 loan lifecycle records exist; rolling back would discard them. Restore from backup instead.');
        }
        Schema::dropIfExists('loan_penalty_waivers');
        foreach (['loan_disbursements' => 'loan_disb_loan_unique', 'loan_penalties' => 'loan_pen_schedule_rule_unique',
            'loan_recoveries' => 'loan_recoveries_payment_unique'] as $table => $name) {
            if ($this->hasIndex($table, $name)) {
                try {
                    Schema::table($table, fn (Blueprint $t) => $t->dropUnique($name));
                } catch (\Illuminate\Database\QueryException $e) {
                    if (($e->errorInfo[1] ?? null) !== 1553) {
                        throw $e;
                    }
                }
            }
        }
        foreach (['loan_disbursements' => ['fee_amount', 'net_amount'], 'acc_journal_entries' => ['domain_lines'],
            'loan_recoveries' => ['status', 'requested_by', 'branch_id', 'currency_code']] as $table => $cols) {
            $present = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($table, $c)));
            if ($present) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($present));
            }
        }
    }

    /** @param array<string, callable> $definitions */
    private function columns(string $table, array $definitions): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        foreach ($definitions as $column => $define) {
            if (!Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $define($t));
            }
        }
    }

    private function uniqueIfClean(string $table, string $name, array $columns): void
    {
        if (!Schema::hasTable($table) || $this->hasIndex($table, $name)) {
            return;
        }
        $q = DB::table($table)->select($columns)->groupBy($columns)->havingRaw('COUNT(*) > 1');
        foreach ($columns as $c) {
            $q->whereNotNull($c);
        }
        if ($q->limit(1)->exists()) {
            Log::warning('v1.phase6.unique_index_skipped', ['table' => $table, 'index' => $name,
                'reason' => 'existing rows repeat (' . implode(', ', $columns) . '); left unchanged for review']);
            return;
        }
        $before = $this->indexColumns($table);
        Schema::table($table, fn (Blueprint $t) => $t->unique($columns, $name));
        // Keep the release schema's implicit foreign-key indexes InnoDB drops once another index covers them.
        foreach (array_diff_key($before, $this->indexColumns($table)) as $lost => $cols) {
            DB::statement('ALTER TABLE `' . $table . '` ADD INDEX `' . $lost . '` (' . implode(',', array_map(fn ($c) => '`' . $c . '`', $cols)) . ')');
        }
    }

    /** @return array<string, list<string>> */
    private function indexColumns(string $table): array
    {
        if (DB::getDriverName() === 'sqlite') {
            return [];
        }
        $out = [];
        foreach (DB::select('SELECT index_name, column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name <> \'PRIMARY\' ORDER BY index_name, seq_in_index', [$table]) as $r) {
            $r = array_change_key_case((array) $r);
            $out[$r['index_name']][] = $r['column_name'];
        }
        return $out;
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $i) => $i['name'] === $name);
    }
};
