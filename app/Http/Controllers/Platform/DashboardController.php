<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SaaS PLATFORM dashboard, never a tenant financial operations dashboard.
 *
 * The platform administrator sees subscription/billing records, tenant counts,
 * aggregate usage indicators and system alerts, not individual client records.
 * Uses the original 99-table shared-schema database names (no model assumptions).
 * Monetary values remain DECIMAL strings and are never combined across currencies.
 */
final class DashboardController extends Controller
{
    private const ALLOWED_PERIODS = [7, 30, 90, 365];

    /** Adjust these values to match statuses used by your service layer. */
    private const LIVE_SUBSCRIPTION_STATUSES = ['active', 'trialing', 'past_due'];
    private const SUCCESSFUL_PAYMENT_STATUSES = ['completed', 'successful', 'succeeded', 'paid'];
    private const NON_BILLABLE_INVOICE_STATUSES = ['draft', 'void', 'cancelled', 'canceled'];

    /** @var array<string,bool> */
    private array $tableCache = [];

    /** Render the original resources/views/platform/dashboard/index.blade.php view path. */
    public function index(Request $request): View
    {
        $this->authorizePlatform($request);
        $days = $this->period($request);

        return view('platform.dashboard.index', [
            'days' => $days,
            'periodOptions' => self::ALLOWED_PERIODS,
            'overview' => $this->buildOverview($days),
            'recentTenants' => $this->recentTenantsData(8),
            'alerts' => $this->alertsData(),
            'tenantGrowth' => $this->tenantGrowthData($days),
            'revenueTrend' => $this->revenueTrendData($days),
            'recentActivity' => $this->recentActivityData(10),
            'expiringSubscriptions' => $this->expiringSubscriptionsData(10),
        ]);
    }

    /** Endpoint: GET /platform/dashboard/overview?days=30 */
    public function overview(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);
        $days = $this->period($request);

