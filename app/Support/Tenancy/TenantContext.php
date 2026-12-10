<?php

namespace App\Support\Tenancy;

use App\Models\Tenancy\TenantInstitution;
use RuntimeException;

final class TenantContext
{
    private ?TenantInstitution $tenant = null;

    public function set(TenantInstitution $tenant): void { $this->tenant = $tenant; }
    public function clear(): void { $this->tenant = null; }
    public function has(): bool { return $this->tenant !== null; }

    public function tenant(): TenantInstitution
    {
        return $this->tenant ?? throw new RuntimeException('Tenant context has not been resolved.');
    }

    public function id(): int { return (int) $this->tenant()->getKey(); }
}
