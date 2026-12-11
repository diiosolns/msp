<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 3: role matrix over real HTTP requests (list, open, edit, decide, download, export, direct POST)
 * for every V1 persona, plus membership/assignment edge cases and sidebar-versus-server agreement.
 * Expectations derive from config/microfinance_access.php roles; see docs/V1_ACCESS.md.
 */
final class PersonaAccessMatrixTest extends MariaDbTestCase
{
    private object $a;
    private object $b;
    private int $branch2;
    /** @var array<string, User> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->tenant('PA');
        $this->b = $this->tenant('PB');
        $this->seedAccessCatalogue();
        $this->branch2 = DB::table('branch_offices')->insertGetId([
            'tenant_id' => $this->a->id, 'code' => 'PA-B2', 'name' => 'PA Branch 2', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->p = [
            'owner' => $this->a->owner,
            'admin' => $this->institutionStaff($this->a, 'p-admin', 'Institution Administrator'),
            'manager' => $this->staff($this->a, 'p-manager', 'Branch Manager'),
            'officer' => $this->staff($this->a, 'p-officer', 'Loan Officer'),
            'cashier' => $this->staff($this->a, 'p-cashier', 'Cashier'),
            'accountant' => $this->staff($this->a, 'p-accountant', 'Accountant'),
            'platform' => $this->user('p-platform', true),
            'restricted' => $this->staff($this->a, 'p-readonly', 'Read Only'),
        ];
    }

    private function institutionStaff(object $tenant, string $handle, string $role): User
    {
        $user = $this->user($handle);
        DB::table('tenant_users')->insert(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'is_owner' => false,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->grantRole($tenant->id, $user->id, $role, null);
        return $user;
    }

    private function grantRole(int $tenantId, int $userId, string $role, ?int $branchId): void
    {
        DB::table('sys_user_roles')->insert(['tenant_id' => $tenantId, 'user_id' => $userId,
            'role_id' => DB::table('sys_roles')->where('tenant_id', $tenantId)->where('name', $role)->value('id'),
            'branch_id' => $branchId, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function assign(int $tenantId, int $userId, int $branchId, $from = null, $to = null): void
    {
        DB::table('branch_user_assignments')->insert(['tenant_id' => $tenantId, 'branch_id' => $branchId, 'user_id' => $userId,
            'is_primary' => false, 'assigned_at' => $from ?? now(), 'ended_at' => $to, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function directRule(int $tenantId, int $userId, string $code, string $effect, ?int $branchId = null): void
    {
        DB::table('sys_user_permissions')->insert(['tenant_id' => $tenantId, 'user_id' => $userId,
            'permission_id' => DB::table('sys_permissions')->where('code', $code)->value('id'),
            'effect' => $effect, 'branch_id' => $branchId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function client(object $tenant, ?int $branchId = null, array $extra = []): int
    {
        return DB::table('client_profiles')->insertGetId($extra + [
            'tenant_id' => $tenant->id, 'branch_id' => $branchId ?? $tenant->branch_id, 'uuid' => (string) Str::uuid(),
            'client_number' => 'C-' . Str::random(8), 'client_type' => 'individual', 'first_name' => 'Persona',
            'last_name' => 'Client', 'kyc_status' => 'pending', 'status' => 'active', 'registered_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function as(string $persona): static
    {
        return $this->asMember($this->p[$persona], $this->a->id);
    }

    private function allowed(int $status): bool
    {
        $this->assertNotSame(500, $status, 'Server error instead of an access decision');
        return !in_array($status, [401, 403, 404], true);
    }

    /** Each row: request => personas expected to be allowed. All other personas must be refused (401/403/404). */
    public function test_role_matrix_over_http(): void
    {
        $results = $this->runMatrix();
        $this->assertSame([], $results['mismatches'], "Server decision differs from the role catalogue:\n" . implode("\n", $results['mismatches']));
    }

