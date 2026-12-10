<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Support\TenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Security contract:
 *  - Every query must be tenant scoped.
 *  - Non-owner records must ALSO be branch scoped; missing branch_id => unavailable, never tenant-wide.
 *  - No branch assignment => no rows, not all branches.
 *  - Authorization happens before querying metrics or exporting.
 */
final class TenantDashboardService
{
    private array $tableExists = [];
    private array $columnExists = [];
    private const GROUPS = ['tenant', 'branch', 'accountant', 'cashier', 'loan-officer', 'client'];
    private const ROLE_GROUPS = [
        'branch' => ['branch_manager', 'branch-manager', 'branch manager', 'branch', 'manager'],
        'accountant' => ['accountant', 'finance_officer', 'finance officer', 'finance_manager', 'finance manager'],
        'cashier' => ['cashier', 'teller'],
        'loan-officer' => ['loan_officer', 'loan-officer', 'loan officer', 'credit_officer', 'credit officer'],
        'client' => ['client', 'customer', 'borrower'],
    ];
    private const GROUP_METRICS = [
        'tenant' => ['clients', 'active_clients', 'new_clients', 'active_loans', 'portfolio', 'par30', 'savings', 'pending_applications', 'new_applications', 'repayments', 'cash_movement', 'journal_entries', 'branches'],
        'branch' => ['clients', 'active_clients', 'new_clients', 'active_loans', 'portfolio', 'par30', 'savings', 'pending_applications', 'new_applications', 'repayments', 'cash_movement'],
        'accountant' => ['portfolio', 'par30', 'savings', 'repayments', 'cash_movement', 'journal_entries', 'active_loans'],
        'cashier' => ['repayments', 'cash_movement', 'savings', 'active_clients', 'new_clients'],
        'loan-officer' => ['clients', 'active_clients', 'new_clients', 'active_loans', 'portfolio', 'par30', 'pending_applications', 'new_applications', 'repayments'],
        'client' => ['active_loans', 'portfolio', 'savings', 'pending_applications', 'repayments'],
    ];

    public function context(Request $request, TenantAccess $access): array
    {
        $tenantId = (int) $access->id();
        $userId = (int) $request->user()->getAuthIdentifier();
        abort_unless($tenantId > 0 && $userId > 0, 403);
        // Tenant membership and ownership are explicitly resolved from the shared schema.
        // Never infer ownership from tenant.view or a broad permission.
        abort_unless($this->has('tenant_users') && $this->column('tenant_users', 'is_owner'), 503, 'Tenant membership schema is not configured.');
        $membership = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('status', 'active')->first(['is_owner']);
        abort_unless($membership, 403, 'Active institution membership required.');
        $owner = (bool) $membership->is_owner;
        $roles = $owner ? [] : $this->roles($tenantId, $userId);
        $group = $owner ? 'tenant' : $this->groupFromRoles($roles);
        // Permission grants are authoritative; role names only select the presentation.
        // A generic dashboard grant defaults to a branch-scoped staff view.
        $genericGrant = $access->canManage('tenant.dashboard.view');
        $groupGrants = [];
        foreach (self::GROUPS as $candidate) {
            $groupGrants[$candidate] = $access->canManage('dashboard.' . $candidate . '.view');
        }
        if (!$owner && $group === null) {
            foreach (['branch', 'accountant', 'cashier', 'loan-officer', 'client'] as $candidate) {
                if ($groupGrants[$candidate]) { $group = $candidate; break; }
            }
            if ($group === null && $genericGrant) $group = 'branch';
        }
        $allowed = $owner || ($group !== null && ($genericGrant || $groupGrants[$group]));
        $canExport = $allowed && $group !== 'client' && ($owner || $access->canManage('dashboard.export'));
        $assigned = $owner ? [] : $this->assignedBranchIds($tenantId, $userId);
        $branches = $this->branches($tenantId, $owner ? null : $assigned);
        $clientId = null;
        if ($group === 'client' && $allowed) {
            // Never accept a client ID from request parameters. Require an explicit identity link.
            $clientId = $this->linkedClientId($tenantId, $userId);
            $allowed = $clientId !== null;
        }
        return [
            'tenant_id' => $tenantId, 'user_id' => $userId, 'owner' => $owner,
            'group' => $group ?? 'none', 'allowed' => $allowed, 'can_export' => $canExport,
            'assigned_branch_ids' => $assigned, 'branches' => $branches, 'client_id' => $clientId,
            'scope_label' => $owner ? 'All institution branches' : ($group === 'client' ? 'My account only' : 'Assigned branches only'),
            'currency' => $this->tenantCurrency($tenantId),
        ];
    }

