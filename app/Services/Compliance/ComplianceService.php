<?php
namespace App\Services\Compliance;

use App\Services\Audit\AuditAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;

/** Read-only monitoring indicators derived exclusively from supplied audit/security tables. */
final class ComplianceService
{
    public function __construct(private readonly AuditAccess $access) {}

    public function indicators(): array
    {
        $tenant = $this->access->tenantId();
        $days = max(1, min(365, (int) config('audit_compliance.review_days', 30)));
        $since = now()->subDays($days);
        $audit = DB::table('audit_logs')->where('tenant_id', $tenant);
        $security = DB::table('audit_security_events')->where('tenant_id', $tenant);
        $critical = (clone $security)->where('severity', 'critical')->where('occurred_at', '>=', $since)->count();
        $high = (clone $security)->where('severity', 'high')->where('occurred_at', '>=', $since)->count();
        $auditCount = (clone $audit)->where('occurred_at', '>=', $since)->count();
        $securityCount = (clone $security)->where('occurred_at', '>=', $since)->count();
        $missingTrace = (clone $audit)->where('occurred_at', '>=', $since)->where(function (Builder $q) {
            $q->whereNull('ip_address')->orWhere('ip_address', '')->orWhereNull('correlation_id');
        })->count();
        $missingSecurityMetadata = (clone $security)->where('occurred_at', '>=', $since)->where(function (Builder $q) {
            $q->whereNull('ip_address')->orWhere('ip_address', '');
        })->count();
        $result = [
            [
                'key' => 'critical-security-events', 'title' => 'Critical security events',
                'description' => "Critical severity events recorded within the last {$days} days.",
                'count' => $critical, 'status' => $securityCount === 0 ? 'no_data' : ($critical > 0 ? 'attention' : 'observed'),
                'source' => 'security', 'filter' => ['severity' => 'critical'],
            ],
            [
                'key' => 'high-security-events', 'title' => 'High-severity security events',
                'description' => "High severity events recorded within the last {$days} days.",
                'count' => $high, 'status' => $securityCount === 0 ? 'no_data' : ($high > 0 ? 'attention' : 'observed'),
                'source' => 'security', 'filter' => ['severity' => 'high'],
            ],
            [
                'key' => 'audit-activity', 'title' => 'Audit activity visibility',
                'description' => "Audit records observed within the last {$days} days. Records alone cannot prove complete audit coverage.",
                'count' => $auditCount, 'status' => $auditCount > 0 ? 'observed' : 'no_data',
                'source' => 'audit', 'filter' => [],
            ],
            [
                'key' => 'audit-traceability', 'title' => 'Audit traceability metadata',
                'description' => "Audit entries missing an IP address or correlation ID within the last {$days} days. System-generated events may legitimately lack an IP.",
                'count' => $missingTrace, 'status' => $auditCount === 0 ? 'no_data' : ($missingTrace > 0 ? 'attention' : 'observed'),
                'source' => 'audit', 'filter' => [],
            ],
            [
                'key' => 'security-event-metadata', 'title' => 'Security event metadata',
                'description' => "Security events missing an IP address within the last {$days} days. Non-HTTP events may legitimately lack an IP.",
                'count' => $missingSecurityMetadata, 'status' => $securityCount === 0 ? 'no_data' : ($missingSecurityMetadata > 0 ? 'attention' : 'observed'),
                'source' => 'security', 'filter' => [],
            ],
        ];
        return $result;
    }

    public function find(string $key): array
    {
        foreach ($this->indicators() as $indicator) {
            if ($indicator['key'] === $key) return $indicator;
        }
        abort(404);
    }

    public function evidence(string $key, int $limit = 50): array
    {
        $indicator = $this->find($key);
        $days = max(1, min(365, (int) config('audit_compliance.review_days', 30)));
        $table = $indicator['source'] === 'security' ? 'audit_security_events' : 'audit_logs';
        $query = DB::table($table)->where('tenant_id', $this->access->tenantId())
            ->where('occurred_at', '>=', now()->subDays($days));
        if ($key === 'critical-security-events') $query->where('severity', 'critical');
        if ($key === 'high-security-events') $query->where('severity', 'high');
        if ($key === 'audit-traceability') {
            $query->where(function (Builder $q) {
                $q->whereNull('ip_address')->orWhere('ip_address', '')->orWhereNull('correlation_id');
            });
        }
        if ($key === 'security-event-metadata') {
            $query->where(function (Builder $q) {
                $q->whereNull('ip_address')->orWhere('ip_address', '');
            });
        }
        return ['indicator' => $indicator, 'records' => $query->orderByDesc('occurred_at')->orderByDesc('id')->limit($limit)->get(), 'days' => $days];
    }
}
