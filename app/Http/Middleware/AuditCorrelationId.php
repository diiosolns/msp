<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Register on web requests if correlation IDs are useful for audit investigations. */
final class AuditCorrelationId
{
    public function handle(Request $request, Closure $next): Response
    {
        // Do not trust arbitrary caller-supplied correlation identifiers.
        $id = (string) Str::uuid();
        $request->attributes->set('correlation_id', $id);
        $response = $next($request);
        $response->headers->set('X-Correlation-ID', $id);
        return $response;
    }
}