    /** @return array{mismatches: list<string>} */
    private function runMatrix(): array
    {
        $client = $this->client($this->a);
        $all = array_keys($this->p);
        $matrix = [
            'list GET /clients' => [fn () => $this->get('/clients'), ['owner', 'admin', 'manager', 'officer', 'cashier', 'restricted']],
            'open GET /clients/{id}' => [fn () => $this->get("/clients/{$client}"), ['owner', 'admin', 'manager', 'officer', 'cashier', 'restricted']],
            'edit GET /clients/{id}/edit' => [fn () => $this->get("/clients/{$client}/edit"), ['owner', 'admin', 'manager', 'officer']],
            'download GET /reports/download/portfolio/csv' => [fn () => $this->get('/reports/download/portfolio/csv'), ['owner', 'admin', 'accountant']],
            'list GET /reports/portfolio' => [fn () => $this->get('/reports/portfolio'), ['owner', 'admin', 'manager', 'officer', 'accountant']],
            'export GET /dashboard/export' => [fn () => $this->get('/dashboard/export'), ['owner', 'admin', 'manager']],
            'export GET /audit/export' => [fn () => $this->get('/audit/export'), ['owner', 'admin']],
            'list GET /accounting/journals' => [fn () => $this->get('/accounting/journals'), ['owner', 'accountant']],
            'open GET /users/{membership} (never logged in)' => [fn () => $this->get('/users/' . DB::table('tenant_users')->where('tenant_id', $this->a->id)->where('user_id', $this->p['cashier']->id)->value('id')), ['owner', 'admin', 'manager']],
            'list GET /roles' => [fn () => $this->get('/roles'), ['owner', 'admin']],
            'open GET /loans/repayments/create' => [fn () => $this->get('/loans/repayments/create'), ['owner', 'cashier']],
            'open GET /loans/applications/create' => [fn () => $this->get('/loans/applications/create'), ['owner', 'manager', 'officer']],
            'platform GET /platform/dashboard' => [fn () => $this->get('/platform/dashboard'), ['platform']],
        ];
        $mismatches = [];
        foreach ($matrix as $label => [$request, $expected]) {
            foreach ($all as $persona) {
                $this->as($persona);
                $status = $request()->baseResponse->getStatusCode();
                app(\App\Services\Access\PermissionResolver::class)->forget();
                $this->flushSession();
                if ($this->allowed($status) !== in_array($persona, $expected, true)) {
                    $mismatches[] = sprintf('%-48s %-11s got %d, expected %s', $label, $persona, $status, in_array($persona, $expected, true) ? 'allowed' : 'refused');
                }
            }
        }

        // decide: KYC decision needs clients.kyc.verify in the client's branch plus the assignee/owner rule.
        foreach ($all as $persona) {
            $user = $this->p[$persona];
            $target = $this->client($this->a, null, ['kyc_status' => 'submitted', 'kyc_assigned_to' => $user->id,
                'kyc_submitted_by' => $this->a->owner->id, 'registered_by' => $this->a->owner->id, 'kyc_submitted_at' => now()]);
            $status = $this->as($persona)->post("/clients/{$target}/kyc/decision", ['decision' => 'needs_review',
                'review_type' => 'initial', 'findings' => 'Persona matrix review findings.', 'override_reason' => 'Persona matrix owner override.', 'kyc_version' => 0])->status();
            $this->flushSession();
            $expected = in_array($persona, ['owner', 'admin', 'manager'], true);
            $decided = DB::table('client_kyc_reviews')->where('client_id', $target)->exists();
            if ($decided !== $expected || ($expected && !$this->allowed($status))) {
                $mismatches[] = sprintf('%-48s %-11s got %d (review %s), expected %s', 'decide POST /clients/{id}/kyc/decision', $persona, $status, $decided ? 'written' : 'none', $expected ? 'allowed' : 'refused');
            }
        }

        // direct HTTP: a POST without any UI. Refused personas must get 403 before validation; nothing is written.
        foreach ($all as $persona) {
            $before = DB::table('client_profiles')->count();
            $status = $this->as($persona)->post('/clients', [])->status();
            $this->flushSession();
            $expected = in_array($persona, ['owner', 'admin', 'manager', 'officer'], true);
            // Allowed personas fail validation (302 back with errors); refused ones get 403.
            if (($status === 403) === $expected || DB::table('client_profiles')->count() !== $before) {
                $mismatches[] = sprintf('%-48s %-11s got %d', 'direct POST /clients (empty body)', $persona, $status);
            }
        }
        return ['mismatches' => $mismatches];
    }

