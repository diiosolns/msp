<?php
namespace App\Models\Concerns;

use App\Services\Audit\AuditService;

/**
 * Opt-in Eloquent audit trait for tenant-owned models.
 * Do not add to audit_logs/audit_security_events models (recursion).
 * Only activate after confirming model events run with a valid tenant context.
 */
trait RecordsAuditChanges
{
    protected static function bootRecordsAuditChanges(): void
    {
        static::created(function ($model): void {
            app(AuditService::class)->record('created', $model, [], $model->getAttributes());
        });
        static::updated(function ($model): void {
            $changes = $model->getChanges();
            if (!$changes) return;
            $before = [];
            foreach ($changes as $field => $newValue) {
                $before[$field] = $model->getRawOriginal($field);
            }
            app(AuditService::class)->record('updated', $model, $before, $changes);
        });
        static::deleted(function ($model): void {
            app(AuditService::class)->record('deleted', $model, $model->getAttributes(), []);
        });
    }
}