        return response()->json(['data' => $this->buildOverview($days)]);
    }

    /** Endpoint: institution registrations grouped into daily/monthly buckets. */
    public function tenantGrowth(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);
        $days = $this->period($request);

        return response()->json([
            'period_days' => $days,
            'data' => $this->tenantGrowthData($days),
        ]);
    }

    /** Endpoint: subscription statuses, plans and renewal counts. */
    public function subscriptions(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json(['data' => $this->subscriptionData()]);
    }

    /** Endpoint: billing totals and payment trends, ALWAYS per currency. */
    public function billing(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);
        $days = $this->period($request);

        return response()->json([
            'period_days' => $days,
            'data' => $this->billingData(),
            'gross_successful_payment_trend' => $this->revenueTrendData($days),
        ]);
    }

    /** Endpoint: platform-wide counts only (no loan/account details). */
    public function operations(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json(['data' => $this->operationsData()]);
    }

    /** Endpoint: latest registered institutions, without private contact data. */
    public function recentTenants(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json(['data' => $this->recentTenantsData(10)]);
    }

    /** Endpoint: soon-ending paid/trial subscriptions. */
    public function expiringSubscriptions(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json(['data' => $this->expiringSubscriptionsData(20)]);
    }

    /** Endpoint: audit metadata, never before/after values or other PII. */
    public function recentActivity(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json([
            'available' => $this->hasTable('audit_logs'),
            'data' => $this->recentActivityData(20),
        ]);
    }

    /** Safe audit metadata for the dashboard and API; excludes JSON before/after values. */
    private function recentActivityData(int $limit): array
    {
        if (!$this->hasTable('audit_logs')) {
            return [];
        }

        return DB::table('audit_logs')
            ->select(['id', 'tenant_id', 'actor_user_id', 'action', 'entity_type', 'occurred_at'])
            ->orderByDesc('occurred_at')
            ->limit($limit)
            ->get()
            ->map(static fn ($r): array => [
                'id' => (int) $r->id,
                'tenant_id' => $r->tenant_id,
                'actor_user_id' => $r->actor_user_id,
                'action' => $r->action,
                'entity_type' => $r->entity_type,
                'occurred_at' => $r->occurred_at,
            ])->all();
    }

    /** Endpoint: operational warning signals, not confirmed incidents. */
    public function alerts(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json(['data' => $this->alertsData()]);
    }

    /** Endpoint: queue/integration indicators; NOT a liveness or uptime check. */
    public function systemHealth(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json(['data' => $this->healthData()]);
    }

    /** Download a limited, aggregate-only CSV. No borrower/customer records. */
    public function exportSummary(Request $request): StreamedResponse
    {
        $this->authorizePlatform($request);
        $days = $this->period($request);
        $data = $this->buildOverview($days);

        return response()->streamDownload(static function () use ($data, $days): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fputcsv($stream, ['Metric', 'Value', 'Currency / Notes']);
            fputcsv($stream, ['Period days', $days, '']);

            foreach (['institutions', 'users', 'subscriptions', 'operations'] as $group) {
                foreach ($data[$group] ?? [] as $key => $value) {
                    if (is_int($value) || is_string($value)) {
                        fputcsv($stream, [self::safeCsvCell($group . '.' . $key), self::safeCsvCell((string) $value), '']);
                    }
                }
            }

            foreach (['invoice_totals', 'payment_totals'] as $category) {
                foreach ($data['billing'][$category] ?? [] as $entry) {
                    $currency = (string) ($entry['currency_code'] ?? 'UNKNOWN');
                    foreach ($entry as $field => $value) {
                        if ($field !== 'currency_code' && (is_string($value) || is_int($value))) {
                            fputcsv($stream, [
                                $category . '.' . $field,
                                self::safeCsvCell((string) $value),
                                self::safeCsvCell($currency),
                            ]);
                        }
                    }
                }
            }
            fclose($stream);
        }, 'platform-summary-' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private static function safeCsvCell(string $value): string
    {
        return preg_match('/^[\s]*[=+@\-\t\r]/u', $value) ? "'" . $value : $value;
    }

    private function authorizePlatform(Request $request): void
    {
        $user = $request->user();

        abort_unless($user !== null, 401);
        abort_unless(
            (bool) data_get($user, 'is_platform_admin')
            && data_get($user, 'status') === 'active',
            403,
            'You are not authorized to access the platform dashboard.'
        );
    }

    private function period(Request $request): int
    {
        $raw = $request->query('days', '30');
        $days = filter_var($raw, FILTER_VALIDATE_INT);

        abort_unless(in_array($days, self::ALLOWED_PERIODS, true), 422, 'days must be 7, 30, 90 or 365.');

        return $days;
    }

    private function hasTable(string $table): bool
    {
        return $this->tableCache[$table] ??= Schema::hasTable($table);
    }

    private function buildOverview(int $days): array
    {
        return [
            'generated_at' => now()->toIso8601String(),
            'period_days' => $days,
            'institutions' => $this->institutionData($days),
            'users' => $this->userData(),
            'subscriptions' => $this->subscriptionData(),
            'billing' => $this->billingData(),
            'operations' => $this->operationsData(),
            'system' => $this->healthData(),
            'unavailable_tables' => $this->missingTables(),
        ];
    }

    private function institutionData(int $days): array
    {
        if (!$this->hasTable('tenant_institutions')) {
            return ['available' => false, 'total' => null, 'active' => null, 'suspended' => null, 'new_in_period' => null, 'by_status' => []];
        }

        $table = DB::table('tenant_institutions');

        return [
            'available' => true,
            'total' => (clone $table)->count(),
            'active' => (clone $table)->where('status', 'active')->count(),
            'suspended' => (clone $table)->where('status', 'suspended')->count(),
            'new_in_period' => (clone $table)
                ->where('created_at', '>=', $this->startDate($days))->count(),
            'by_status' => $this->countByStatus('tenant_institutions'),
        ];
    }

    private function userData(): array
    {
        $users = $this->hasTable('sys_users');
        $memberships = $this->hasTable('tenant_users');

        return [
            'available' => $users,
            'total' => $users ? DB::table('sys_users')->count() : null,
            'active' => $users ? DB::table('sys_users')->where('status', 'active')->count() : null,
            'platform_admins' => $users ? DB::table('sys_users')->where('is_platform_admin', true)->count() : null,
            'tenant_memberships' => $memberships ? DB::table('tenant_users')->count() : null,
            'active_tenant_memberships' => $memberships
                ? DB::table('tenant_users')->where('status', 'active')->count() : null,
        ];
    }

    private function subscriptionData(): array
    {
        if (!$this->hasTable('sub_subscriptions')) {
            return ['available' => false, 'total' => null, 'active' => null, 'expiring_30_days' => null, 'by_status' => [], 'by_plan' => []];
        }

        $subscriptions = DB::table('sub_subscriptions');
        $byPlan = [];

        if ($this->hasTable('sub_plans')) {
            $byPlan = DB::table('sub_subscriptions as s')
                ->leftJoin('sub_plans as p', 'p.id', '=', 's.plan_id')
                ->selectRaw('s.plan_id, p.name AS plan_name, COUNT(*) AS total')
                ->groupBy('s.plan_id', 'p.name')
                ->orderByDesc('total')
                ->get()
                ->map(static fn ($row): array => [
                    'plan_id' => (int) $row->plan_id,
                    'plan_name' => $row->plan_name ?: 'Unknown plan',
                    'total' => (int) $row->total,
                ])->all();
        }

        return [
            'available' => true,
            'total' => (clone $subscriptions)->count(),
            'active' => (clone $subscriptions)->where('status', 'active')->count(),
            'trialing' => (clone $subscriptions)->where('status', 'trialing')->count(),
            'expiring_30_days' => $this->expiringSubscriptionsQuery()->count(),
            'by_status' => $this->countByStatus('sub_subscriptions'),
            'by_plan' => $byPlan,
        ];
    }

    private function billingData(): array
    {
        $invoiceTotals = [];
        $paymentTotals = [];
        $overdue = null;

        if ($this->hasTable('sub_invoices')) {
            $invoiceTotals = DB::table('sub_invoices')
                ->whereNotIn('status', self::NON_BILLABLE_INVOICE_STATUSES)
                ->selectRaw('currency_code, COUNT(*) AS invoice_count, SUM(total) AS billed, SUM(amount_paid) AS recorded_paid, SUM(GREATEST(total - amount_paid, 0)) AS outstanding')
                ->groupBy('currency_code')
                ->orderBy('currency_code')
                ->get()
                ->map(static fn ($r): array => [
                    'currency_code' => $r->currency_code,
                    'invoice_count' => (int) $r->invoice_count,
                    'billed' => self::moneyString($r->billed),
                    'recorded_paid' => self::moneyString($r->recorded_paid),
                    'outstanding' => self::moneyString($r->outstanding),
                ])->all();

            $overdue = DB::table('sub_invoices')
                ->whereNotIn('status', self::NON_BILLABLE_INVOICE_STATUSES)
                ->whereNotNull('due_at')
                ->where('due_at', '<', now())
                ->whereColumn('amount_paid', '<', 'total')
                ->count();
        }

        if ($this->hasTable('sub_payments')) {
            $paymentTotals = DB::table('sub_payments')
                ->whereIn('status', self::SUCCESSFUL_PAYMENT_STATUSES)
                ->selectRaw('currency_code, COUNT(*) AS payment_count, SUM(amount) AS gross_collected')
                ->groupBy('currency_code')
                ->orderBy('currency_code')
                ->get()
                ->map(static fn ($r): array => [
                    'currency_code' => $r->currency_code,
                    'payment_count' => (int) $r->payment_count,
                    'gross_collected' => self::moneyString($r->gross_collected),
                ])->all();
        }

        return [
            'invoices_available' => $this->hasTable('sub_invoices'),
            'payments_available' => $this->hasTable('sub_payments'),
            'invoice_totals' => $invoiceTotals,
            'payment_totals' => $paymentTotals,
            'overdue_invoices' => $overdue,
            'note' => 'Gross payments exclude refunds and fees; not net revenue. Currency totals must not be combined.',
        ];
    }

    private function operationsData(): array
    {
        // Counts only: platform oversight without revealing tenant client/loan details.
        return [
            'branches' => $this->countIfPresent('branch_offices'),
            'active_branches' => $this->countIfPresent('branch_offices', 'active'),
            'clients' => $this->countIfPresent('client_profiles'),
            'active_clients' => $this->countIfPresent('client_profiles', 'active'),
            'loan_accounts' => $this->countIfPresent('loan_accounts'),
            'active_loans' => $this->countIfPresent('loan_accounts', 'active'),
            'savings_accounts' => $this->countIfPresent('savings_accounts'),
            'active_savings_accounts' => $this->countIfPresent('savings_accounts', 'active'),
            'connected_integrations' => $this->countIfPresent('tenant_integrations', 'active'),
        ];
    }

    private function countIfPresent(string $table, ?string $status = null): ?int
    {
        if (!$this->hasTable($table)) {
            return null;
        }

        $query = DB::table($table);
        if ($status !== null) {
            if (!Schema::hasColumn($table, 'status')) {
                return null;
            }
            $query->where('status', $status);
        }

        return $query->count();
    }

    private function healthData(): array
    {
        return [
            'failed_jobs' => $this->countIfPresent(\App\Services\Platform\QueueMonitoringService::failedTable()),
            'queued_jobs' => $this->countIfPresent(\App\Services\Platform\QueueMonitoringService::jobsTable()),
            'failed_billing_payments' => $this->countIfPresent('sub_payments', 'failed'),
            'failed_integrations' => $this->countIfPresent('tenant_integrations', 'failed'),
            'failed_notifications' => $this->countIfPresent('notif_messages', 'failed'),
            'status' => 'indicators_only',
            'note' => 'These database counters are not uptime/availability checks.',
        ];
    }

    private function alertsData(): array
    {
        $billing = $this->billingData();
        $health = $this->healthData();
        $expiring = $this->hasTable('sub_subscriptions')
            ? $this->expiringSubscriptionsQuery()->count() : null;
        $licenses = $this->hasTable('tenant_institutions')
            ? DB::table('tenant_institutions')
                ->where('status', 'active')
                ->whereNotNull('license_expiry')
                ->whereDate('license_expiry', '<=', now()->addDays(30)->toDateString())
                ->count() : null;

        $signals = [
            ['code' => 'OVERDUE_INVOICES', 'label' => 'Invoices past due', 'count' => $billing['overdue_invoices']],
            ['code' => 'EXPIRING_SUBSCRIPTIONS', 'label' => 'Live subscriptions ending within 30 days', 'count' => $expiring],
            ['code' => 'LICENSE_EXPIRY', 'label' => 'Institution licenses already expired or due within 30 days', 'count' => $licenses],
            ['code' => 'FAILED_JOBS', 'label' => 'Failed background jobs', 'count' => $health['failed_jobs']],
            ['code' => 'FAILED_INTEGRATIONS', 'label' => 'Integrations marked failed', 'count' => $health['failed_integrations']],
            ['code' => 'FAILED_NOTIFICATIONS', 'label' => 'Notifications marked failed', 'count' => $health['failed_notifications']],
        ];

        return array_map(static function (array $item): array {
            $item['available'] = $item['count'] !== null;
            $item['requires_attention'] = $item['count'] !== null && $item['count'] > 0;
            return $item;
        }, $signals);
    }

    private function recentTenantsData(int $limit): array
    {
        if (!$this->hasTable('tenant_institutions')) {
            return [];
        }

        $tenants = DB::table('tenant_institutions')
            ->select(['id', 'code', 'legal_name', 'institution_type', 'status', 'currency_code', 'created_at'])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return $tenants->map(static fn ($r): array => [
            'id' => (int) $r->id,
            'code' => $r->code,
            'name' => $r->legal_name,
            'type' => $r->institution_type,
            'status' => $r->status,
            'currency_code' => $r->currency_code,
            'created_at' => $r->created_at,
        ])->all();
    }

    private function expiringSubscriptionsQuery(): Builder
    {
        return DB::table('sub_subscriptions')
            ->whereIn('status', self::LIVE_SUBSCRIPTION_STATUSES)
            ->whereNotNull('ends_at')
            ->where('ends_at', '>=', now())
            ->where('ends_at', '<=', now()->addDays(30));
    }

    private function expiringSubscriptionsData(int $limit): array
    {
        if (!$this->hasTable('sub_subscriptions') || !$this->hasTable('tenant_institutions')) {
            return [];
        }

        $q = DB::table('sub_subscriptions as s')
            ->join('tenant_institutions as t', 't.id', '=', 's.tenant_id')
            ->whereIn('s.status', self::LIVE_SUBSCRIPTION_STATUSES)
            ->whereNotNull('s.ends_at')
            ->where('s.ends_at', '>=', now())
            ->where('s.ends_at', '<=', now()->addDays(30));

        if ($this->hasTable('sub_plans')) {
            $q->leftJoin('sub_plans as p', 'p.id', '=', 's.plan_id');
        }

        $planSelect = $this->hasTable('sub_plans') ? 'p.name AS plan_name' : 'NULL AS plan_name';
        $rows = $q->selectRaw('s.id, s.tenant_id, s.status, s.ends_at, s.billing_currency, t.legal_name, ' . $planSelect)
            ->orderBy('s.ends_at')
            ->limit($limit)
            ->get();

        return $rows->map(static fn ($r): array => [
            'subscription_id' => (int) $r->id,
            'tenant_id' => (int) $r->tenant_id,
            'tenant_name' => $r->legal_name,
            'plan' => $r->plan_name,
            'status' => $r->status,
            'currency' => $r->billing_currency,
            'ends_at' => $r->ends_at,
        ])->all();
    }

    private function tenantGrowthData(int $days): array
    {
        if (!$this->hasTable('tenant_institutions')) {
            return ['available' => false, 'granularity' => $days === 365 ? 'month' : 'day', 'points' => []];
        }

        $expr = $days === 365 ? "DATE_FORMAT(created_at, '%Y-%m')" : 'DATE(created_at)';
        $rows = DB::table('tenant_institutions')
            ->selectRaw($expr . ' AS bucket, COUNT(*) AS total')
            ->where('created_at', '>=', $this->startDate($days))
            ->groupByRaw($expr)
            ->orderBy('bucket')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row->bucket] = (int) $row->total;
        }

        return [
            'available' => true,
            'granularity' => $days === 365 ? 'month' : 'day',
            'points' => $this->fillTimeBuckets($counts, $days),
        ];
    }

    private function revenueTrendData(int $days): array
    {
        if (!$this->hasTable('sub_payments')) {
            return ['available' => false, 'basis' => 'gross successful subscription payments', 'currencies' => []];
        }

        $expr = $days === 365 ? "DATE_FORMAT(paid_at, '%Y-%m')" : 'DATE(paid_at)';
        $rows = DB::table('sub_payments')
            ->selectRaw($expr . ' AS bucket, currency_code, COUNT(*) AS transactions, SUM(amount) AS gross_amount')
            ->whereIn('status', self::SUCCESSFUL_PAYMENT_STATUSES)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $this->startDate($days))
            ->groupByRaw($expr . ', currency_code')
            ->orderBy('bucket')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) ($row->currency_code ?: 'UNKNOWN')][] = [
                'bucket' => (string) $row->bucket,
                'transaction_count' => (int) $row->transactions,
                'gross_amount' => self::moneyString($row->gross_amount),
            ];
        }

        return [
            'available' => true,
            'basis' => 'gross successful subscription payments (not net revenue)',
            'granularity' => $days === 365 ? 'month' : 'day',
            'currencies' => $grouped,
        ];
    }

    /** @param array<string,int> $counts */
    private function fillTimeBuckets(array $counts, int $days): array
    {
        $start = CarbonImmutable::now()->subDays($days - 1)->startOfDay();
        $today = CarbonImmutable::now()->startOfDay();
        $points = [];

        if ($days === 365) {
            for ($day = $start->startOfMonth(); $day->lessThanOrEqualTo($today); $day = $day->addMonth()) {
                $bucket = $day->format('Y-m');
                $points[] = ['bucket' => $bucket, 'total' => $counts[$bucket] ?? 0];
            }
        } else {
            for ($day = $start; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
                $bucket = $day->toDateString();
                $points[] = ['bucket' => $bucket, 'total' => $counts[$bucket] ?? 0];
            }
        }

        return $points;
    }

    private function startDate(int $days): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays($days - 1)->startOfDay();
    }

    private function countByStatus(string $table): array
    {
        return DB::table($table)
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->mapWithKeys(static fn ($row): array => [(string) $row->status => (int) $row->total])
            ->all();
    }

    /** Prevent a partially migrated project from displaying missing metrics as 0. */
    private function missingTables(): array
    {
        $required = [
            'tenant_institutions', 'sys_users', 'tenant_users', 'sub_plans',
            'sub_subscriptions', 'sub_invoices', 'sub_payments',
            'branch_offices', 'client_profiles', 'loan_accounts',
            'savings_accounts', 'tenant_integrations', \App\Services\Platform\QueueMonitoringService::jobsTable(),
            \App\Services\Platform\QueueMonitoringService::failedTable(), 'notif_messages',
        ];

        return array_values(array_filter($required, fn (string $table): bool => !$this->hasTable($table)));
    }

    private static function moneyString(mixed $value): string
    {
        // Database DECIMAL comes back as a string; never cast money to float.
        return $value === null ? '0.0000' : (string) $value;
    }
}
