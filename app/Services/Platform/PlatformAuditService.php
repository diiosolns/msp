<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlatformAuditService
{
    public function table(string $name): void
    {
        abort_unless(Schema::hasTable($name), 503, "Required table {$name} is missing.");
    }

    public function tenantOptions()
    {
        if (!Schema::hasTable('tenant_institutions')) return collect();
        return DB::table('tenant_institutions')->select('id', 'legal_name')->orderBy('legal_name')->get();
    }

    public function tenants($query, string $alias = '')
    {
        if (Schema::hasTable('tenant_institutions')) {
            $query->leftJoin('tenant_institutions as ti', ($alias ? $alias.'.' : '').'tenant_id', '=', 'ti.id');
        }
        return $query;
    }

    public function record(int $tenantId, string $action, string $entityType, int $entityId, array $after = []): void
    {
        if (!Schema::hasTable('audit_logs')) return;
        // Do not log credentials, tokens, webhook payloads or raw secrets.
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantId,
            'actor_user_id' => auth()->id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_values' => null,
            'after_values' => json_encode($after, JSON_THROW_ON_ERROR),
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 1000),
            'correlation_id' => (string) \Illuminate\Support\Str::uuid(),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function safeJson(?string $value): array
    {
        $data = json_decode((string) $value, true);
        if (!is_array($data)) return [];
        return $this->redact($data);
    }

    public function redact(array $data): array
    {
        foreach ($data as $key => &$value) {
            if (preg_match('/secret|password|token|credential|authorization|api.?key|private.?key|signature|cookie|account.?number|card|pin|otp|cvv/i', (string) $key)) {
                $value = '[REDACTED]';
            } elseif (is_array($value)) {
                $value = $this->redact($value);
            }
        }
        unset($value);
        return $data;
    }
}
