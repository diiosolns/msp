<?php
namespace App\Policies\Concerns;

use App\Services\Access\PermissionResolver;
use App\Support\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Tenant policies resolve catalogue codes through PermissionResolver in the current
 * institution only. A record of another institution is always denied (no platform bypass:
 * platform administrators work through platform routes).
 */
trait ChecksTenantAccess
{
    /** @return array<string, string|null> ability => catalogue code (null = never through this policy) */
    abstract protected function codes(): array;

    public function viewAny(Authenticatable $user): bool { return $this->permitted($user, 'viewAny'); }
    public function view(Authenticatable $user, object $record): bool { return $this->permitted($user, 'view', $record); }
    public function create(Authenticatable $user): bool { return $this->permitted($user, 'create'); }
    public function update(Authenticatable $user, object $record): bool { return $this->permitted($user, 'update', $record); }
    public function delete(Authenticatable $user, object $record): bool { return $this->permitted($user, 'delete', $record); }

    protected function permitted(Authenticatable $user, string $ability, ?object $record = null): bool
    {
        $code = $this->codes()[$ability] ?? null;
        $tenantId = app(TenantContext::class)->id();
        if ($code === null || $tenantId === null) {
            return false;
        }
        if ($record !== null && (int) ($record->tenant_id ?? 0) !== (int) $tenantId) {
            return false;
        }
        $branchId = $record !== null && isset($record->branch_id) ? (int) $record->branch_id : null;
        return app(PermissionResolver::class)->allows((int) $tenantId, (int) $user->getAuthIdentifier(), $code, $branchId);
    }
}
