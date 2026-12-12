<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 route sweeps (TenantIsolationTest, StateChangingRouteGuardTest): aim every parameterised route at a real
 * record of a chosen institution, fill request bodies until validation passes, and fingerprint every table.
 */
trait RouteSweep
{
    /** Route context (URI before the parameter, earlier parameters as *) → table of the record the parameter names. */
    protected const CONTEXT_TABLES = [
        'approvals/{application}' => 'loan_applications', 'clients/groups/{group}' => 'client_groups',
        'clients/groups/*/members/{member}' => 'client_group_members', 'clients/kyc/{kyc}' => 'client_kyc_reviews',
        'clients/documents/{document}' => 'client_documents', 'clients/guarantors/{guarantor}' => 'client_guarantors',
        'clients/collaterals/{collateral}' => 'client_collaterals', 'clients/{client}' => 'client_profiles',
        'clients/*/documents/{document}' => 'client_documents', 'clients/*/contacts/{contact}' => 'client_contacts',
        'loans/products/{product}' => 'loan_products', 'loans/applications/{application}' => 'loan_applications',
        'loans/appraisals/{appraisal}' => 'loan_appraisals', 'loans/approvals/{approval}' => 'loan_approvals',
        'loans/accounts/{account}' => 'loan_accounts', 'loans/accounts/{loan}' => 'loan_accounts',
        'loans/disbursements/{id}' => 'loan_disbursements', 'loans/disbursements/{disbursement}' => 'loan_disbursements',
        'loans/schedules/{schedule}' => 'loan_schedules', 'loans/reschedules/{reschedule}' => 'loan_reschedules',
        'loans/reschedules/{id}' => 'loan_reschedules', 'loans/repayments/{repayment}' => 'loan_repayments',
        'loans/allocations/{allocation}' => 'loan_repayment_allocations', 'loans/overdue/{id}' => 'loan_accounts',
        'loans/collections/{collection}' => 'loan_collection_cases', 'loans/penalties/{penalty}' => 'loan_penalties',
        'loans/penalties/waivers/{waiver}' => 'loan_penalty_waivers', 'loans/write-offs/{write_off}' => 'loan_write_offs',
        'loans/recoveries/{recovery}' => 'loan_recoveries', 'savings/transactions/{transaction}' => 'savings_transactions',
        'savings/holds/{hold}' => 'savings_holds', 'savings/accounts/{account}' => 'savings_accounts',
        'savings/products/{product}' => 'savings_products', 'savings/interest/{interest}' => 'savings_interest_accruals',
        'payments/mobile-money/{payment}' => 'pay_transactions', 'payments/bank/{payment}' => 'pay_transactions',
        'payments/refunds/{refund}' => 'pay_refunds', 'payments/reconciliations/{reconciliation}' => 'pay_reconciliations',
        'payments/reconciliations/*/lines/{line}' => 'pay_reconciliation_lines', 'payments/settlements/{settlement}' => 'pay_transactions',
        'payments/methods/{method}' => 'pay_methods', 'payments/webhooks/{webhook}' => 'pay_webhook_events',
        'payments/{payment}' => 'pay_transactions', 'accounting/chart-of-accounts/{chart_of_account}' => 'acc_chart_of_accounts',
        'accounting/journals/{journal}' => 'acc_journal_entries', 'accounting/balances/{balance}' => 'acc_account_balances',
        'accounting/mappings/{mapping}' => 'acc_gl_mappings', 'accounting/periods/{period}' => 'acc_fiscal_periods',
        'accounting/expenses/{expense}' => 'acc_expenses', 'accounting/bank-reconciliations/{bank_reconciliation}' => 'acc_bank_reconciliations',
        'accounting/bank-reconciliations/*/lines/{line}' => 'acc_bank_statement_lines',
        'accounting/expense-categories/{expense_category}' => 'acc_expense_categories', 'accounting/vendors/{vendor}' => 'acc_vendors',
        'accounting/bank-accounts/{bank_account}' => 'acc_bank_accounts', 'accounting/cashboxes/{cashbox}' => 'acc_cashboxes',
        'accounting/cash-movements/{cash_movement}' => 'acc_cash_movements', 'reports/exports/{export}' => 'report_exports',
        'branches/assignments/{assignment}' => 'branch_user_assignments', 'branches/{branch}' => 'branch_offices',
        'users/{user}' => 'sys_users', 'roles/{role}' => 'sys_roles', 'users/role-assignments/{assignment}' => 'sys_user_roles',
        'users/direct-permissions/{grant}' => 'sys_user_permissions', 'settings/approval-limits/{approval_limit}' => 'sys_approval_limits',
        'notifications/templates/{template}' => 'notif_templates', 'notifications/delivery/{delivery}' => 'notif_delivery_logs',
        'notifications/{notification}' => 'notif_messages', 'audit/security/{security}' => 'audit_security_events',
        'audit/{audit}' => 'audit_logs', 'tenant/integrations/{integration}' => 'tenant_integrations',
        'tenant/number-sequences/{number_sequence}' => 'tenant_number_sequences',
        'tenant/kyc-requirements/{kyc_requirement}' => 'tenant_kyc_requirements', 'tenant/subscription/{subscription}' => 'sub_subscriptions',
    ];