    public function test_officer_cannot_decide_kyc_assigned_to_them(): void
    {
        // Regression: decide used clients.update (held by Loan Officer) instead of clients.kyc.verify.
        $officer = $this->p['officer'];
        $client = $this->client($this->a, null, ['kyc_status' => 'submitted', 'kyc_assigned_to' => $officer->id,
            'kyc_submitted_by' => $this->a->owner->id, 'registered_by' => $this->a->owner->id]);
        $this->as('officer')->post("/clients/{$client}/kyc/decision", ['decision' => 'needs_review', 'review_type' => 'initial',
            'findings' => 'Officer attempts own decision.', 'kyc_version' => 0])->assertForbidden();
        $this->as('officer')->get("/clients/{$client}")->assertOk()->assertDontSee('Review / Approve KYC');
        $this->as('manager')->get("/clients/{$client}")->assertOk()->assertDontSee('Review / Approve KYC'); // not the assignee
    }

    public function test_direct_denial_overrides_role_and_owner(): void
    {
        $client = $this->client($this->a);
        $this->directRule($this->a->id, $this->p['officer']->id, 'clients.update', 'deny');
        $this->as('officer')->get("/clients/{$client}/edit")->assertForbidden();
        $this->as('officer')->get("/clients/{$client}")->assertOk()->assertDontSee("/clients/{$client}/edit");

        $this->directRule($this->a->id, $this->a->owner->id, 'reports.export', 'deny');
        $this->as('owner')->get('/reports/download/portfolio/csv')->assertForbidden();
        $this->as('owner')->get('/reports/portfolio')->assertOk();
    }

    public function test_direct_allow_is_limited_to_its_branch(): void
    {
        $here = $this->client($this->a);
        $there = $this->client($this->a, $this->branch2);
        $this->directRule($this->a->id, $this->p['restricted']->id, 'clients.update', 'allow', $this->a->branch_id);
        $this->as('restricted')->get("/clients/{$here}/edit")->assertOk();
        $this->assertFalse($this->allowed($this->as('restricted')->get("/clients/{$there}/edit")->status()));
    }

    public function test_ended_and_future_branch_assignments_grant_nothing(): void
    {
        $here = $this->client($this->a);
        $ended = $this->staff($this->a, 'p-ended', 'Loan Officer');
        DB::table('branch_user_assignments')->where('user_id', $ended->id)->update(['ended_at' => now()->subDay()]);
        $future = $this->staff($this->a, 'p-future', 'Loan Officer');
        DB::table('branch_user_assignments')->where('user_id', $future->id)->update(['assigned_at' => now()->addDay()]);
        foreach ([$ended, $future] as $user) {
            $this->assertFalse($this->allowed($this->asMember($user, $this->a->id)->get("/clients/{$here}")->status()));
            $this->assertFalse($this->allowed($this->asMember($user, $this->a->id)->get('/loans/applications/create')->status()));
            app(\App\Services\Access\PermissionResolver::class)->forget();
        }
    }

    public function test_inactive_membership_and_inactive_user_are_refused(): void
    {
        DB::table('tenant_users')->where('user_id', $this->p['manager']->id)->update(['status' => 'inactive']);
        $this->as('manager')->get('/clients')->assertForbidden();
        DB::table('sys_users')->where('id', $this->p['officer']->id)->update(['status' => 'suspended']);
        $r = $this->as('officer')->get('/clients');
        $this->assertFalse($this->allowed($r->status()), 'suspended user got '.$r->status().' '.substr(strip_tags((string) $r->getContent()),0,300));
        DB::table('sys_users')->where('id', $this->p['platform']->id)->update(['status' => 'suspended']);
        $this->assertFalse($this->allowed($this->actingAs($this->p['platform']->fresh())->get('/platform/dashboard')->status()));
    }

