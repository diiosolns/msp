<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Platform\TenantEffectivePermissionService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/** Optional replacement for an existing TenantPermissionGate; merge custom logic first. */
final class TenantPermissionGate
{
    public function __invoke(Authenticatable $user, string $ability): ?bool
    {
        $tenantId = app(TenantContext::class)->id();
        if (!$tenantId || str_starts_with($ability, 'platform.')) {
            return null;
        }
        // Let standard Eloquent policies handle view/create/update etc.
        $registered = DB::table('sys_permissions')->where('code', $ability)
            ->where('code', 'not like', 'platform.%')->exists();
        if (!$registered) {
            return null;
        }
        $branchId = data_get(request()->attributes->get('branch'), 'id');
        return app(TenantEffectivePermissionService::class)->allows(
            (int) $tenantId, (int) $user->getAuthIdentifier(), $ability,
            is_numeric($branchId) ? (int) $branchId : null
        );
    }
}