    /** Parameters that are not record ids (a catalogue code, a report type or format, a compliance page slug). */
    protected const NOT_RECORDS = ['permissions/{permission}', 'reports/download/{type}', 'reports/download/*/{format}', 'compliance/{id}'];

    /** Tables that legitimately record a refused request (sessions, rate limits, security log). */
    protected const LOG_TABLES = ['sessions', 'cache', 'cache_locks', 'sys_cache', 'sys_cache_locks', 'audit_security_events'];


    /** @return list<string> field names of the validation errors flashed by the last request. */
    protected function validationKeys(): array
    {
        $bag = session('errors');
        if (is_array($bag)) {
            return array_keys($bag['default']['messages'] ?? $bag);
        }
        return $bag ? array_keys($bag->getBag('default')->getMessages()) : [];
    }

    protected function plausible(string $field, array $record, int $round, mixed $previous): mixed
    {
        $base = explode('.', $field)[0];
        if ($round === 0 && array_key_exists($base, $record) && $record[$base] !== null) {
            return $record[$base];
        }
        return match (true) {
            $base === 'decision' => $previous === 'approve' ? 'approved' : 'approve',
            $base === 'decision_token' => str_repeat('a', 64),
            $base === 'lock_version' => (int) ($record['lock_version'] ?? 0),
            str_ends_with($base, '_date') || $base === 'date' => now()->subDay()->format('Y-m-d'),
            in_array($base, ['window_start', 'window_end'], true) => now()->subDays($base === 'window_start' ? 2 : 1)->format('Y-m-d H:i:s'),
            str_ends_with($base, '_at') || str_ends_with($base, '_start') || str_ends_with($base, '_end')
                => is_string($previous) && strlen($previous) > 10 ? substr($previous, 0, 10) : now()->subDay()->format('Y-m-d H:i:s'),
            $base === 'priority' => 'medium',
            $base === 'direction' => 'inbound',
            $base === 'effect' => 'allow',
            $base === 'channel' => $previous === 'sms' ? 'email' : 'sms',
            $base === 'recipient' => $previous === '+255700000001' ? 'probe@example.test' : '+255700000001',
            $base === 'locale' => 'en',
            $base === 'source_type' => \App\Services\Settlement\SettlementSources::types()[0] ?? 'loan_repayment',
            str_ends_with($base, 'timezone') => 'Africa/Dar_es_Salaam',
            str_ends_with($base, '_minutes') => 0,
            $base === 'assigned_to' => (int) $this->other->owner->id,
            in_array($base, ['note', 'reason', 'owner_reason', 'notes', 'description', 'name', 'source_evidence'], true) => 'Cross-tenant probe',
            $base === 'timing' => 1,
            $base === 'action_type' => 'call',
            str_ends_with($base, '_file') => null,
            str_ends_with($base, '_number') && $base !== 'journal_number' => 2,
            $base === 'kind' => 'statement',
            $base === 'statement_lines' => "date,description,reference,debit,credit,type\n2026-03-02,X,CAP-ISO,,1.0000,transaction\n",
            str_starts_with($base, 'is_') || str_starts_with($base, 'allow') => 1,
            $base === 'status' => 'active',
            $base === 'scope' => 'tenant',
            $base === 'currency_code' => 'TZS',
            $base === 'transaction_type' => 'loan_approval',
            $base === 'lines' => [['account_id' => 1, 'debit' => '1.0000', 'credit' => '0'], ['account_id' => 2, 'debit' => '0', 'credit' => '1.0000']],
            str_contains($base, 'amount') || str_contains($base, 'balance') || str_contains($base, 'fee') || str_contains($base, 'rate') => '100',
            str_ends_with($base, '_id') || $base === 'item_id' => 1,
            default => 'XREF-' . $round,
        };
    }

