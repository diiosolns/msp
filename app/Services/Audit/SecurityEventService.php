<?php
namespace App\Services\Audit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Writes security events; connect this service to your authentication/security listeners. */
final class SecurityEventService
{
    public function __construct(private readonly AuditAccess $access) {}

    public function record(string $eventType, string $severity = 'info', array $details = [], ?int $userId = null, ?Request $request = null): int
    {
        $severity = strtolower(trim($severity));
        if (!in_array($severity, ['info','low','medium','high','critical'], true)) {
            throw new InvalidArgumentException('Invalid security event severity.');
        }
        $this->access->assertInnoDB('audit_security_events');
        $req = $request ?? (app()->bound('request') ? request() : null);
        return DB::table('audit_security_events')->insertGetId([
            'tenant_id' => $this->access->tenantId(),
            'user_id' => $userId ?? auth()->id(),
            'event_type' => Str::limit($eventType, 255, ''),
            'severity' => $severity,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'details' => $details ? json_encode($this->redact($details), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function redact(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $name = strtolower((string) $key);
            $secret = false;
            foreach (['password','secret','token','authorization','api_key','pin','otp','cvv'] as $s) {
                if (str_contains($name, $s)) { $secret = true; break; }
            }
            $out[$key] = $secret ? '[REDACTED]' : (is_array($value) ? $this->redact($value) : $value);
        }
        return $out;
    }
}
