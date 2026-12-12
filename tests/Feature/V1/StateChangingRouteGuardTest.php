<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8: every state-changing route (POST, PUT, PATCH, DELETE) is checked from three positions, with the request
 * body filled until validation passes so the call reaches the authorization or record check:
 *  - a guest is sent to the login page (or gets 401/419) and nothing changes;
 *  - an active member of the institution with no role and no grant is refused (403/404) on every tenant route,
 *    aimed at the institution's own records, and nothing changes;
 *  - the institution owner, who is not a platform administrator, is refused on every platform route.
 * No call may answer 500. Self-service routes any signed-in user may use are listed with the reason.
 */
final class StateChangingRouteGuardTest extends MariaDbTestCase
{
    use Phase7Fixtures;
    use RouteSweep;

    /** Routes a guest may call: sign-in, registration, password reset, public contact and help forms, signed callbacks. */
    private const PUBLIC_ROUTES = [
        'login.store', 'register.store', 'password.email', 'password.update', 'marketing.contact.submit', 'help.support.send',
        'msp.locale.update', 'communications.webhooks.sms', 'payments.callbacks', 'storage.local.upload',
        'boost.browser-logs', 'debugbar.cache.delete', 'debugbar.queries.explain',
    ];

    /** Self-service tenant routes any active member may use on their own data. */
    private const SELF_SERVICE = ['tenant.select.store'];

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_state_changing_routes_refuse_guests_unprivileged_members_and_non_admins(): void
    {
        $this->bootPhase7();
        $this->openYear($this->other->id);
        $tables = array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW TABLES'));
        foreach (array_unique(self::contextTables()) as $table) {
            if ($table !== 'sys_users' && DB::table($table)->where('tenant_id', $this->t->id)->doesntExist()) {
                $this->syntheticRow($table, $this->t->id);
            }
        }
        $bare = $this->user('p8-bare-member');
        DB::table('tenant_users')->insert(['tenant_id' => $this->t->id, 'user_id' => $bare->id, 'is_owner' => false, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('branch_user_assignments')->insert(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'user_id' => $bare->id,
            'is_primary' => true, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->withoutMiddleware(ThrottleRequests::class);

        $problems = [];
        $checked = ['guest' => 0, 'member' => 0, 'platform' => 0];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $methods = array_values(array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']));
            $name = (string) $route->getName();
            if ($methods === [] || in_array($name, self::PUBLIC_ROUTES, true)) {
                continue;
            }
            $middleware = app('router')->gatherRouteMiddleware($route);
            $path = $this->victimPath($route, $this->t->id, $tables, $missing) ?? preg_replace('/\{\w+\??\}/', '1', $route->uri());
            foreach ($methods as $method) {
                // Guest.
                $before = $this->fingerprint($tables);
                $this->app['auth']->forgetGuards();
                $response = $this->call($method, '/' . $path, ['_token' => 'x']);
                $status = $response->getStatusCode();
                $toLogin = $status === 302 && str_contains((string) $response->headers->get('Location'), '/login');
                if (!($toLogin || in_array($status, [401, 403, 404, 419], true)) || $this->fingerprint($tables) !== $before) {
                    $problems[] = "guest {$method} /{$path} ({$name}) → {$status}";
                }
                $checked['guest']++;

                if (in_array(EnsurePlatformAdmin::class, $middleware, true)) {
                    $status = $this->sendAs($this->t->owner, $method, $path, $route, $tables, $changed);
                    if (!in_array($status, [403, 404], true) || $changed) {
                        $problems[] = "owner (not platform admin) {$method} /{$path} ({$name}) → {$status}" . ($changed ? ' changed ' . implode(',', $changed) : '');
                    }
                    $checked['platform']++;
                } elseif (in_array(ResolveTenant::class, $middleware, true) && !in_array($name, self::SELF_SERVICE, true)) {
                    $status = $this->sendAs($bare, $method, $path, $route, $tables, $changed);
                    if (!in_array($status, [403, 404], true) || $changed) {
                        $problems[] = "bare member {$method} /{$path} ({$name}) → {$status}" . ($changed ? ' changed ' . implode(',', $changed) : '')
                            . ($status === 302 ? ' invalid: ' . implode(',', $this->validationKeys()) : '');
                    }
                    $checked['member']++;
                }
            }
        }

        fwrite(STDERR, "\nStateChangingRouteGuard: " . json_encode($checked) . "\n");
        $this->assertSame([], $problems, "State-changing routes that were not refused:\n" . implode("\n", $problems));
        $this->assertGreaterThan(250, $checked['guest']);
        $this->assertGreaterThan(150, $checked['member']);
        $this->assertGreaterThan(50, $checked['platform']);
    }

    /** Sends the request as $user, filling the body until validation passes; returns the final status. */
    private function sendAs(\App\Models\User $user, string $method, string $path, \Illuminate\Routing\Route $route, array $tables, ?array &$changed): int
    {
        $before = $this->fingerprint($tables);
        $payload = ['_token' => 'x'];
        $record = $this->targetRow($route, $path);
        for ($round = 0; $round < 6; $round++) {
            $response = $this->asMember($user, $this->t->id)->call($method, '/' . $path, $payload);
            $missing = $response->getStatusCode() === 302 ? $this->validationKeys() : [];
            $next = $payload;
            foreach ($missing as $field) {
                $next[$field] = $this->plausible($field, $record, $round, $payload[$field] ?? null);
            }
            if ($missing === [] || $next === $payload) {
                break; // accepted, refused, or nothing left to try
            }
            $payload = $next;
        }
        $changed = array_keys(array_diff_assoc($this->fingerprint($tables), $before));
        return $response->getStatusCode();
    }
}
