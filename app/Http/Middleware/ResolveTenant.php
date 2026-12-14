<?php

namespace App\Http\Middleware;

use App\Models\Tenancy\TenantInstitution;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(
        private readonly TenantContext $context
    ) {}

    public function handle(
        Request $request,
        Closure $next
    ): Response {
        // Prevent stale context and permission snapshots between requests.
        $this->context->clear();
        app(\App\Services\Access\PermissionResolver::class)->forget();

        $user = $request->user();

        abort_unless(
            $user !== null,
            401,
            'Authentication required.'
        );

        abort_unless(
            $user->status === 'active',
            403,
            'Your account is inactive.'
        );

        // Platform routes do not require tenant context.
        if ($request->routeIs('platform.*')) {
            abort_unless(
                (bool) $user->is_platform_admin,
                403,
                'Platform administrator access required.'
            );

            return $next($request);
        }

        $isCentralHost = $this->isCentralHost($request);

        // 1. Resolve tenant from route parameter.
        $routeTenant = $this->fromRoute($request);

        // 2. Resolve tenant from verified custom domain. A domain shared by several institutions (Phase 9G)
        //    resolves to the signed-in user's own institution among them.
        $hostTenant = $this->fromHost($request, $routeTenant, $user->getAuthIdentifier());

        // Prevent conflicting tenant identities.
        if ($routeTenant && $hostTenant) {
            abort_unless(
                (string) $routeTenant->getKey() ===
                (string) $hostTenant->getKey(),
                403,
                'The requested institution does not match this domain.'
            );
        }

        // A custom domain always identifies its own tenant.
        if ($hostTenant !== null) {
            $tenant = $hostTenant;
        } elseif ($routeTenant !== null) {
            abort_unless(
                $isCentralHost,
                404,
                'Unknown institution domain.'
            );

            $tenant = $routeTenant;
        } else {
            // Session and membership fallback are permitted
            // only on the central application domain.
            if (!$isCentralHost) {
                Log::warning('Unknown institution domain.', [
                    'host' => $request->getHost(),
                    'path' => $request->path(),
                    'user_id' => $user->getAuthIdentifier(),
                    'app_url' => config('app.url'),
                ]);
                
               /* dd([
                    'request_host' => $request->getHost(),
                    'request_url' => $request->fullUrl(),
                    'app_url' => config('app.url'),
                    'central_host' => parse_url(config('app.url'), PHP_URL_HOST),
                    'is_central_host' => $this->isCentralHost($request),
                ]);*/

                abort(
                    404,
                    'Unknown institution domain. Please use the correct application URL.'
                );
            }

            // 3. Resolve from the selected institution in session.
            $tenant = $this->fromSession($request, $user->getAuthIdentifier());

            // 4. Fall back to the user's institution membership.
            if ($tenant === null) {
                $tenant = $this->fromMembership(
                    $user->getAuthIdentifier()
                );
            }
        }

        abort_unless(
            $tenant !== null,
            403,
            'No institution is associated with your account.'
        );

        // Verify active membership before establishing context.
        $isMember = $this->hasActiveMembership(
            $tenant->getKey(),
            $user->getAuthIdentifier()
        );

        if (!$isMember) {
            if ($hostTenant !== null) {
                // Phase 9F: a custom domain belongs to one institution. A member of another institution who signs
                // in there is refused; say which address to use instead of a bare "not a member".
                Log::warning('tenant.host_membership_mismatch', [
                    'host' => $request->getHost(),
                    'host_tenant_id' => $tenant->getKey(),
                    'user_id' => $user->getAuthIdentifier(),
                ]);
                abort(403, sprintf(
                    'This address (%s) is the custom domain of %s, and your account is not an active member of it. '
                    . 'Sign in at %s to reach your own institution.',
                    $request->getHost(),
                    $tenant->legal_name,
                    rtrim((string) config('app.url'), '/')
                ));
            }
            abort(403, 'You are not an active member of this institution.');
        }

        abort_unless(
            $tenant->status === 'active',
            403,
            $tenant->status === 'pending'
                ? 'Your institution is awaiting approval.'
                : 'Your institution is not currently active.'
        );

        // Persist the selected institution on the central domain (and on a shared domain, where the selection
        // also decides the institution).
        if (($isCentralHost || $hostTenant !== null) && $request->hasSession()) {
            $request->session()->put(
                'active_tenant_id',
                $tenant->getKey()
            );
        }

        // TenantContext::set() expects an integer ID.
        $this->context->set((int) $tenant->getKey());
        
        /*dd([
            'middleware_context_id' => $this->context->id(),
            'container_context_id' => app(TenantContext::class)->id(),
            'same_instance' => $this->context === app(TenantContext::class),
        ]);*/

        $request->attributes->set('tenant', $tenant);
        view()->share('currentTenant', $tenant);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
            $request->attributes->remove('tenant');
            view()->share('currentTenant', null);
        }
    }

    /**
     * Resolve tenant from a {tenant} route parameter.
     */
    private function fromRoute(
        Request $request
    ): ?TenantInstitution {
        $value = $request->route('tenant');

        if ($value === null) {
            return null;
        }

        if ($value instanceof TenantInstitution) {
            return $value;
        }

        abort_unless(
            is_string($value) || is_int($value),
            404,
            'Invalid institution identifier.'
        );

        $query = TenantInstitution::query();

        return ctype_digit((string) $value)
            ? $query->whereKey((int) $value)->firstOrFail()
            : $query->where('slug', (string) $value)->firstOrFail();
    }

    /**
     * Resolve tenant from a verified institution domain.
     */
    private function fromHost(
        Request $request,
        ?TenantInstitution $routeTenant,
        int|string $userId
    ): ?TenantInstitution {
        // The central domain is not a tenant custom domain.
        if ($this->isCentralHost($request)) {
            return null;
        }

        $host = strtolower(rtrim($request->getHost(), '.'));

        $domains = DB::table('tenant_domains')
            ->where('domain', $host)
            ->get(['tenant_id', 'verified_at']);

        if ($domains->isEmpty()) {
            return null;
        }

        $tenantIds = $domains->whereNotNull('verified_at')
            ->pluck('tenant_id')->map(fn ($id): int => (int) $id)
            ->unique()->values();

        abort_if(
            $tenantIds->isEmpty(),
            403,
            'Institution domain is not verified.'
        );

        if ($tenantIds->count() === 1) {
            return TenantInstitution::query()
                ->findOrFail($tenantIds->first());
        }

        return $this->fromSharedHost($request, $tenantIds->all(), $routeTenant, $userId);
    }

    /**
     * Phase 9G: a domain verified for several institutions. The host alone cannot name the institution, so pick the
     * one the signed-in user belongs to: the route's institution, then the session's selection, then the single
     * active membership among them. Several memberships go to the institution chooser; none is refused.
     *
     * @param list<int> $tenantIds
     */
    private function fromSharedHost(
        Request $request,
        array $tenantIds,
        ?TenantInstitution $routeTenant,
        int|string $userId
    ): TenantInstitution {
        if ($routeTenant !== null) {
            abort_unless(
                in_array((int) $routeTenant->getKey(), $tenantIds, true),
                403,
                'The requested institution does not match this domain.'
            );

            return $routeTenant;
        }

        $selected = $this->fromSession($request, $userId);
        if ($selected !== null && in_array((int) $selected->getKey(), $tenantIds, true)) {
            return $selected;
        }

        $memberOf = DB::table('tenant_users')
            ->whereIn('tenant_id', $tenantIds)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->distinct()
            ->pluck('tenant_id');

        if ($memberOf->isEmpty()) {
            Log::warning('tenant.shared_host_no_membership', [
                'host' => $request->getHost(),
                'tenant_ids' => $tenantIds,
                'user_id' => $userId,
            ]);
            abort(403, sprintf(
                'This address (%s) is shared by several institutions, and your account is not an active member of any of them. '
                . 'Sign in at %s to reach your own institution.',
                $request->getHost(),
                rtrim((string) config('app.url'), '/')
            ));
        }

        if ($memberOf->count() > 1) {
            if (!$request->expectsJson() && $request->isMethod('GET')) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect()->route('tenant.select'));
            }
            abort(409, 'You belong to several institutions on this address. Please select an institution.');
        }

        return TenantInstitution::query()->findOrFail($memberOf->first());
    }

    /**
     * Institutions a non-central host serves (verified domains only); null on a central or unknown host.
     * Used by the institution chooser so a shared domain only offers its own institutions.
     *
     * @return list<int>|null
     */
    public static function hostTenantIds(Request $request): ?array
    {
        $host = strtolower(rtrim($request->getHost(), '.'));
        if (in_array($host, self::centralHosts(), true)) {
            return null;
        }
        $ids = DB::table('tenant_domains')->where('domain', $host)->whereNotNull('verified_at')
            ->distinct()->pluck('tenant_id')->map(fn ($id): int => (int) $id)->all();

        return $ids === [] ? null : $ids;
    }

    /**
     * Resolve selected tenant from session.
     * Reject stale or unauthorized tenant selections.
     */
    private function fromSession(
        Request $request,
        int|string $userId
    ): ?TenantInstitution {
        if (!$request->hasSession()) {
            return null;
        }

        $tenantId = $request->session()->get('active_tenant_id');

        if ($tenantId === null) {
            return null;
        }

        if (!ctype_digit((string) $tenantId)) {
            $request->session()->forget('active_tenant_id');
            return null;
        }

        if (!$this->hasActiveMembership($tenantId, $userId)) {
            $request->session()->forget('active_tenant_id');
            return null;
        }

        $tenant = TenantInstitution::query()->find($tenantId);

        if ($tenant === null) {
            $request->session()->forget('active_tenant_id');
        }

        return $tenant;
    }

    /**
     * Resolve tenant from active user memberships.
     */
    private function fromMembership(
        int|string $userId
    ): ?TenantInstitution {
        $tenantIds = DB::table('tenant_users')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->distinct()
            ->limit(2)
            ->pluck('tenant_id');

        if ($tenantIds->isEmpty()) {
            return null;
        }

        if ($tenantIds->count() > 1) {
            // Let browser users choose; API/JSON callers get an explicit conflict.
            $request = request();
            if (!$request->expectsJson() && $request->isMethod('GET')) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect()->route('tenant.select'));
            }
            abort(409, 'You belong to multiple institutions. Please select an institution.');
        }

        return TenantInstitution::query()
            ->find($tenantIds->first());
    }

    /**
     * Verify user belongs to the requested tenant.
     */
    private function hasActiveMembership(
        int|string $tenantId,
        int|string $userId
    ): bool {
        return DB::table('tenant_users')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Check whether the request uses the central SaaS domain.
     */
    private function isCentralHost(
        Request $request
    ): bool {
        $currentHost = strtolower(
            rtrim($request->getHost(), '.')
        );

        return in_array($currentHost, self::centralHosts(), true);
    }

    /**
     * Hosts of the shared application: the APP_URL host plus tenant_management.central_domains.
     *
     * @return list<string>
     */
    public static function centralHosts(): array
    {
        $hosts = (array) config('tenant_management.central_domains', []);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (is_string($appHost) && $appHost !== '') {
            $hosts[] = $appHost;
        }

        return array_values(array_unique(array_filter(array_map(
            static fn ($h): string => strtolower(rtrim(trim((string) $h), '.')),
            $hosts
        ))));
    }
}
