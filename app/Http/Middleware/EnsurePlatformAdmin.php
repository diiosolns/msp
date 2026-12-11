<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class EnsurePlatformAdmin {
    public function handle(Request $request, Closure $next) {
        // An inactive login keeps its flag but must not reach platform screens.
        abort_unless($request->user()?->isPlatformAdmin() && $request->user()->status === 'active', 403);
        return $next($request);
    }
}
