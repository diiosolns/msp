<?php

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PlatformReportService
{
    public const MAX_ROWS = 5000;
    public const RETENTION_DAYS = 7;

    // scope: platform = all records, tenant = one institution, either = optional institution filter.
    // Only explicitly approved fields are exported; never add password, token, secret, payload or exception columns.
    public const TYPES = [
        'users' => ['label' => 'Platform Users', 'group' => 'Users & Institutions', 'table' => 'sys_users', 'scope' => 'platform', 'date' => 'created_at', 'columns' => ['id','uuid','name','first_name','last_name','email','phone','status','is_active','email_verified_at','last_login_at','created_at']],
        'tenant_users' => ['label' => 'Institution User Memberships', 'group' => 'Users & Institutions', 'table' => 'tenant_users', 'scope' => 'tenant', 'date' => 'created_at', 'columns' => ['id','tenant_id','user_id','role_id','status','is_active','joined_at','created_at']],
        'institutions' => ['label' => 'Registered Institutions', 'group' => 'Users & Institutions', 'table' => 'tenant_institutions', 'scope' => 'platform', 'date' => 'created_at', 'columns' => ['id','uuid','code','slug','legal_name','trading_name','registration_number','institution_type','email','phone','country_code','currency_code','timezone','status','onboarded_at','suspended_at','created_at']],
        'tenant_domains' => ['label' => 'Institution Domains', 'group' => 'Users & Institutions', 'table' => 'tenant_domains', 'scope' => 'either', 'date' => 'created_at', 'status' => 'status', 'columns' => ['id','tenant_id','domain','is_primary','verified_at','status','created_at']],
        'tenant_kyc' => ['label' => 'Institution KYC Requirements', 'group' => 'Users & Institutions', 'table' => 'tenant_kyc_requirements', 'scope' => 'either', 'date' => 'created_at', 'columns' => ['id','tenant_id','document_type','is_required','expiry_required','created_at']],
        'tenant_sequences' => ['label' => 'Institution Number Sequences', 'group' => 'Users & Institutions', 'table' => 'tenant_number_sequences', 'scope' => 'either', 'date' => 'created_at', 'columns' => ['id','tenant_id','entity_type','prefix','year','next_number','padding','created_at']],
        'tenant_settings' => ['label' => 'Institution Settings Inventory (No Values)', 'group' => 'Users & Institutions', 'table' => 'tenant_settings', 'scope' => 'either', 'date' => 'created_at', 'columns' => ['id','tenant_id','setting_key','category','updated_by','created_at']],
        'subscription_plans' => ['label' => 'Subscription Plans', 'group' => 'Subscriptions & Billing', 'table' => 'sub_plans', 'scope' => 'platform', 'date' => 'created_at', 'columns' => ['id','code','name','description','price','currency_code','billing_cycle','max_branches','max_users','max_clients','is_active','created_at']],
        'subscriptions' => ['label' => 'Subscriptions', 'group' => 'Subscriptions & Billing', 'table' => 'sub_subscriptions', 'scope' => 'either', 'date' => 'starts_at', 'status' => 'status', 'columns' => ['id','tenant_id','plan_id','status','starts_at','ends_at','trial_ends_at','cancelled_at','billing_currency','agreed_price']],
        'invoices' => ['label' => 'Invoices', 'group' => 'Subscriptions & Billing', 'table' => 'sub_invoices', 'scope' => 'either', 'date' => 'issued_at', 'status' => 'status', 'columns' => ['id','tenant_id','subscription_id','invoice_number','period_start','period_end','subtotal','tax','total','amount_paid','currency_code','status','issued_at','due_at']],
        'payments' => ['label' => 'Payments & Collections', 'group' => 'Subscriptions & Billing', 'table' => 'sub_payments', 'scope' => 'either', 'date' => 'paid_at', 'status' => 'status', 'columns' => ['id','tenant_id','invoice_id','amount','currency_code','provider','provider_reference','payment_method','paid_at','status']],
        'activity_logs' => ['label' => 'Audit Activity Logs', 'group' => 'Audit & Security', 'table' => 'audit_logs', 'scope' => 'either', 'date' => 'occurred_at', 'columns' => ['id','tenant_id','actor_user_id','action','entity_type','entity_id','ip_address','correlation_id','occurred_at']],
        'security_events' => ['label' => 'Security Events', 'group' => 'Audit & Security', 'table' => 'audit_security_events', 'scope' => 'either', 'date' => 'occurred_at', 'status' => 'severity', 'columns' => ['id','tenant_id','user_id','event_type','severity','ip_address','occurred_at']],
        'api_clients' => ['label' => 'API Client Inventory', 'group' => 'Audit & Security', 'table' => 'sys_api_clients', 'scope' => 'either', 'date' => 'created_at', 'columns' => ['id','tenant_id','name','expires_at','revoked_at','created_at']],
        'webhook_subscriptions' => ['label' => 'Webhook Subscriptions', 'group' => 'Audit & Security', 'table' => 'sys_webhook_subscriptions', 'scope' => 'either', 'date' => 'created_at', 'columns' => ['id','tenant_id','event_type','active','created_at']],
        'webhook_deliveries' => ['label' => 'Webhook Delivery Status', 'group' => 'Audit & Security', 'table' => 'sys_webhook_deliveries', 'scope' => 'either', 'date' => 'created_at', 'status' => 'status', 'columns' => ['id','tenant_id','subscription_id','event_id','attempts','last_response_code','next_attempt_at','delivered_at','status','created_at']],
        'payment_webhook_events' => ['label' => 'Payment Webhook Events', 'group' => 'Audit & Security', 'table' => 'pay_webhook_events', 'scope' => 'either', 'date' => 'received_at', 'status' => 'processing_status', 'columns' => ['id','tenant_id','integration_id','provider','provider_event_id','event_type','signature_valid','received_at','processed_at','processing_status']],
        // Phase 8: the tables Laravel's database queue actually writes (config/queue.php defaults), not the unused sys_ copies.
        'background_jobs' => ['label' => 'Background Jobs', 'group' => 'System Monitoring', 'table' => 'jobs', 'scope' => 'platform', 'date' => 'created_at', 'epoch' => true, 'columns' => ['id','queue','attempts','reserved_at','available_at','created_at']],
        'failed_jobs' => ['label' => 'Failed Jobs', 'group' => 'System Monitoring', 'table' => 'sys_failed_jobs', 'scope' => 'platform', 'date' => 'failed_at', 'columns' => ['id','uuid','connection','queue','failed_at']],
        'job_batches' => ['label' => 'Job Batches', 'group' => 'System Monitoring', 'table' => 'job_batches', 'scope' => 'platform', 'date' => 'created_at', 'epoch' => true, 'columns' => ['id','name','total_jobs','pending_jobs','failed_jobs','cancelled_at','created_at','finished_at']],
        'system_logs' => ['label' => 'Application Log Metadata', 'group' => 'System Monitoring', 'scope' => 'platform', 'source' => 'laravel_logs'],
        'integrations' => ['label' => 'Tenant Integrations', 'group' => 'System Monitoring', 'table' => 'tenant_integrations', 'scope' => 'either', 'date' => 'created_at', 'status' => 'status', 'columns' => ['id','tenant_id','provider','integration_type','display_name','status','last_synced_at','created_at']],
        'currencies' => ['label' => 'Currencies', 'group' => 'Platform Configuration', 'table' => 'sys_currencies', 'scope' => 'platform', 'date' => 'created_at', 'columns' => ['id','code','name','symbol','decimal_places','active','created_at']],
        'countries' => ['label' => 'Countries', 'group' => 'Platform Configuration', 'table' => 'sys_countries', 'scope' => 'platform', 'date' => 'created_at', 'columns' => ['id','iso2','iso3','name','dial_code','created_at']],
        'feature_flags' => ['label' => 'Feature Flags', 'group' => 'Platform Configuration', 'table' => 'sys_feature_flags', 'scope' => 'platform', 'date' => 'created_at', 'columns' => ['id','code','name','enabled','created_at']],
        'report_export_history' => ['label' => 'Report Export History', 'group' => 'System Monitoring', 'table' => 'report_exports', 'scope' => 'either', 'date' => 'created_at', 'status' => 'status', 'columns' => ['id','tenant_id','report_type','requested_by','status','expires_at','completed_at','created_at']],
        'system_settings' => ['label' => 'System Settings Inventory (No Values)', 'group' => 'Platform Configuration', 'table' => 'sys_settings', 'scope' => 'platform', 'date' => 'created_at', 'columns' => ['id','key','is_secret','description','created_at']],
    ];

    public function types(): array
    {
        return collect(self::TYPES)->mapWithKeys(fn ($definition, $code) => [$code => $definition['label']])->all();
    }

    /** Status (or severity) values each report can filter on: [report_type => [value => label]]. */
    public function statusOptions(): array
    {
        $out = [];
        foreach (self::TYPES as $code => $definition) {
            if (($definition['source'] ?? '') === 'laravel_logs') {
                $out[$code] = collect(['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'])
                    ->mapWithKeys(fn ($v) => [$v => ucfirst($v)])->all();
                continue;
            }
            $column = $definition['status'] ?? null;
            if (!$column || empty($definition['table']) || !Schema::hasTable($definition['table']) || !Schema::hasColumn($definition['table'], $column)) {
                continue;
            }
            $out[$code] = DB::table($definition['table'])->whereNotNull($column)->where($column, '!=', '')->distinct()->orderBy($column)->limit(100)
                ->pluck($column)->mapWithKeys(fn ($v) => [(string) $v => ucfirst(str_replace('_', ' ', (string) $v))])->all();
        }
        return $out;
    }

    public function availability(): array
    {
        return collect(self::TYPES)->mapWithKeys(function ($definition, $code) {
            if (($definition['source'] ?? '') === 'laravel_logs') {
                return [$code => is_dir(storage_path('logs'))];
            }
            if (!Schema::hasTable($definition['table'])) {
                return [$code => false];
            }
            $columns = Schema::getColumnListing($definition['table']);
            $hasColumns = count(array_intersect($definition['columns'], $columns)) > 0;
            $tenantValid = $definition['scope'] === 'platform' || in_array('tenant_id', $columns, true);
            return [$code => $hasColumns && $tenantValid];
        })->all();
    }

    public function generate(object $export): void
    {
        $definition = self::TYPES[$export->report_type] ?? null;
        if (!$definition) {
            throw new RuntimeException('Unsupported report type.');
        }
        $filters = json_decode($export->filters ?: '{}', true);
        if (!is_array($filters)) {
            throw new RuntimeException('Invalid report filters.');
        }
        $stream = fopen('php://temp/maxmemory:2097152', 'w+');
        if ($stream === false) {
            throw new RuntimeException('Unable to create report output.');
        }
        $path = null;
        try {
            if (($definition['source'] ?? '') === 'laravel_logs') {
                $this->writeLogMetadata($stream, $filters);
            } else {
                $this->writeDatabaseReport($stream, $definition, $export->tenant_id, $filters);
            }
            rewind($stream);
            $directory = $export->tenant_id === null ? 'platform-wide' : 'tenant-'.(int) $export->tenant_id;
            $path = 'platform/reports/'.$directory.'/'.Str::uuid().'.csv';
            if (!Storage::disk('local')->put($path, $stream)) {
                throw new RuntimeException('Unable to store the report.');
            }
            DB::table('report_exports')->where('id', $export->id)->update([
                'status' => 'completed', 'file_path' => $path,
                'completed_at' => now(), 'expires_at' => now()->addDays(self::RETENTION_DAYS),
                'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            DB::table('report_exports')->where('id', $export->id)->update([
                'status' => 'failed', 'file_path' => null, 'completed_at' => null,
                'expires_at' => null, 'updated_at' => now(),
            ]);
            Log::error('Platform report generation failed', ['export_id' => $export->id, 'exception' => $e]);
            throw $e;
        } finally {
            fclose($stream);
        }
    }

    private function writeDatabaseReport($stream, array $definition, ?int $tenantId, array $filters): void
    {
        if (!Schema::hasTable($definition['table'])) {
            throw new RuntimeException('Report source table is unavailable.');
        }
        $available = Schema::getColumnListing($definition['table']);
        $columns = array_values(array_intersect($definition['columns'], $available));
        if (!$columns) {
            throw new RuntimeException('No approved report columns exist in the source table.');
        }
        $scope = $definition['scope'];
        if ($scope === 'tenant' && $tenantId === null) {
            throw new RuntimeException('An institution is required for this report.');
        }
        if ($tenantId !== null && $scope === 'platform') {
            throw new RuntimeException('This report is platform-wide only.');
        }
        if ($scope !== 'platform' && !in_array('tenant_id', $available, true)) {
            throw new RuntimeException('The source table has no tenant_id column.');
        }
        $query = DB::table($definition['table']);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }
        $dateColumn = $definition['date'] ?? null;
        if (!empty($filters['from']) || !empty($filters['to'])) {
            if (!$dateColumn || !in_array($dateColumn, $available, true)) {
                throw new RuntimeException('Date filtering is unavailable for this report.');
            }
            foreach (['from' => '>=', 'to' => '<='] as $field => $operator) {
                if (empty($filters[$field])) {
                    continue;
                }
                if ($definition['epoch'] ?? false) {
                    $bound = strtotime($filters[$field].($field === 'to' ? ' 23:59:59' : ' 00:00:00'));
                    $query->where($dateColumn, $operator, $bound);
                } else {
                    $query->whereDate($dateColumn, $operator, $filters[$field]);
                }
            }
        }
        if (!empty($filters['status'])) {
            $statusColumn = $definition['status'] ?? null;
            if (!$statusColumn || !in_array($statusColumn, $available, true)) {
                throw new RuntimeException('Status filtering is unavailable for this report.');
            }
            $query->where($statusColumn, $filters['status']);
        }
        fputcsv($stream, $columns);
        $orderColumn = in_array('id', $available, true) ? 'id' : $columns[0];
        $rows = $query->orderBy($orderColumn)->limit(self::MAX_ROWS + 1)->get($columns);
        if ($rows->count() > self::MAX_ROWS) {
            throw new RuntimeException('Report exceeds the 5,000-row limit. Narrow the filters.');
        }
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn ($column) => $this->safeCsvValue($row->{$column}), $columns));
        }
    }

    /** Exports only timestamp, severity, source filename and fingerprint; raw log messages are excluded. */
    private function writeLogMetadata($stream, array $filters): void
    {
        $files = glob(storage_path('logs/laravel*.log')) ?: [];
        rsort($files);
        fputcsv($stream, ['timestamp','severity','log_file','message_fingerprint']);
        $count = 0;
        foreach (array_slice($files, 0, 30) as $file) {
            $handle = fopen($file, 'rb');
            if (!$handle) {
                continue;
            }
            try {
                while (($line = fgets($handle, 65536)) !== false) {
                    if (!preg_match('/^\[(\d{4}-\d{2}-\d{2})[ T]([^\]]+)\]\s+[^.\s]+\.([A-Z]+):\s*(.*)$/', $line, $match)) {
                        continue;
                    }
                    $day = $match[1];
                    if ((!empty($filters['from']) && $day < $filters['from']) || (!empty($filters['to']) && $day > $filters['to'])) {
                        continue;
                    }
                    if (!empty($filters['status']) && strcasecmp($filters['status'], $match[3]) !== 0) {
                        continue;
                    }
                    if (++$count > self::MAX_ROWS) {
                        throw new RuntimeException('Log report exceeds 5,000 entries. Narrow the date range.');
                    }
                    fputcsv($stream, [$this->safeCsvValue($day.' '.$match[2]), $this->safeCsvValue($match[3]), $this->safeCsvValue(basename($file)), hash('sha256', $match[4])]);
                }
            } finally {
                fclose($handle);
            }
        }
    }

    private function safeCsvValue(mixed $value): string
    {
        $text = (string) ($value ?? '');
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $text) ? "'".$text : $text;
    }
}
