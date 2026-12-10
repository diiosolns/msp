<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

trait BelongsToTenant
{
    /**
     * Automatically scope tenant-owned models.
     */
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {

            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null) {
                throw new LogicException(
                    'Tenant context required for tenant-owned model '
                    . static::class
                );
            }

            $query->where(
                $query->getModel()->qualifyColumn('tenant_id'),
                $tenantId
            );
        });

        /**
         * Automatically assign and validate tenant ownership.
         */
        static::creating(function (Model $model): void {

            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null) {
                throw new LogicException(
                    'Tenant context required to create '
                    . static::class
                );
            }

            if (
                $model->tenant_id !== null &&
                (string) $model->tenant_id !== (string) $tenantId
            ) {
                throw new LogicException(
                    'Cross-tenant record creation blocked.'
                );
            }

            $model->tenant_id = $tenantId;
        });
    }

    /**
     * Explicitly scope a query to the current tenant.
     */
    public function scopeForCurrentTenant(Builder $query): Builder
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            throw new LogicException(
                'Tenant context required.'
            );
        }

        return $query->where(
            $query->getModel()->qualifyColumn('tenant_id'),
            $tenantId
        );
    }
}