    /** An open 2026 fiscal year for the outsider, so its own period checks pass and the call reaches the record lookup. */
    protected function openYear(int $tenant): void
    {
        $year = DB::table('acc_fiscal_years')->insertGetId(['tenant_id' => $tenant, 'name' => 'FY2026', 'start_date' => '2026-01-01',
            'end_date' => '2026-12-31', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        foreach (range(1, 12) as $m) {
            $start = sprintf('2026-%02d-01', $m);
            DB::table('acc_fiscal_periods')->insert(['tenant_id' => $tenant, 'fiscal_year_id' => $year, 'period_number' => $m,
                'start_date' => $start, 'end_date' => date('Y-m-t', strtotime($start)), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Inserts one synthetic P5 row in a table the screens above did not reach: required columns get type-correct
     * placeholders, foreign keys point at a P5 row of the referenced table (created the same way when missing).
     * Isolation fixture only: no money moves and nothing here is read as a balance.
     */
    protected function syntheticRow(string $table, int $tenant, int $depth = 0): int
    {
        $this->assertLessThan(5, $depth, "Foreign-key chain too deep while filling {$table}");
        $db = DB::selectOne('select database() as db')->db;
        $foreign = [];
        foreach (DB::select('select COLUMN_NAME c, REFERENCED_TABLE_NAME t from information_schema.KEY_COLUMN_USAGE
            where TABLE_SCHEMA = ? and TABLE_NAME = ? and REFERENCED_TABLE_NAME is not null', [$db, $table]) as $fk) {
            $foreign[$fk->c] = $fk->t;
        }
        $row = [];
        foreach (DB::select('select COLUMN_NAME c, DATA_TYPE d, COLUMN_TYPE ct, IS_NULLABLE n, COLUMN_DEFAULT def, EXTRA x,
            CHARACTER_MAXIMUM_LENGTH len from information_schema.COLUMNS where TABLE_SCHEMA = ? and TABLE_NAME = ? order by ORDINAL_POSITION',
            [$db, $table]) as $col) {
            if (str_contains($col->x, 'auto_increment') || str_contains($col->x, 'GENERATED')) {
                continue;
            }
            if ($col->c === 'tenant_id') {
                $row[$col->c] = $tenant;
                continue;
            }
            if (isset($foreign[$col->c]) && $col->n === 'NO') {
                $target = $foreign[$col->c];
                $q = DB::table($target);
                if (Schema::hasColumn($target, 'tenant_id')) {
                    $q->where('tenant_id', $tenant);
                }
                $row[$col->c] = $q->max('id') ?? ($target === 'sys_users' ? $this->t->owner->id : $this->syntheticRow($target, $tenant, $depth + 1));
                continue;
            }
            if ($col->n === 'YES' || $col->def !== null) {
                continue;
            }
            $row[$col->c] = match (true) {
                $col->d === 'enum' => trim(explode(',', substr($col->ct, 5, -1))[0], "'"),
                in_array($col->d, ['tinyint', 'smallint', 'int', 'bigint', 'mediumint'], true) => str_ends_with($col->c, '_id') ? 1 : 0,
                in_array($col->d, ['decimal', 'double', 'float'], true) => '0',
                $col->d === 'date' => '2026-03-02',
                in_array($col->d, ['datetime', 'timestamp'], true) => '2026-03-02 10:00:00',
                in_array($col->d, ['json', 'longtext', 'mediumtext', 'text'], true) => '{}',
                default => substr('ISO-' . $table . '-' . bin2hex(random_bytes(4)), 0, (int) ($col->len ?: 40)),
            };
        }
        return (int) DB::table($table)->insertGetId($row);
    }

    /** The route's URI with every parameter replaced by a P5 record id, or null when a parameter cannot be aimed at P5. */
    protected function victimPath(Route $route, int $victim, array $tables, ?array &$missing): ?string
    {
        $missing = [];
        $template = explode('/', $route->uri());
        $segments = $template;
        $parentId = null;
        foreach ($template as $i => $segment) {
            if (!preg_match('/^\{(\w+)\??\}$/', $segment, $m)) {
                continue;
            }
            $context = preg_replace('/\{\w+\??\}/', '*', implode('/', array_slice($template, 0, $i))) . '/' . $segment;
            if (in_array($context, self::NOT_RECORDS, true)) {
                $missing[] = "{$m[1]}: not a record id";
                continue;
            }
            $table = self::CONTEXT_TABLES[$context] ?? null;
            if ($table === null || !in_array($table, $tables, true)) {
                $missing[] = "{$context}: no table";
                continue;
            }
            if ($table === 'sys_users') {
                $id = DB::table('tenant_users')->where('tenant_id', $victim)->where('is_owner', false)->max('user_id');
            } else {
                $query = DB::table($table)->where('tenant_id', $victim);
                // A nested record must belong to its parent, so a refusal is about the institution, not a mismatch.
                if ($parentId !== null && Schema::hasColumn($table, 'reconciliation_id')) {
                    $query->where('reconciliation_id', $parentId);
                } elseif ($parentId !== null && $table === 'client_group_members') {
                    $query->where('group_id', $parentId);
                } elseif ($parentId !== null && Schema::hasColumn($table, 'client_id')) {
                    $query->where('client_id', $parentId);
                }
                $id = $query->max('id');
            }
            if ($id === null) {
                $missing[] = "{$context}: no P5 row in {$table}";
                continue;
            }
            $segments[$i] = (string) $id;
            $parentId = (int) $id;
        }

        return $missing === [] ? implode('/', $segments) : null;
    }

    /** The P5 row named by the route's last parameter, used to fill a realistic request body. */
    protected function targetRow(Route $route, string $path): array
    {
        $template = explode('/', $route->uri());
        $actual = explode('/', $path);
        for ($i = count($template) - 1; $i >= 0; $i--) {
            if (str_starts_with($template[$i], '{')) {
                $context = preg_replace('/\{\w+\??\}/', '*', implode('/', array_slice($template, 0, $i))) . '/' . $template[$i];
                $table = self::CONTEXT_TABLES[$context] ?? null;
                return $table ? (array) (DB::table($table)->where('id', (int) $actual[$i])->first() ?? []) : [];
            }
        }
        return [];
    }

    /** @return array<string,string> table → checksum (InnoDB, sees this connection's uncommitted test transaction). */
    protected function fingerprint(array $tables): array
    {
        $tables = array_values(array_diff($tables, self::LOG_TABLES));
        $out = [];
        foreach (DB::select('CHECKSUM TABLE ' . implode(', ', array_map(fn ($t) => "`{$t}`", $tables))) as $row) {
            $out[substr($row->Table, strpos($row->Table, '.') + 1)] = (string) $row->Checksum;
        }
        return $out;
    }
}