    public function filters(Request $request, array $context): array
    {
        $v = $request->validate([
            'period' => ['nullable', 'in:7,30,90,365,custom'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $period = (string) ($v['period'] ?? '30');
        $today = CarbonImmutable::today();
        if ($period === 'custom') {
            if (!isset($v['from'], $v['to'])) {
                throw ValidationException::withMessages(['from' => 'Select both dates for a custom period.']);
            }
            $from = CarbonImmutable::parse($v['from']);
            $to = CarbonImmutable::parse($v['to']);
        } else {
            $from = $today->subDays(((int) $period) - 1);
            $to = $today;
        }
        if ($from->gt($to) || $to->gt($today) || $from->lt($today->subDays(365))) {
            throw ValidationException::withMessages(['from' => 'Select a valid date range within the last 365 days.']);
        }
        if ($context['group'] === 'client' && isset($v['branch_id'])) abort(403, 'Client branch filtering is not permitted.');
        $branch = isset($v['branch_id']) ? (int) $v['branch_id'] : null;
        if ($branch !== null) {
            $allowedIds = $context['owner']
                ? array_map(static fn ($b) => (int) $b->id, $context['branches'])
                : $context['assigned_branch_ids'];
            abort_unless(in_array($branch, $allowedIds, true), 403, 'Branch access denied.');
        }
        return [
            'period' => $period, 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'branch_id' => $branch,
            'branch_ids' => $branch !== null ? [$branch] : ($context['owner'] ? null : $context['assigned_branch_ids']),
        ];
    }

    public function data(array $context, array $filters): array
    {
        abort_unless($context['allowed'] && in_array($context['group'], self::GROUPS, true), 403);
        if ($context['group'] === 'client') return $this->clientData($context, $filters);
        $specs = $this->metricSpecs();
        $cards = [];
        foreach (self::GROUP_METRICS[$context['group']] as $key) {
            $spec = $specs[$key];
            $value = $this->metric($key, $spec, $context, $filters);
            $cards[] = ['key' => $key, 'label' => $spec['label'], 'value' => $value, 'note' => $spec['note'] ?? null,
                'money' => (bool) ($spec['money'] ?? false)];
        }
        return [
            'cards' => $cards,
            'status_rows' => in_array($context['group'], ['tenant', 'branch', 'loan-officer'], true) ? $this->statusRows($context, $filters) : [],
            'recent' => in_array($context['group'], ['tenant', 'branch', 'loan-officer'], true) ? $this->recentApplications($context, $filters) : [],
            'trend' => in_array($context['group'], ['tenant', 'branch', 'loan-officer'], true) ? $this->applicationTrend($context, $filters) : [],
            'missing' => array_values(array_map(static fn ($card) => $card['label'], array_filter($cards, static fn ($card) => $card['value'] === null))),
            'generated_at' => now()->toDateTimeString(),
        ];
    }

    private function linkedClientId(int $tenantId, int $userId): ?int
    {
        if (!$this->has('client_profiles') || !$this->column('client_profiles', 'user_id')) return null;
        $id = DB::table('client_profiles')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->value('id');
        return $id ? (int) $id : null;
    }

    private function clientData(array $context, array $filters): array
    {
        $clientId = $context['client_id'];
        abort_unless($clientId, 403);
        $cards = [];
        $specs = $this->metricSpecs();
        foreach (self::GROUP_METRICS['client'] as $key) {
            $spec = $specs[$key];
            $table = $spec['table'];
            $value = null;
            if ($this->has($table) && $this->column($table, 'tenant_id') && $this->column($table, 'client_id')) {
                $q = DB::table($table)->where('tenant_id', $context['tenant_id'])->where('client_id', $clientId);
                if (isset($spec['status']) && $this->column($table, 'status')) $q->whereIn('status', $spec['status']);
                if (isset($spec['date']) && $this->column($table, $spec['date'])) {
                    $q->whereBetween($spec['date'], [$filters['from'] . ' 00:00:00', $filters['to'] . ' 23:59:59']);
                }
                if ($spec['op'] === 'count') $value = $q->count();
                elseif ($spec['op'] === 'sum' && $this->column($table, $spec['field']) && $context['currency'] !== 'Currency not configured') {
                    $currencies = $this->column($table, 'currency_code') ? (clone $q)->distinct()->limit(2)->pluck('currency_code')->all() : [];
                    if (!$currencies || (count($currencies) === 1 && $currencies[0] === $context['currency'])) $value = (string) $q->sum($spec['field']);
                }
            }
            $cards[] = ['key' => $key, 'label' => $spec['label'], 'value' => $value, 'note' => $spec['note'] ?? null, 'money' => (bool) ($spec['money'] ?? false)];
        }
        $profile = DB::table('client_profiles')->where('tenant_id', $context['tenant_id'])->where('id', $clientId)->first();
        $recent = [];
        if ($this->has('loan_applications') && $this->column('loan_applications', 'client_id')) {
            $fields = ['id'];
            foreach (['application_number', 'status', 'requested_amount', 'created_at'] as $field) {
                if ($this->column('loan_applications', $field)) $fields[] = $field;
            }
            $recent = DB::table('loan_applications')->where('tenant_id', $context['tenant_id'])
                ->where('client_id', $clientId)->orderByDesc('id')->limit(8)->get($fields)->map(fn ($r) => (array) $r)->all();
        }
        return ['cards' => $cards, 'status_rows' => [], 'recent' => $recent, 'trend' => [],
            'profile' => $profile, 'missing' => array_values(array_map(fn ($c) => $c['label'], array_filter($cards, fn ($c) => $c['value'] === null))),
            'generated_at' => now()->toDateTimeString()];
    }

    private function metricSpecs(): array
    {
        return [
            'clients' => ['label' => 'Total clients', 'table' => 'client_profiles', 'op' => 'count'],
            'active_clients' => ['label' => 'Active clients', 'table' => 'client_profiles', 'op' => 'count', 'status' => ['active']],
            'new_clients' => ['label' => 'New clients (period)', 'table' => 'client_profiles', 'op' => 'count', 'date' => 'created_at'],
            'active_loans' => ['label' => 'Active loans', 'table' => 'loan_accounts', 'op' => 'count', 'status' => ['active', 'overdue']],
            'portfolio' => ['label' => 'Outstanding principal', 'table' => 'loan_accounts', 'op' => 'sum', 'field' => 'principal_outstanding', 'status' => ['active', 'overdue'], 'money' => true, 'note' => 'Current balance; not date-filtered'],
            'par30' => ['label' => 'PAR30 (%)', 'table' => 'loan_accounts', 'op' => 'par30', 'status' => ['active', 'overdue'], 'note' => '30+ days past due / outstanding principal'],
            'savings' => ['label' => 'Savings ledger balance', 'table' => 'savings_accounts', 'op' => 'sum', 'field' => 'ledger_balance', 'status' => ['active'], 'money' => true, 'note' => 'Current balance; not date-filtered'],
            'pending_applications' => ['label' => 'Pending applications', 'table' => 'loan_applications', 'op' => 'count', 'status' => ['submitted', 'under_review']],
            'new_applications' => ['label' => 'New applications (period)', 'table' => 'loan_applications', 'op' => 'count', 'date' => 'created_at'],
            'repayments' => ['label' => 'Recorded repayments (period)', 'table' => 'loan_repayments', 'op' => 'sum', 'field' => 'amount', 'date' => 'received_at', 'status' => ['posted', 'reversed', 'reversal'], 'money' => true, 'note' => 'Includes reversals; grouped by receipt date'],
            'cash_movement' => ['label' => 'Cash movements (period)', 'table' => 'acc_cash_movements', 'op' => 'sum', 'field' => 'amount', 'date' => 'posted_at', 'money' => true, 'note' => 'Gross movements, not net cash flow'],
            'journal_entries' => ['label' => 'Journal entries (period)', 'table' => 'acc_journal_entries', 'op' => 'count', 'date' => 'created_at'],
            'branches' => ['label' => 'Institution branches', 'table' => 'branch_offices', 'op' => 'count'],
        ];
    }

    private function metric(string $key, array $spec, array $context, array $filters): int|string|null
    {
        $table = $spec['table'];
        $q = $this->scoped($table, $context, $filters);
        if ($q === null) return null;
        if (isset($spec['status'])) {
            if (!$this->column($table, 'status')) return null;
            $q->whereIn('status', $spec['status']);
        }
        if (isset($spec['date'])) {
            if (!$this->column($table, $spec['date'])) return null;
            $q->where($spec['date'], '>=', $filters['from'] . ' 00:00:00')
                ->where($spec['date'], '<=', $filters['to'] . ' 23:59:59');
        }
        // Never aggregate monetary balances from different currencies into one figure.
        if (($spec['money'] ?? false) || $spec['op'] === 'par30') {
            if ($this->column($table, 'currency_code')) {
                $currencies = (clone $q)->distinct()->limit(2)->pluck('currency_code')->all();
                if (count($currencies) > 1 || (count($currencies) === 1 && (string) $currencies[0] !== $context['currency'])) return null;
            } elseif ($context['currency'] === 'Currency not configured') {
                return null;
            }
        }
        if ($spec['op'] === 'count') return $q->count();
        if ($spec['op'] === 'sum') {
            if (!$this->column($table, $spec['field'])) return null;
            return (string) ($q->sum($spec['field']) ?? '0');
        }
        if ($spec['op'] === 'par30') {
            if (!$this->column($table, 'principal_outstanding') || !$this->column($table, 'days_past_due')) return null;
            $base = (string) ((clone $q)->sum('principal_outstanding') ?? '0');
            $risk = (string) ((clone $q)->where('days_past_due', '>=', 30)->sum('principal_outstanding') ?? '0');
            if ((float) $base <= 0) return '0.00';
            return function_exists('bcdiv') && function_exists('bcmul')
                ? bcmul(bcdiv($risk, $base, 8), '100', 2)
                : number_format(((float) $risk / (float) $base) * 100, 2, '.', '');
        }
        return null;
    }

    private function statusRows(array $context, array $filters): array
    {
        $rows = [];
        foreach (['client_profiles' => 'Clients', 'loan_accounts' => 'Loans', 'loan_applications' => 'Applications'] as $table => $label) {
            $q = $this->scoped($table, $context, $filters);
            if ($q === null || !$this->column($table, 'status')) continue;
            foreach ($q->selectRaw('status, COUNT(*) AS total')->groupBy('status')->orderBy('status')->get() as $r) {
                $rows[] = ['label' => $label . ' · ' . ($r->status ?: 'Unspecified'), 'value' => (int) $r->total];
            }
        }
        return $rows;
    }

    private function recentApplications(array $context, array $filters): array
    {
        $q = $this->scoped('loan_applications', $context, $filters);
        if ($q === null || !$this->column('loan_applications', 'created_at')) return [];
        $fields = ['id', 'created_at'];
        foreach (['application_number', 'status', 'requested_amount', 'branch_id'] as $f) {
            if ($this->column('loan_applications', $f)) $fields[] = $f;
        }
        return $q->where('created_at', '>=', $filters['from'] . ' 00:00:00')
            ->where('created_at', '<=', $filters['to'] . ' 23:59:59')
            ->orderByDesc('created_at')->limit(10)->get($fields)->map(static fn ($r) => (array) $r)->all();
    }

    private function applicationTrend(array $context, array $filters): array
    {
        $q = $this->scoped('loan_applications', $context, $filters);
        if ($q === null || !$this->column('loan_applications', 'created_at')) return [];
        $rows = $q->where('created_at', '>=', $filters['from'] . ' 00:00:00')
            ->where('created_at', '<=', $filters['to'] . ' 23:59:59')
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at)')->orderBy('day')->get();
        return $rows->map(static fn ($r) => ['date' => (string) $r->day, 'count' => (int) $r->total])->all();
    }

    private function scoped(string $table, array $context, array $filters): ?Builder
    {
        if (!$this->has($table) || !$this->column($table, 'tenant_id')) return null;
        $q = DB::table($table)->where('tenant_id', $context['tenant_id']);
        $ids = $filters['branch_ids'];
        if ($ids !== null) {
            // Never leak unassigned branches or tenant-wide totals to a non-owner.
            if (!$this->column($table, 'branch_id')) return null;
            if ($ids === []) return $q->whereRaw('1 = 0');
            return $q->whereIn('branch_id', $ids);
        }
        return $q;
    }

    private function roles(int $tenantId, int $userId): array
    {
        if (!$this->has('sys_user_roles') || !$this->has('sys_roles')) return [];
        $q = DB::table('sys_user_roles as ur')->join('sys_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId);
        if ($this->column('sys_roles', 'tenant_id')) $q->where('r.tenant_id', $tenantId);
        $fields = [];
        if ($this->column('sys_roles', 'code')) $fields[] = 'r.code';
        if ($this->column('sys_roles', 'name')) $fields[] = 'r.name';
        if (!$fields) return [];
        $roles = [];
        foreach ($q->get($fields) as $r) foreach ($fields as $f) {
            $value = strtolower(trim((string) ($r->{substr($f, 2)} ?? '')));
            if ($value !== '') $roles[] = $value;
        }
        return array_unique($roles);
    }

    private function groupFromRoles(array $roles): ?string
    {
        foreach (['client', 'branch', 'accountant', 'cashier', 'loan-officer'] as $group) {
            $names = self::ROLE_GROUPS[$group];
            if (array_intersect($roles, $names)) return $group;
        }
        return null;
    }

    private function assignedBranchIds(int $tenantId, int $userId): array
    {
        if (!$this->has('branch_user_assignments') || !$this->has('branch_offices')) return [];
        $q = DB::table('branch_user_assignments as a')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'a.branch_id')->on('b.tenant_id', '=', 'a.tenant_id');
            })->where('a.tenant_id', $tenantId)->where('a.user_id', $userId);
        if ($this->column('branch_user_assignments', 'ended_at')) $q->whereNull('a.ended_at');
        if ($this->column('branch_user_assignments', 'assigned_at')) $q->where('a.assigned_at', '<=', now());
        if ($this->column('branch_offices', 'status')) $q->where('b.status', 'active');
        return array_map('intval', $q->distinct()->pluck('a.branch_id')->all());
    }

    private function branches(int $tenantId, ?array $allowed): array
    {
        if (!$this->has('branch_offices')) return [];
        $q = DB::table('branch_offices')->where('tenant_id', $tenantId);
        if ($allowed !== null) $q->whereIn('id', $allowed ?: [-1]);
        $fields = ['id'];
        foreach (['name', 'code'] as $f) if ($this->column('branch_offices', $f)) $fields[] = $f;
        return $q->orderBy('id')->get($fields)->all();
    }

    private function tenantCurrency(int $tenantId): string
    {
        if (!$this->has('tenant_institutions') || !$this->column('tenant_institutions', 'currency_code')) return 'Currency not configured';
        return (string) (DB::table('tenant_institutions')->where('id', $tenantId)->value('currency_code') ?: 'Currency not configured');
    }

    private function has(string $table): bool
    {
        return $this->tableExists[$table] ??= Schema::hasTable($table);
    }

    private function column(string $table, string $column): bool
    {
        if (!$this->has($table)) return false;
        return $this->columnExists[$table . '.' . $column] ??= Schema::hasColumn($table, $column);
    }
}
