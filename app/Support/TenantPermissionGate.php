<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Access\PermissionResolver;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/** Resolves catalogue permission codes for Gate/@can in the current institution; null for anything else. */
final class TenantPermissionGate
{
    public function __invoke(Authenticatable $user, string $ability): ?bool
    {
        if (!preg_match('/^[a-z_]+(\.[a-z_]+)+$/', $ability) || str_starts_with($ability, 'platform.')) {
            return null;
        }
        if (!DB::table('sys_permissions')->where('code', $ability)->exists()) {
            return null;
        }
        $tenantId = app(TenantContext::class)->id();
        if (!$tenantId) {
            return false;
        }
        $branchId = data_get(request()->attributes->get('branch'), 'id');
        return app(PermissionResolver::class)->allows(
            (int) $tenantId, (int) $user->getAuthIdentifier(), $ability, is_numeric($branchId) ? (int) $branchId : null
        );
    }
}
