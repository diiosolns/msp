<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Phase 9C decisions: D-40 (plan limits block new additions; existing excess is grandfathered) and
 * D-42 (the sign-in limit is keyed by email and address, with a per-address ceiling).
 */
final class Phase9CPolicyTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    public function test_plan_limits_block_by_default_and_existing_excess_is_kept(): void
    {
        $this->bootPhase5();
        $this->assertSame('block', \App\Services\Platform\PlanQuota::mode(), 'D-40: block is the default.');
        // A downgrade leaves the institution above its plan: 2 branches and several active staff against limits of 1.
        $plan = DB::table('sub_plans')->insertGetId(['code' => 'TINY', 'name' => 'Tiny', 'price' => '0.0000', 'currency_code' => 'TZS',
            'billing_cycle' => 'monthly', 'max_branches' => 1, 'max_users' => 1, 'max_clients' => 0, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('sub_subscriptions')->insert(['tenant_id' => $this->t->id, 'plan_id' => $plan, 'status' => 'active',
            'starts_at' => now()->toDateString(), 'billing_currency' => 'TZS', 'agreed_price' => '0.0000', 'created_at' => now(), 'updated_at' => now()]);
        $branches = DB::table('branch_offices')->where('tenant_id', $this->t->id)->count();
        $active = DB::table('tenant_users')->where('tenant_id', $this->t->id)->where('status', 'active')->count();
        $this->assertGreaterThan(1, $branches);

        // Nothing existing is removed or deactivated, and an over-limit branch can still be edited.
        $this->as('owner')->put(route('branches.update', $this->branch2), ['name' => 'Branch Two renamed', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Branch Two renamed', DB::table('branch_offices')->where('id', $this->branch2)->value('name'));

        // A further branch is refused with the grandfathering explanation.
        $this->as('owner')->post(route('branches.store'), ['name' => 'One too many'])->assertSessionHasErrors('branches');
        $this->assertStringContainsString('grandfathered', (string) session('errors')->first('branches'));
        $this->assertSame($branches, DB::table('branch_offices')->where('tenant_id', $this->t->id)->count());

        // Reactivating a staff member counts as an addition and is refused; editing an active one is not.
        $staff = $this->u['cashier'];
        $membership = DB::table('tenant_users')->where('tenant_id', $this->t->id)->where('user_id', $staff->id)->first();
        $role = (int) DB::table('sys_user_roles')->where('tenant_id', $this->t->id)->where('user_id', $staff->id)->value('role_id');
        $form = fn (string $status, string $name) => ['name' => $name, 'email' => $staff->email, 'branch_id' => $this->t->branch_id,
            'role_id' => $role, 'status' => $status];
        $this->as('owner')->put(route('users.update', $membership->id), $form('active', 'Cashier renamed'))->assertSessionHasNoErrors();
        DB::table('tenant_users')->where('id', $membership->id)->update(['status' => 'inactive']);
        $this->as('owner')->put(route('users.update', $membership->id), $form('active', 'Cashier again'))->assertSessionHasErrors('users');
        $this->assertSame('inactive', DB::table('tenant_users')->where('id', $membership->id)->value('status'));
        $this->assertSame($active - 1, DB::table('tenant_users')->where('tenant_id', $this->t->id)->where('status', 'active')->count());

        // The usage screen states what is kept.
        $admin = $this->user('p9c-platform', true);
        $this->actingAs($admin)->get(route('platform.usage.index'))->assertOk()->assertSee('kept (grandfathered)');

        // "report" keeps the pre-V1 behaviour for an installation that chooses it.
        config(['subscriptions.quota_enforcement' => 'report']);
        $this->as('owner')->post(route('branches.store'), ['name' => 'Allowed in report mode'])->assertSessionHasNoErrors();
    }

    public function test_the_sign_in_limit_is_keyed_by_email_and_address(): void
    {
        $this->seedAccessCatalogue();
        $this->user('p9c-victim');
        $attempt = fn (string $email, string $ip = '10.0.0.1') => $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('login.store'), ['email' => $email, 'password' => 'wrong-password-123']);

        for ($i = 0; $i < 5; $i++) {
            $this->assertNotSame(429, $attempt('p9c-victim@example.test')->getStatusCode());
        }
        $this->assertSame(429, $attempt('p9c-victim@example.test')->getStatusCode(), 'Sixth try for the same email and address.');
        // Another account from the same address, and the same account from another address, are not blocked by it.
        $this->assertNotSame(429, $attempt('someone-else@example.test')->getStatusCode());
        $this->assertNotSame(429, $attempt('P9C-Victim@example.test', '10.0.0.2')->getStatusCode());

        // The per-address ceiling stops one address cycling through many emails.
        RateLimiter::clear('login-ip|10.0.0.3');
        config(['microfinance_access.login_per_ip_per_minute' => 3]);
        foreach (['a', 'b', 'c'] as $n) {
            $this->assertNotSame(429, $attempt("spray-{$n}@example.test", '10.0.0.3')->getStatusCode());
        }
        $this->assertSame(429, $attempt('spray-d@example.test', '10.0.0.3')->getStatusCode());
    }
}
