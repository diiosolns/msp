<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: savings lifecycle.
 *
 * Additive only. Legacy savings rows keep their values: legacy accounts stay as they are (status, balances),
 * legacy holds without an expiry never expire, legacy transactions keep their own type and status vocabulary and
 * are reported, not rewritten, by the savings reconciliation. A unique index is only added when existing rows
 * already satisfy it. Resumable: every column and index is checked before it is added.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'savings_accounts' => ['opened_by', 'approved_by', 'approved_at', 'activated_at'],
        'savings_holds' => ['expires_at', 'release_note'],
        'savings_transactions' => ['purpose', 'fee_amount', 'related_transaction_id', 'reversal_reason'],
        'savings_interest_accruals' => ['capitalised_by_transaction_id'],
    ];

    public function up(): void
    {
        $this->columns('savings_accounts', [
            'opened_by' => fn (Blueprint $t) => $t->unsignedBigInteger('opened_by')->nullable(),
            'approved_by' => fn (Blueprint $t) => $t->unsignedBigInteger('approved_by')->nullable(),
            'approved_at' => fn (Blueprint $t) => $t->dateTime('approved_at')->nullable(),
            'activated_at' => fn (Blueprint $t) => $t->dateTime('activated_at')->nullable(),
        ]);
        $this->columns('savings_holds', [
            'expires_at' => fn (Blueprint $t) => $t->dateTime('expires_at')->nullable(),
            'release_note' => fn (Blueprint $t) => $t->string('release_note', 1000)->nullable(),
        ]);
        $this->columns('savings_transactions', [
            // opening | closing | null (ordinary); fee_amount: withdrawal fee snapshot charged with the withdrawal.
            'purpose' => fn (Blueprint $t) => $t->string('purpose', 40)->nullable(),
            'fee_amount' => fn (Blueprint $t) => $t->decimal('fee_amount', 20, 4)->nullable(),
            // fee -> its withdrawal; reversal -> the transaction it reverses.
            'related_transaction_id' => fn (Blueprint $t) => $t->unsignedBigInteger('related_transaction_id')->nullable(),
            'reversal_reason' => fn (Blueprint $t) => $t->string('reversal_reason', 1000)->nullable(),
        ]);
        $this->columns('savings_interest_accruals', [
            'capitalised_by_transaction_id' => fn (Blueprint $t) => $t->unsignedBigInteger('capitalised_by_transaction_id')->nullable(),
        ]);
        if (Schema::hasTable('savings_transactions') && !$this->hasIndex('savings_transactions', 'savings_tx_related_index')) {
            Schema::table('savings_transactions', fn (Blueprint $t) => $t->index(['tenant_id', 'related_transaction_id'], 'savings_tx_related_index'));
        }
        if (Schema::hasTable('savings_holds') && !$this->hasIndex('savings_holds', 'savings_holds_account_status_index')) {
            Schema::table('savings_holds', fn (Blueprint $t) => $t->index(['savings_account_id', 'status', 'expires_at'], 'savings_holds_account_status_index'));
        }
        // One savings transaction per settlement payment (fee and reversal rows carry no payment).
        $this->uniqueIfClean('savings_transactions', 'savings_tx_payment_unique', ['tenant_id', 'payment_transaction_id']);
        // Same-day interest is unique in the release schema (sia_tenant_account_date_unique); restore it if missing.
        $this->uniqueIfClean('savings_interest_accruals', 'sia_tenant_account_date_unique', ['tenant_id', 'savings_account_id', 'accrual_date']);

        if (Schema::hasTable('sys_permissions') && Schema::hasTable('tenant_institutions') && Schema::hasTable('sys_role_permissions')) {
            $provisioner = app(\App\Services\Access\TenantRoleProvisioner::class);
            $provisioner->syncCatalogue();
            foreach (DB::table('tenant_institutions')->orderBy('id')->pluck('id') as $tenantId) {
                try {
                    $provisioner->ensureDefaultRoles((int) $tenantId);
                } catch (\RuntimeException $e) {
                    Log::warning('v1.phase7.default_roles_skipped', ['tenant_id' => $tenantId, 'reason' => $e->getMessage()]);
                }
            }
        }
    }

    public function down(): void
    {
        $used = (Schema::hasColumn('savings_transactions', 'purpose') && DB::table('savings_transactions')
                ->where(fn ($q) => $q->whereNotNull('purpose')->orWhereNotNull('fee_amount')->orWhereNotNull('related_transaction_id'))->exists())
            || (Schema::hasColumn('savings_accounts', 'opened_by') && DB::table('savings_accounts')->where(fn ($q) => $q->whereNotNull('opened_by')->orWhereNotNull('approved_by'))->exists())
            || (Schema::hasColumn('savings_holds', 'expires_at') && DB::table('savings_holds')->whereNotNull('expires_at')->exists())
            || (Schema::hasColumn('savings_interest_accruals', 'capitalised_by_transaction_id') && DB::table('savings_interest_accruals')->whereNotNull('capitalised_by_transaction_id')->exists());
        if ($used) {
            throw new RuntimeException('Phase 7 savings lifecycle records exist; rolling back would discard them. Restore from backup instead.');
        }
        foreach (['savings_transactions' => ['savings_tx_payment_unique', 'savings_tx_related_index'], 'savings_holds' => ['savings_holds_account_status_index']] as $table => $names) {
            foreach ($names as $name) {
                if ($this->hasIndex($table, $name)) {
                    try {
                        Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                    } catch (\Illuminate\Database\QueryException $e) {
                        if (($e->errorInfo[1] ?? null) !== 1553) {
                            throw $e;
                        }
                    }
                }
            }
        }
        foreach (self::COLUMNS as $table => $cols) {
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
            Log::warning('v1.phase7.unique_index_skipped', ['table' => $table, 'index' => $name,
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
