<?php

namespace App\Support;

use LogicException;

final class TenantContext
{
    private ?int $tenantId = null;

    public function set(int $id): void
    {
        if ($id <= 0) {
            throw new LogicException('Invalid tenant');
        }

        $this->tenantId = $id;
    }

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }
}