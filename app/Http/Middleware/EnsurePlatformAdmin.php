<?php

namespace App\Http\Middleware;

use App\Services\Access\PlatformPermissionResolver;
use Closure;
use Illuminate\Http\Request;

/**
 * Platform routes ('platform.admin'): an active platform staff login, and (decision D-5) the platform.* code the
 * route requires in config/platform_route_permissions.php, held through an assigned platform role. A route without
 * an entry is refused, so a new platform route cannot be reached until its code is declared.
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next)
    {
        // An inactive login keeps its flag but must not reach platform screens.
        $user = $request->user();
        abort_unless($user?->isPlatformAdmin() && $user->status === 'active', 403);
        $code = config('platform_route_permissions', [])[(string) $request->route()?->getName()] ?? null; // names contain dots
        abort_unless(is_string($code) && app(PlatformPermissionResolver::class)->allows($user, $code), 403,
            is_string($code) ? "This needs the {$code} permission." : 'This platform page has no permission declared.');
        return $next($request);
    }
}
