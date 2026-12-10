<?php

namespace App\Services\Support;

use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

abstract class BaseService
{
    public function __construct(
        protected readonly TenantContext $tenantContext
    ) {}

    protected function tenantId(): int
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new \LogicException(
                'Tenant context has not been resolved.'
            );
        }

        return $tenantId;
    }

    protected function transaction(callable $callback): mixed
    {
        return DB::transaction($callback, 3);
    }
}
