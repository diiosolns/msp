<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: trusted settlement handoff, domain journals, provider and bank reconciliation.
 *
 * Additive only: new nullable columns, new tables and indexes. No existing row is changed, so historical
 * reconciliations, payments and journals stay readable with their original values (they are shown as
 * "legacy" records and cannot be approved through the new workflow). Resumable: every column, table and
 * index is checked before it is added, so an interrupted run can simply be repeated.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->columns('pay_transactions', [
            'integration_id' => fn (Blueprint $t) => $t->unsignedBigInteger('integration_id')->nullable(),
            'settlement_key' => fn (Blueprint $t) => $t->string('settlement_key', 191)->nullable(),
            'settlement_status' => fn (Blueprint $t) => $t->string('settlement_status', 40)->nullable(),
            'evidence_type' => fn (Blueprint $t) => $t->string('evidence_type', 40)->nullable(),
            'evidence_reference' => fn (Blueprint $t) => $t->string('evidence_reference', 191)->nullable(),
            'evidence_recorded_by' => fn (Blueprint $t) => $t->unsignedBigInteger('evidence_recorded_by')->nullable(),
            'evidence_confirmed_by' => fn (Blueprint $t) => $t->unsignedBigInteger('evidence_confirmed_by')->nullable(),
            'evidence_confirmed_at' => fn (Blueprint $t) => $t->timestamp('evidence_confirmed_at')->nullable(),
            'cashbox_id' => fn (Blueprint $t) => $t->unsignedBigInteger('cashbox_id')->nullable(),
            'bank_account_id' => fn (Blueprint $t) => $t->unsignedBigInteger('bank_account_id')->nullable(),
            'journal_entry_id' => fn (Blueprint $t) => $t->unsignedBigInteger('journal_entry_id')->nullable(),
            'settlement_error' => fn (Blueprint $t) => $t->text('settlement_error')->nullable(),
            'settlement_attempts' => fn (Blueprint $t) => $t->unsignedInteger('settlement_attempts')->default(0),
        ]);
        $this->index('pay_transactions', 'pay_tx_settlement_key_unique', ['tenant_id', 'settlement_key'], true);
        $this->index('pay_transactions', 'pay_tx_evidence_unique', ['tenant_id', 'evidence_type', 'evidence_reference'], true);
        $this->index('pay_transactions', 'pay_tx_settlement_status_index', ['tenant_id', 'settlement_status']);
        $this->index('pay_transactions', 'pay_tx_source_index', ['tenant_id', 'source_type', 'source_id']);
        $this->index('pay_transactions', 'pay_tx_provider_ref_index', ['tenant_id', 'provider', 'provider_reference']);
        $this->index('pay_transactions', 'pay_tx_recon_population_index', ['tenant_id', 'integration_id', 'currency_code', 'direction', 'completed_at']);

        $this->columns('pay_webhook_events', [
            'raw_body_sha256' => fn (Blueprint $t) => $t->char('raw_body_sha256', 64)->nullable(),
            'payment_transaction_id' => fn (Blueprint $t) => $t->unsignedBigInteger('payment_transaction_id')->nullable(),
            'delivery_count' => fn (Blueprint $t) => $t->unsignedInteger('delivery_count')->default(1),
            'last_received_at' => fn (Blueprint $t) => $t->timestamp('last_received_at')->nullable(),
        ]);

        $this->columns('tenant_integrations', [
            'webhook_key' => fn (Blueprint $t) => $t->string('webhook_key', 64)->nullable(),
        ]);
        $this->index('tenant_integrations', 'tenant_integrations_webhook_key_unique', ['webhook_key'], true);

        $this->columns('pay_refunds', [
            'provider_reference' => fn (Blueprint $t) => $t->string('provider_reference', 191)->nullable(),
            'decided_at' => fn (Blueprint $t) => $t->timestamp('decided_at')->nullable(),
            'decision_reason' => fn (Blueprint $t) => $t->text('decision_reason')->nullable(),
            'payment_transaction_out_id' => fn (Blueprint $t) => $t->unsignedBigInteger('payment_transaction_out_id')->nullable(),
        ]);

        $this->columns('acc_journal_entries', [
            'gl_mapping_id' => fn (Blueprint $t) => $t->unsignedBigInteger('gl_mapping_id')->nullable(),
        ]);
        $this->index('acc_journal_entries', 'acc_je_source_index', ['tenant_id', 'source_module', 'source_type', 'source_id']);

        $this->columns('acc_expenses', [
            'payment_transaction_id' => fn (Blueprint $t) => $t->unsignedBigInteger('payment_transaction_id')->nullable(),
            'approved_at' => fn (Blueprint $t) => $t->timestamp('approved_at')->nullable(),
        ]);

        // Provider reconciliation header: scope, window, versioning, maker/checker and computed totals.
        $this->columns('pay_reconciliations', [
            'workflow' => fn (Blueprint $t) => $t->string('workflow', 20)->nullable(),
            'branch_id' => fn (Blueprint $t) => $t->unsignedBigInteger('branch_id')->nullable(),
            'integration_id' => fn (Blueprint $t) => $t->unsignedBigInteger('integration_id')->nullable(),
            'currency_code' => fn (Blueprint $t) => $t->char('currency_code', 3)->nullable(),
            'direction' => fn (Blueprint $t) => $t->string('direction', 20)->nullable(),
            'window_start' => fn (Blueprint $t) => $t->dateTime('window_start')->nullable(),
            'window_end' => fn (Blueprint $t) => $t->dateTime('window_end')->nullable(),
            'statement_timezone' => fn (Blueprint $t) => $t->string('statement_timezone', 64)->nullable(),
            'cutoff_grace_minutes' => fn (Blueprint $t) => $t->unsignedInteger('cutoff_grace_minutes')->nullable(),
            'import_id' => fn (Blueprint $t) => $t->unsignedBigInteger('import_id')->nullable(),
            'version' => fn (Blueprint $t) => $t->unsignedInteger('version')->default(1),
            'supersedes_id' => fn (Blueprint $t) => $t->unsignedBigInteger('supersedes_id')->nullable(),
            'superseded_by_id' => fn (Blueprint $t) => $t->unsignedBigInteger('superseded_by_id')->nullable(),
            'assigned_to' => fn (Blueprint $t) => $t->unsignedBigInteger('assigned_to')->nullable(),
            'submitted_by' => fn (Blueprint $t) => $t->unsignedBigInteger('submitted_by')->nullable(),
            'submitted_at' => fn (Blueprint $t) => $t->timestamp('submitted_at')->nullable(),
            'returned_by' => fn (Blueprint $t) => $t->unsignedBigInteger('returned_by')->nullable(),
            'returned_at' => fn (Blueprint $t) => $t->timestamp('returned_at')->nullable(),
            'return_reason' => fn (Blueprint $t) => $t->text('return_reason')->nullable(),
            'approved_at' => fn (Blueprint $t) => $t->timestamp('approved_at')->nullable(),
            'evidence_sha256' => fn (Blueprint $t) => $t->char('evidence_sha256', 64)->nullable(),
            'lock_version' => fn (Blueprint $t) => $t->unsignedInteger('lock_version')->default(0),
            'statement_gross' => fn (Blueprint $t) => $t->decimal('statement_gross', 20, 4)->nullable(),
            'statement_fees' => fn (Blueprint $t) => $t->decimal('statement_fees', 20, 4)->nullable(),
            'statement_net' => fn (Blueprint $t) => $t->decimal('statement_net', 20, 4)->nullable(),
            'internal_total' => fn (Blueprint $t) => $t->decimal('internal_total', 20, 4)->nullable(),
            'timing_total' => fn (Blueprint $t) => $t->decimal('timing_total', 20, 4)->nullable(),
            'unexplained_difference' => fn (Blueprint $t) => $t->decimal('unexplained_difference', 20, 4)->nullable(),
            'exception_count' => fn (Blueprint $t) => $t->unsignedInteger('exception_count')->nullable(),
        ]);
        $this->index('pay_reconciliations', 'pay_recon_scope_index', ['tenant_id', 'integration_id', 'currency_code', 'direction', 'window_start']);
        $this->index('pay_reconciliations', 'pay_recon_branch_index', ['tenant_id', 'branch_id', 'status']);

        if (!Schema::hasTable('pay_reconciliation_imports')) {
            Schema::create('pay_reconciliation_imports', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->unsignedBigInteger('reconciliation_id')->nullable();
                $t->unsignedBigInteger('integration_id');
                $t->char('content_sha256', 64);
                $t->string('file_name', 255)->nullable();
                $t->unsignedInteger('row_count');
                $t->string('source_evidence', 500);
                $t->string('statement_timezone', 64);
                $t->unsignedBigInteger('imported_by');
                $t->timestamp('imported_at');
            });
        }
        $this->index('pay_reconciliation_imports', 'pay_recon_imports_content_unique', ['tenant_id', 'integration_id', 'content_sha256'], true);
        $this->index('pay_reconciliation_imports', 'pay_recon_imports_recon_index', ['tenant_id', 'reconciliation_id']);

        $this->columns('pay_reconciliation_lines', [
            'import_id' => fn (Blueprint $t) => $t->unsignedBigInteger('import_id')->nullable(),
            'line_no' => fn (Blueprint $t) => $t->unsignedInteger('line_no')->nullable(),
            'side' => fn (Blueprint $t) => $t->string('side', 12)->nullable(),
            'external_id' => fn (Blueprint $t) => $t->string('external_id', 191)->nullable(),
            'transaction_at' => fn (Blueprint $t) => $t->dateTime('transaction_at')->nullable(),
            'currency_code' => fn (Blueprint $t) => $t->char('currency_code', 3)->nullable(),
            'direction' => fn (Blueprint $t) => $t->string('direction', 20)->nullable(),
            'entry_type' => fn (Blueprint $t) => $t->string('entry_type', 20)->nullable(),
            'gross_amount' => fn (Blueprint $t) => $t->decimal('gross_amount', 20, 4)->nullable(),
            'fee_amount' => fn (Blueprint $t) => $t->decimal('fee_amount', 20, 4)->nullable(),
            'net_amount' => fn (Blueprint $t) => $t->decimal('net_amount', 20, 4)->nullable(),
            'row_sha256' => fn (Blueprint $t) => $t->char('row_sha256', 64)->nullable(),
            'exception' => fn (Blueprint $t) => $t->string('exception', 40)->nullable(),
            'resolution' => fn (Blueprint $t) => $t->string('resolution', 30)->nullable(),
            'resolution_note' => fn (Blueprint $t) => $t->text('resolution_note')->nullable(),
            'resolution_reference' => fn (Blueprint $t) => $t->string('resolution_reference', 191)->nullable(),
            'resolved_by' => fn (Blueprint $t) => $t->unsignedBigInteger('resolved_by')->nullable(),
            'resolved_at' => fn (Blueprint $t) => $t->timestamp('resolved_at')->nullable(),
            'assigned_to' => fn (Blueprint $t) => $t->unsignedBigInteger('assigned_to')->nullable(),
            'investigation_note' => fn (Blueprint $t) => $t->text('investigation_note')->nullable(),
            'journal_entry_id' => fn (Blueprint $t) => $t->unsignedBigInteger('journal_entry_id')->nullable(),
            'carried_from_line_id' => fn (Blueprint $t) => $t->unsignedBigInteger('carried_from_line_id')->nullable(),
        ]);
        $this->index('pay_reconciliation_lines', 'pay_recon_lines_recon_index', ['tenant_id', 'reconciliation_id', 'side']);
        $this->index('pay_reconciliation_lines', 'pay_recon_lines_ref_index', ['tenant_id', 'provider_reference']);

        // Bank reconciliation header.
        $this->columns('acc_bank_reconciliations', [
            'workflow' => fn (Blueprint $t) => $t->string('workflow', 20)->nullable(),
            'branch_id' => fn (Blueprint $t) => $t->unsignedBigInteger('branch_id')->nullable(),
            'currency_code' => fn (Blueprint $t) => $t->char('currency_code', 3)->nullable(),
            'fiscal_period_id' => fn (Blueprint $t) => $t->unsignedBigInteger('fiscal_period_id')->nullable(),
            'import_sha256' => fn (Blueprint $t) => $t->char('import_sha256', 64)->nullable(),
            'statement_file_name' => fn (Blueprint $t) => $t->string('statement_file_name', 255)->nullable(),
            'source_evidence' => fn (Blueprint $t) => $t->string('source_evidence', 500)->nullable(),
            'previous_reconciliation_id' => fn (Blueprint $t) => $t->unsignedBigInteger('previous_reconciliation_id')->nullable(),
            'book_opening' => fn (Blueprint $t) => $t->decimal('book_opening', 20, 4)->nullable(),
            'book_closing' => fn (Blueprint $t) => $t->decimal('book_closing', 20, 4)->nullable(),
            'deposits_in_transit' => fn (Blueprint $t) => $t->decimal('deposits_in_transit', 20, 4)->nullable(),
            'outstanding_payments' => fn (Blueprint $t) => $t->decimal('outstanding_payments', 20, 4)->nullable(),
            'unrecorded_bank_debits' => fn (Blueprint $t) => $t->decimal('unrecorded_bank_debits', 20, 4)->nullable(),
            'unrecorded_bank_credits' => fn (Blueprint $t) => $t->decimal('unrecorded_bank_credits', 20, 4)->nullable(),
            'adjusted_bank_closing' => fn (Blueprint $t) => $t->decimal('adjusted_bank_closing', 20, 4)->nullable(),
            'adjusted_book_closing' => fn (Blueprint $t) => $t->decimal('adjusted_book_closing', 20, 4)->nullable(),
            'exception_count' => fn (Blueprint $t) => $t->unsignedInteger('exception_count')->nullable(),
            'version' => fn (Blueprint $t) => $t->unsignedInteger('version')->default(1),
            'supersedes_id' => fn (Blueprint $t) => $t->unsignedBigInteger('supersedes_id')->nullable(),
            'superseded_by_id' => fn (Blueprint $t) => $t->unsignedBigInteger('superseded_by_id')->nullable(),
            'assigned_to' => fn (Blueprint $t) => $t->unsignedBigInteger('assigned_to')->nullable(),
            'submitted_by' => fn (Blueprint $t) => $t->unsignedBigInteger('submitted_by')->nullable(),
            'submitted_at' => fn (Blueprint $t) => $t->timestamp('submitted_at')->nullable(),
            'returned_by' => fn (Blueprint $t) => $t->unsignedBigInteger('returned_by')->nullable(),
            'returned_at' => fn (Blueprint $t) => $t->timestamp('returned_at')->nullable(),
            'return_reason' => fn (Blueprint $t) => $t->text('return_reason')->nullable(),
            'evidence_sha256' => fn (Blueprint $t) => $t->char('evidence_sha256', 64)->nullable(),
            'lock_version' => fn (Blueprint $t) => $t->unsignedInteger('lock_version')->default(0),
        ]);
        $this->index('acc_bank_reconciliations', 'acc_bank_recon_import_unique', ['tenant_id', 'bank_account_id', 'import_sha256'], true);
        $this->index('acc_bank_reconciliations', 'acc_bank_recon_period_index', ['tenant_id', 'bank_account_id', 'period_end']);

        $this->columns('acc_bank_statement_lines', [
            'line_no' => fn (Blueprint $t) => $t->unsignedInteger('line_no')->nullable(),
            'line_type' => fn (Blueprint $t) => $t->string('line_type', 20)->nullable(),
            'row_sha256' => fn (Blueprint $t) => $t->char('row_sha256', 64)->nullable(),
            'exception' => fn (Blueprint $t) => $t->string('exception', 40)->nullable(),
            'resolution_note' => fn (Blueprint $t) => $t->text('resolution_note')->nullable(),
            'investigation_note' => fn (Blueprint $t) => $t->text('investigation_note')->nullable(),
            'assigned_to' => fn (Blueprint $t) => $t->unsignedBigInteger('assigned_to')->nullable(),
            'matched_by' => fn (Blueprint $t) => $t->unsignedBigInteger('matched_by')->nullable(),
            'match_method' => fn (Blueprint $t) => $t->string('match_method', 20)->nullable(),
            'carried_from_line_id' => fn (Blueprint $t) => $t->unsignedBigInteger('carried_from_line_id')->nullable(),
            'adjustment_journal_id' => fn (Blueprint $t) => $t->unsignedBigInteger('adjustment_journal_id')->nullable(),
        ]);
        $this->index('acc_bank_statement_lines', 'acc_bank_lines_recon_index', ['tenant_id', 'reconciliation_id', 'match_status']);

        if (!Schema::hasTable('acc_bank_book_items')) {
            Schema::create('acc_bank_book_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->unsignedBigInteger('reconciliation_id');
                $t->unsignedBigInteger('journal_line_id');
                $t->unsignedBigInteger('journal_entry_id');
                $t->date('posting_date');
                $t->string('side', 10);
                $t->decimal('amount', 20, 4);
                $t->string('reference', 191)->nullable();
                $t->string('status', 20);
                $t->unsignedBigInteger('matched_statement_line_id')->nullable();
                $t->unsignedBigInteger('carried_from_item_id')->nullable();
                $t->text('investigation_note')->nullable();
                $t->unsignedBigInteger('assigned_to')->nullable();
                $t->timestamps();
            });
        }
        $this->index('acc_bank_book_items', 'acc_bank_book_items_line_unique', ['reconciliation_id', 'journal_line_id'], true);
        $this->index('acc_bank_book_items', 'acc_bank_book_items_status_index', ['tenant_id', 'reconciliation_id', 'status']);

        if (!Schema::hasTable('reconciliation_clearances')) {
            Schema::create('reconciliation_clearances', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->string('workflow', 20);
                $t->unsignedBigInteger('reconciliation_id');
                $t->string('item_type', 30);
                $t->unsignedBigInteger('item_id');
                // Set while the clearance is in force; NULL once its reconciliation is superseded.
                $t->string('active_key', 120)->nullable();
                $t->timestamp('released_at')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        $this->index('reconciliation_clearances', 'recon_clearances_active_unique', ['tenant_id', 'workflow', 'active_key'], true);
        $this->index('reconciliation_clearances', 'recon_clearances_recon_index', ['tenant_id', 'workflow', 'reconciliation_id']);

        if (!Schema::hasTable('reconciliation_events')) {
            Schema::create('reconciliation_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->string('workflow', 20);
                $t->unsignedBigInteger('reconciliation_id');
                $t->unsignedBigInteger('line_id')->nullable();
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('event', 60);
                $t->text('note')->nullable();
                $t->json('data')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        $this->index('reconciliation_events', 'recon_events_recon_index', ['tenant_id', 'workflow', 'reconciliation_id']);

        // Make sure the new tables use InnoDB even where the server default engine is MyISAM.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach (['pay_reconciliation_imports', 'acc_bank_book_items', 'reconciliation_clearances', 'reconciliation_events'] as $table) {
                $engine = DB::selectOne('SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
                if ($engine && strcasecmp((string) $engine->e, 'InnoDB') !== 0) {
                    DB::statement("ALTER TABLE `{$table}` ENGINE=InnoDB");
                }
            }
        }

        // New permission codes and their default-role grants (inserts only; nothing is revoked).
        if (Schema::hasTable('sys_permissions') && Schema::hasTable('tenant_institutions') && Schema::hasTable('sys_role_permissions')) {
            $provisioner = app(\App\Services\Access\TenantRoleProvisioner::class);
            $provisioner->syncCatalogue();
            foreach (DB::table('tenant_institutions')->orderBy('id')->pluck('id') as $tenantId) {
                try {
                    $provisioner->ensureDefaultRoles((int) $tenantId);
                } catch (\RuntimeException $e) {
                    // Same rule as the Phase 3 migration: a role with a different scope is reported, never rewritten.
                    \Illuminate\Support\Facades\Log::warning('v1.phase5.default_roles_skipped', ['tenant_id' => $tenantId, 'reason' => $e->getMessage()]);
                }
            }
        }
    }

    public function down(): void
    {
        $used = (Schema::hasColumn('pay_reconciliations', 'workflow') && DB::table('pay_reconciliations')->whereNotNull('workflow')->exists())
            || (Schema::hasColumn('acc_bank_reconciliations', 'workflow') && DB::table('acc_bank_reconciliations')->whereNotNull('workflow')->exists())
            || (Schema::hasColumn('pay_transactions', 'settlement_key') && DB::table('pay_transactions')->whereNotNull('settlement_key')->exists());
        if ($used) {
            throw new RuntimeException('Phase 5 settlement or reconciliation records exist; rolling back would discard their evidence. Restore from backup instead.');
        }
        foreach (['reconciliation_events', 'reconciliation_clearances', 'acc_bank_book_items', 'pay_reconciliation_imports'] as $table) {
            Schema::dropIfExists($table);
        }
        $drop = [
            'pay_transactions' => ['pay_tx_settlement_key_unique', 'pay_tx_evidence_unique', 'pay_tx_settlement_status_index', 'pay_tx_source_index', 'pay_tx_provider_ref_index', 'pay_tx_recon_population_index'],
            'tenant_integrations' => ['tenant_integrations_webhook_key_unique'],
            'acc_journal_entries' => ['acc_je_source_index'],
            'pay_reconciliations' => ['pay_recon_scope_index', 'pay_recon_branch_index'],
            'pay_reconciliation_lines' => ['pay_recon_lines_recon_index', 'pay_recon_lines_ref_index'],
            'acc_bank_reconciliations' => ['acc_bank_recon_import_unique', 'acc_bank_recon_period_index'],
            'acc_bank_statement_lines' => ['acc_bank_lines_recon_index'],
        ];
        foreach ($drop as $table => $indexes) {
            foreach ($indexes as $name) {
                if ($this->hasIndex($table, $name)) {
                    try {
                        Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                    } catch (\Illuminate\Database\QueryException $e) {
                        // MariaDB 1553: a foreign key now uses this index as its supporting index. Keeping it is harmless.
                        if (($e->errorInfo[1] ?? null) !== 1553) {
                            throw $e;
                        }
                    }
                }
            }
        }
        $columns = [
            'pay_transactions' => ['integration_id', 'settlement_key', 'settlement_status', 'evidence_type', 'evidence_reference', 'evidence_recorded_by', 'evidence_confirmed_by', 'evidence_confirmed_at', 'cashbox_id', 'bank_account_id', 'journal_entry_id', 'settlement_error', 'settlement_attempts'],
            'pay_webhook_events' => ['raw_body_sha256', 'payment_transaction_id', 'delivery_count', 'last_received_at'],
            'tenant_integrations' => ['webhook_key'],
            'pay_refunds' => ['provider_reference', 'decided_at', 'decision_reason', 'payment_transaction_out_id'],
            'acc_journal_entries' => ['gl_mapping_id'],
            'acc_expenses' => ['payment_transaction_id', 'approved_at'],
        ];
        foreach ($columns as $table => $cols) {
            $present = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($table, $c)));
            if ($present) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($present));
            }
        }
        // Reconciliation columns are left in place on rollback: they are nullable and unused by the old code.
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

    private function index(string $table, string $name, array $columns, bool $unique = false): void
    {
        if (!Schema::hasTable($table) || $this->hasIndex($table, $name)) {
            return;
        }
        $before = $this->indexColumns($table);
        Schema::table($table, fn (Blueprint $t) => $unique ? $t->unique($columns, $name) : $t->index($columns, $name));
        // InnoDB silently drops an index it created implicitly for a foreign key once another index covers the
        // same columns. Keep the release schema's index (same name and columns) so the audit and later
        // migrations still find it.
        $after = $this->indexColumns($table);
        foreach (array_diff_key($before, $after) as $lost => $cols) {
            DB::statement('ALTER TABLE `' . $table . '` ADD INDEX `' . $lost . '` (' . implode(',', array_map(fn ($c) => '`' . $c . '`', $cols)) . ')');
        }
    }

    /** @return array<string, list<string>> index name => columns in order (PRIMARY excluded) */
    private function indexColumns(string $table): array
    {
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
