<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * V1-D96: a record id in a tenant route that is unknown, or belongs to another institution, is answered 404 here,
 * before the controller validates the request. Previously many form requests validated first, so another
 * institution's user saw field-level messages (never data) before the 404.
 *
 * Only ownership by institution is checked (config/record_parameters.php maps each parameter to its table).
 * Branch scope, permissions and parent/child consistency stay with the services, which re-check everything.
 * A row whose tenant_id is NULL (a platform-wide record) is left to the controller.
 */
final class EnsureTenantRecord
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $tenant = $this->context->id();
        if ($route === null || $tenant === null || $route->parameterNames() === []) {
            return $next($request);
        }

        $tables = (array) config('record_parameters.tables', []);
        $notRecords = (array) config('record_parameters.not_records', []);
        $template = explode('/', $route->uri());
        foreach ($template as $i => $segment) {
            if (! preg_match('/^\{(\w+)\??\}$/', $segment, $m)) {
                continue;
            }
            $context = preg_replace('/\{\w+\??\}/', '*', implode('/', array_slice($template, 0, $i))).'/'.$segment;
            $context = preg_replace('#^api/v1/#', '', $context);
            if (in_array($context, $notRecords, true) || ! isset($tables[$context])) {
                continue;
            }
            $value = $route->parameter($m[1]);
            if (is_object($value)) {
                $value = method_exists($value, 'getKey') ? $value->getKey() : null;
            }
            if (! is_numeric($value) || (int) $value < 1) {
                abort(404);
            }
            $owner = DB::table($tables[$context])->where('id', (int) $value)->value('tenant_id');
            $exists = $owner !== null || DB::table($tables[$context])->where('id', (int) $value)->exists();
            abort_unless($exists, 404);
            abort_if($owner !== null && (int) $owner !== $tenant, 404);
        }

        return $next($request);
    }
}