    public function test_user_in_two_branches_with_distinct_roles(): void
    {
        $user = $this->staff($this->a, 'p-dual', 'Cashier');           // HQ: Cashier
        $this->assign($this->a->id, $user->id, $this->branch2);
        $this->grantRole($this->a->id, $user->id, 'Loan Officer', $this->branch2);  // Branch 2: Loan Officer
        $hq = $this->client($this->a);
        $b2 = $this->client($this->a, $this->branch2);
        $this->asMember($user, $this->a->id)->get("/clients/{$b2}/edit")->assertOk();
        $this->assertFalse($this->allowed($this->asMember($user, $this->a->id)->get("/clients/{$hq}/edit")->status()));
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        $this->assertSame([$this->branch2], $resolver->branchIdsFor($this->a->id, $user->id, 'clients.update'));
        $this->assertSame([$this->a->branch_id], $resolver->branchIdsFor($this->a->id, $user->id, 'loans.repayments.create'));
    }

    public function test_tenant_switching_and_cross_tenant_rejection(): void
    {
        $user = $this->staff($this->a, 'p-multi', 'Branch Manager');
        DB::table('tenant_users')->insert(['tenant_id' => $this->b->id, 'user_id' => $user->id, 'is_owner' => false,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->assign($this->b->id, $user->id, $this->b->branch_id);
        $this->grantRole($this->b->id, $user->id, 'Read Only', $this->b->branch_id);
        $clientA = $this->client($this->a);
        $clientB = $this->client($this->b);

        // Two memberships, no choice yet: browsers are sent to the selector.
        $this->actingAs($user)->get('/clients')->assertRedirect(route('tenant.select'));
        $this->actingAs($user)->get(route('tenant.select'))->assertOk()->assertSee('Institution PA')->assertSee('Institution PB');

        $this->actingAs($user)->post(route('tenant.select.store'), ['tenant_id' => $this->b->id])->assertRedirect();
        $this->assertSame($this->b->id, (int) session('active_tenant_id'));
        $this->get("/clients/{$clientB}")->assertOk();
        $this->get("/clients/{$clientB}/edit")->assertForbidden(); // Read Only in B
        $this->assertFalse($this->allowed($this->get("/clients/{$clientA}")->status()));

        $this->post(route('tenant.select.store'), ['tenant_id' => $this->a->id])->assertRedirect();
        $this->get("/clients/{$clientA}/edit")->assertOk();      // Branch Manager in A
        $this->get('/dashboard')->assertOk()->assertSee('Switch institution');
        $this->actingAs($this->p['manager'])->withSession(['active_tenant_id' => $this->a->id])->get('/dashboard')->assertOk()->assertDontSee('Switch institution');
        $this->actingAs($user)->withSession(['active_tenant_id' => $this->a->id]);
        $this->assertFalse($this->allowed($this->get("/clients/{$clientB}")->status()));

        // Non-member and suspended institutions cannot be selected.
        $c = $this->tenant('PC');
        $this->post(route('tenant.select.store'), ['tenant_id' => $c->id])->assertSessionHasErrors();
        DB::table('tenant_institutions')->where('id', $this->b->id)->update(['status' => 'suspended']);
        $this->post(route('tenant.select.store'), ['tenant_id' => $this->b->id])->assertSessionHasErrors();
        $this->assertSame($this->a->id, (int) session('active_tenant_id'));
    }

    public function test_platform_admin_has_no_tenant_access_without_membership(): void
    {
        $client = $this->client($this->a);
        $this->assertFalse($this->allowed($this->as('platform')->get("/clients/{$client}")->status()));
        $this->actingAs($this->p['owner'])->get('/platform/dashboard')->assertForbidden();
    }

    public function test_newly_provisioned_tenant_gets_roles_idempotently_and_keeps_custom_grants(): void
    {
        $c = $this->tenant('PN');
        $provisioner = app(\App\Services\Access\TenantRoleProvisioner::class);
        $provisioner->provision($c->id);
        $count = fn () => DB::table('sys_role_permissions')->where('tenant_id', $c->id)->count();
        $roles = DB::table('sys_roles')->where('tenant_id', $c->id)->pluck('name')->all();
        foreach (['Institution Owner', 'Institution Administrator', 'Branch Manager', 'Loan Officer', 'Cashier', 'Accountant', 'Read Only'] as $r) {
            $this->assertContains($r, $roles);
        }
        $this->assertSame(0, DB::table('sys_role_permissions as rp')->join('sys_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.tenant_id', $c->id)->where('p.code', 'like', 'platform.%')->count());

        // Custom grant on a system role and a direct denial survive re-provisioning; nothing is duplicated.
        $readOnly = DB::table('sys_roles')->where('tenant_id', $c->id)->where('name', 'Read Only')->value('id');
        $custom = DB::table('sys_permissions')->where('code', 'clients.export')->value('id');
        DB::table('sys_role_permissions')->insert(['tenant_id' => $c->id, 'role_id' => $readOnly, 'permission_id' => $custom,
            'created_at' => now(), 'updated_at' => now()]);
        $this->directRule($c->id, $c->owner->id, 'clients.update', 'deny');
        $before = $count();
        $provisioner->provision($c->id);
        $provisioner->provision($c->id);
        $this->assertSame($before, $count());
        $this->assertTrue(DB::table('sys_role_permissions')->where('role_id', $readOnly)->where('permission_id', $custom)->exists());
        $this->assertSame(1, DB::table('sys_user_permissions')->where('tenant_id', $c->id)->count());

        $staff = $this->staff($c, 'pn-officer', 'Loan Officer');
        $this->asMember($staff, $c->id)->get('/loans/applications/create')->assertOk();
        $client = $this->client($c);
        $this->asMember($c->owner, $c->id)->get("/clients/{$client}/edit")->assertForbidden(); // owner denial
    }

    /** Every sidebar link a persona sees must be answered by the server without a refusal. */
    public function test_visible_sidebar_links_match_server_decisions(): void
    {
        $this->assertSame([], $this->sidebarMismatches());
    }

    /** @return list<string> */
    public function sidebarMismatches(): array
    {
        $mismatches = [];
        foreach (['owner', 'admin', 'manager', 'officer', 'cashier', 'accountant', 'restricted'] as $persona) {
            $html = $this->as($persona)->get('/dashboard')->assertOk()->getContent();
            $this->flushSession();
            $start = strpos($html, 'id="sidebar-menu"');
            $this->assertNotFalse($start, "{$persona}: sidebar missing");
            $end = strpos($html, '</aside>', $start) ?: strlen($html);
            preg_match_all('/href="([^"#]+)"/', substr($html, $start, $end - $start), $m);
            $base = rtrim((string) config('app.url'), '/');
            $links = array_unique(array_filter(array_map(fn ($h) => html_entity_decode(str_starts_with($h, $base) ? substr($h, strlen($base)) : $h), $m[1]),
                fn ($h) => str_starts_with($h, '/') && !str_starts_with($h, '//') && !str_contains($h, 'logout')));
            $this->assertNotEmpty($links, "{$persona}: no sidebar links");
            // Reverse direction: a mapped sidebar destination the persona does not see must be refused.
            foreach (array_keys((array) config('sidebar_permissions')) as $name) {
                $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName($name);
                if (!$route || str_starts_with($name, 'platform.') || !in_array('GET', $route->methods(), true) || $route->parameterNames() !== []) continue;
                $href = '/' . ltrim($route->uri(), '/');
                if (in_array($href, $links, true)) continue;
                $status = $this->as($persona)->get($href)->baseResponse->getStatusCode();
                app(\App\Services\Access\PermissionResolver::class)->forget();
                $this->flushSession();
                if ($this->allowed($status)) {
                    $mismatches[] = "{$persona} does not see {$href} ({$name}) but the server answers {$status}";
                }
            }
            foreach ($links as $href) {
                $status = $this->as($persona)->get($href)->status();
                app(\App\Services\Access\PermissionResolver::class)->forget();
                $this->flushSession();
                if (!$this->allowed($status)) {
                    $mismatches[] = "{$persona} sees {$href} but the server answers {$status}";
                }
            }
        }
        return $mismatches;
    }
}
