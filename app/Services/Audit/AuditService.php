<?php
namespace App\Services\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Operations\AuditLog;

/** Append-only audit writer. Do not expose its write method through a public route. */
final class AuditService
{
    public function __construct(private readonly AuditAccess $access) {}

    /** Compatible with existing AuditService::record($action, $model, $before, $after, $request) calls. */
    public function record(string $action, ?Model $model = null, array $before = [], array $after = [], ?Request $request = null): AuditLog
    {
        $tenantId = $this->access->tenantId();
        if ($model && $model->getAttribute('tenant_id') !== null && (int) $model->getAttribute('tenant_id') !== $tenantId) {
            abort(403, 'Cross-tenant audit write refused.');
        }
        $this->access->assertInnoDB('audit_logs');
        $req = $request ?? (app()->bound('request') ? request() : null);
        $data = [
            'tenant_id' => $tenantId,
            'actor_user_id' => auth()->id(),
            'action' => Str::limit($action, 255, ''),
            'entity_type' => Str::limit($model ? $model::class : 'system', 255, ''),
            'entity_id' => $model?->getKey(),
            'before_values' => $this->scrub($before),
            'after_values' => $this->scrub($after),
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'correlation_id' => $this->correlationId($req),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $id = DB::table('audit_logs')->insertGetId($data);
        // Construct the Eloquent return object without assuming model fillable/casts match the schema.
        $record = new AuditLog();
        $record->setRawAttributes(array_merge($data, ['id' => $id]), true);
        $record->exists = true;
        return $record;
    }

    /** Accepts a non-model system event with explicit entity information. */
    public function recordEvent(string $action, string $entityType, ?int $entityId = null, array $before = [], array $after = [], ?Request $request = null): int
    {
        $this->access->assertInnoDB('audit_logs');
        $req = $request ?? (app()->bound('request') ? request() : null);
        return DB::table('audit_logs')->insertGetId([
            'tenant_id' => $this->access->tenantId(),
            'actor_user_id' => auth()->id(),
            'action' => Str::limit($action, 255, ''),
            'entity_type' => Str::limit($entityType, 255, ''),
            'entity_id' => $entityId,
            'before_values' => $this->scrub($before),
            'after_values' => $this->scrub($after),
            'ip_address' => $req?->ip(), 'user_agent' => $req?->userAgent(),
            'correlation_id' => $this->correlationId($req),
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function scrub(array $data): ?string
    {
        if (!$data) return null;
        $blocked = ['password','password_confirmation','secret','token','access_token','refresh_token','api_key','authorization','private_key','pin','otp','cvv','card_number'];
        $clean = function (array $input) use (&$clean, $blocked): array {
            $out = [];
            foreach ($input as $key => $value) {
                $lower = strtolower((string) $key);
                $sensitive = false;
                foreach ($blocked as $word) {
                    if (str_contains($lower, $word)) { $sensitive = true; break; }
                }
                $out[$key] = $sensitive ? '[REDACTED]' : (is_array($value) ? $clean($value) : $value);
            }
            return $out;
        };
        return json_encode($clean($data), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function correlationId(?Request $request): string
    {
        $value = $request?->attributes->get('correlation_id');
        return is_string($value) && Str::isUuid($value) ? $value : (string) Str::uuid();
    }
}
