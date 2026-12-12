<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Reviewed handling of factory-generated configuration residue (V1-D24, V1-D47).
 *
 *   php artisan v1:seed-residue                 list only (default, changes nothing)
 *   php artisan v1:seed-residue --apply         deactivate the configuration rows listed as "deactivate"
 *   php artisan v1:seed-residue --revert        restore rows this command deactivated, from its audit records
 *
 * Only configuration rows that match every factory signature are changed, and only by switching
 * an existing flag off (loan_product_fees.active, tenant_kyc_requirements.is_required). Nothing is
 * deleted, no identifier or name is rewritten, and financial rows are only reported. Every change
 * writes an audit_logs row (tenant of the changed row) holding the before and after values, which
 * --revert uses. Run it on a verified backup first; it is not part of the upgrade.
 */
final class V1SeedResidue extends Command
{
    public const ACTION = 'v1.seed_residue.deactivated';
    public const REVERT_ACTION = 'v1.seed_residue.reverted';

    protected $signature = 'v1:seed-residue {--apply : Deactivate the matching configuration rows} {--revert : Restore rows this command deactivated} {--json= : Write the report to this path}';

    protected $description = 'List (and optionally deactivate) factory-generated configuration residue without deleting anything';

    public function handle(): int
    {
        if ($this->option('apply') && $this->option('revert')) {
            $this->error('Use either --apply or --revert, not both.');
            return self::FAILURE;
        }
        if ($this->option('revert')) {
            return $this->revert();
        }

        $report = ['deactivate' => $this->deactivatable(), 'report_only' => $this->reportOnly()];
        $rows = [];
        foreach ($report['deactivate'] as $r) {
            $rows[] = ['deactivate', $r['table'], $r['id'], $r['tenant_id'], $r['column'].': '.$r['from'].' -> '.$r['to'], $r['label']];
        }
        foreach ($report['report_only'] as $r) {
            $rows[] = ['report only', $r['table'], implode(',', $r['ids']), '', $r['column'], $r['reason']];
        }
        $this->table(['Action', 'Table', 'Id(s)', 'Tenant', 'Change / column', 'Detail'], $rows);

        if ($path = $this->option('json')) {
            file_put_contents((string) $path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        if (!$this->option('apply')) {
            $this->info(count($report['deactivate']).' row(s) would be deactivated. Nothing was changed; pass --apply to change them.');
            return self::SUCCESS;
        }

        $changed = 0;
        foreach ($report['deactivate'] as $r) {
            $changed += DB::transaction(function () use ($r): int {
                $row = DB::table($r['table'])->where('id', $r['id'])->lockForUpdate()->first();
                // Re-check under lock: only a row still matching the signature and still "on" is changed.
                if (!$row || !$this->matches($r['table'], $row) || (string) $row->{$r['column']} !== (string) $r['from']) {
                    return 0;
                }
                DB::table($r['table'])->where('id', $r['id'])->update([$r['column'] => $r['to']]);
                $this->audit((int) $row->tenant_id, self::ACTION, $r['table'], (int) $r['id'], [$r['column'] => (int) $r['from']], [$r['column'] => (int) $r['to']]);
                return 1;
            });
        }
        Log::notice('v1.seed_residue.applied', ['changed' => $changed]);
        $this->info("Deactivated {$changed} row(s). Each change is in audit_logs as ".self::ACTION.'; use --revert to restore.');
        return self::SUCCESS;
    }

    /** @return list<array{table:string,id:int,tenant_id:int,column:string,from:int,to:int,label:string}> */
    public function deactivatable(): array
    {
        $out = [];
        if (Schema::hasTable('loan_product_fees') && Schema::hasColumn('loan_product_fees', 'active')) {
            foreach (DB::table('loan_product_fees')->whereNull('created_at')->where('active', 1)->orderBy('id')->get() as $row) {
                if ($this->matches('loan_product_fees', $row)) {
                    $out[] = ['table' => 'loan_product_fees', 'id' => (int) $row->id, 'tenant_id' => (int) $row->tenant_id,
                        'column' => 'active', 'from' => 1, 'to' => 0,
                        'label' => "{$row->fee_code} / {$row->calculation_method} / {$row->charge_event}"];
                }
            }
        }
        if (Schema::hasTable('tenant_kyc_requirements') && Schema::hasColumn('tenant_kyc_requirements', 'is_required')) {
            foreach (DB::table('tenant_kyc_requirements')->whereNull('created_at')->where('is_required', 1)->orderBy('id')->get() as $row) {
                if ($this->matches('tenant_kyc_requirements', $row)) {
                    $out[] = ['table' => 'tenant_kyc_requirements', 'id' => (int) $row->id, 'tenant_id' => (int) $row->tenant_id,
                        'column' => 'is_required', 'from' => 1, 'to' => 0, 'label' => (string) $row->document_type];
                }
            }
        }
        return $out;
    }

    /** Every factory signature must hold; a row an institution created or edited never matches. */
    public function matches(string $table, object $row): bool
    {
        if ($row->created_at !== null || ($row->updated_at ?? null) !== null) {
            return false;
        }
        return match ($table) {
            'loan_product_fees' => (bool) preg_match('/^LOAN_P-\d{4}$/', (string) $row->fee_code)
                && (bool) preg_match('/^Charge Event \d+$/', (string) $row->charge_event)
                && (bool) preg_match('/^Name \d+$/', (string) $row->name)
                && !in_array((string) $row->calculation_method, ['fixed', 'percentage'], true),
            'tenant_kyc_requirements' => (bool) preg_match('/^Document Type \d+$/', (string) $row->document_type)
                && (json_decode((string) $row->validation_rules, true)['seeded'] ?? false) === true,
            default => false,
        };
    }

    /** @return list<array{table:string,column:string,ids:list<int>,reason:string}> */
    public function reportOnly(): array
    {
        $checks = [
            ['sys_user_permissions', 'effect', '/^Effect \d+$/', 'Ignored by the permission resolver (neither allow nor deny); left as found.'],
            ['sys_roles', 'scope', '/^Scope \d+$/', 'Unknown scope; role grants are reviewed by the institution owner.'],
            ['sys_permissions', 'code', '/^SYS_PE-\d{4}$/', 'Not referenced by any route or policy; left as found.'],
        ];
        foreach (['loan_repayments', 'loan_disbursements', 'savings_transactions', 'pay_transactions', 'acc_journal_entries'] as $t) {
            $checks[] = [$t, 'status', '/^active$/', 'Financial row with a legacy status; never changed by this command.'];
        }
        $out = [];
        foreach ($checks as [$table, $column, $pattern, $reason]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }
            $ids = [];
            foreach (DB::table($table)->whereNull('created_at')->orderBy('id')->limit(500)->get(['id', $column]) as $row) {
                if (preg_match($pattern, (string) $row->{$column})) {
                    $ids[] = (int) $row->id;
                }
            }
            if ($ids) {
                $out[] = ['table' => $table, 'column' => $column, 'ids' => $ids, 'reason' => $reason];
            }
        }
        return $out;
    }

    private function revert(): int
    {
        $restored = 0;
        $entries = DB::table('audit_logs')->where('action', self::ACTION)->orderByDesc('id')->get();
        foreach ($entries as $entry) {
            $table = (string) $entry->entity_type;
            if (!in_array($table, ['loan_product_fees', 'tenant_kyc_requirements'], true)) {
                continue;
            }
            $before = json_decode((string) $entry->before_values, true) ?: [];
            $after = json_decode((string) $entry->after_values, true) ?: [];
            $column = (string) array_key_first($before);
            if ($column === '' || !array_key_exists($column, $after)) {
                continue;
            }
            $restored += DB::transaction(function () use ($table, $entry, $column, $before, $after): int {
                $row = DB::table($table)->where('id', $entry->entity_id)->lockForUpdate()->first();
                // Only restore a row nobody has changed since (still at the value this command set).
                if (!$row || (string) $row->{$column} !== (string) $after[$column]) {
                    return 0;
                }
                DB::table($table)->where('id', $entry->entity_id)->update([$column => $before[$column]]);
                $this->audit((int) $row->tenant_id, self::REVERT_ACTION, $table, (int) $entry->entity_id, $after, $before);
                return 1;
            });
        }
        Log::notice('v1.seed_residue.reverted', ['restored' => $restored]);
        $this->info("Restored {$restored} row(s).");
        return self::SUCCESS;
    }

    private function audit(int $tenantId, string $action, string $table, int $id, array $before, array $after): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantId,
            'actor_user_id' => null,
            'action' => $action,
            'entity_type' => $table,
            'entity_id' => $id,
            'before_values' => json_encode($before),
            'after_values' => json_encode($after),
            'ip_address' => null,
            'user_agent' => 'artisan v1:seed-residue',
            'correlation_id' => (string) \Illuminate\Support\Str::uuid(),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
