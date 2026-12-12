<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\DB;

/**
 * Phase 8 workflow matrix: tenant setup through the platform screens — plan, institution (with its default roles),
 * domain, initial owner, activation, subscription, invoice, confirmed payment and reversal, void — then the owner
 * signs in to the institution, and plan quotas in "report" and "block" mode.
 */
final class PlatformOnboardingBillingTest extends MariaDbTestCase
{
    public function test_platform_sets_up_and_bills_an_institution_and_the_owner_works_inside_it(): void
    {
        $this->seedAccessCatalogue();
        $admin = $this->user('p8-platform-admin', true);
        $as = fn () => $this->actingAs($admin);

        $as()->post(route('platform.plans.store'), ['code' => 'starter', 'name' => 'Starter', 'price' => '150000.0000', 'currency_code' => 'tzs',
            'billing_cycle' => 'monthly', 'max_branches' => 2, 'max_users' => 5, 'max_clients' => 100, 'is_active' => 1])->assertSessionHasNoErrors();
        $plan = (int) DB::table('sub_plans')->where('code', 'STARTER')->value('id');

        $as()->post(route('platform.tenants.store'), ['code' => 'ACME', 'slug' => 'acme', 'legal_name' => 'Acme Microfinance Ltd',
            'institution_type' => 'microfinance', 'email' => 'ops@acme.example.test', 'country_code' => 'TZ', 'currency_code' => 'TZS',
            'timezone' => 'Africa/Dar_es_Salaam'])->assertSessionHasNoErrors();
        $tenant = DB::table('tenant_institutions')->where('code', 'ACME')->first();
        $this->assertSame('pending', $tenant->status);
        $this->assertGreaterThan(0, DB::table('sys_roles')->where('tenant_id', $tenant->id)->count(), 'Default roles are provisioned.');

        $as()->post(route('platform.domains.store'), ['tenant_id' => $tenant->id, 'domain' => 'acme.example.test', 'is_primary' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('tenant_domains')->where('tenant_id', $tenant->id)->count());

        // Initial owner: a platform-created user given an owner membership.
        $as()->post(route('platform.users.store'), ['name' => 'Acme Owner', 'email' => 'owner@acme.example.test', 'password' => 'correct-horse-battery-1',
            'password_confirmation' => 'correct-horse-battery-1', 'status' => 'active'])->assertSessionHasNoErrors();
        $owner = \App\Models\User::query()->where('email', 'owner@acme.example.test')->firstOrFail();
        $as()->post(route('platform.users.memberships.store', $owner->id), ['tenant_id' => $tenant->id, 'status' => 'active', 'is_owner' => 1,
            'joined_at' => now()->toDateString()])->assertSessionHasNoErrors();
        $as()->patch(route('platform.tenants.change-status', $tenant->id), ['status' => 'active', 'reason' => 'Onboarding checks complete'])
            ->assertSessionHasNoErrors();
        $this->assertSame('active', DB::table('tenant_institutions')->where('id', $tenant->id)->value('status'));

        // Billing: subscription → invoice → confirmed payment → reversal → void.
        $as()->post(route('platform.subscriptions.store'), ['tenant_id' => $tenant->id, 'plan_id' => $plan, 'status' => 'active',
            'starts_at' => now()->toDateString(), 'billing_currency' => 'TZS', 'agreed_price' => '150000.0000'])->assertSessionHasNoErrors();
        $subscription = (int) DB::table('sub_subscriptions')->where('tenant_id', $tenant->id)->value('id');
        $this->assertSame(0, DB::table('sub_invoices')->where('subscription_id', $subscription)->count(), 'No invoice is generated implicitly.');
        $as()->post(route('platform.invoices.store'), ['subscription_id' => $subscription, 'invoice_number' => 'INV-ACME-0001',
            'period_start' => now()->startOfMonth()->toDateString(), 'period_end' => now()->endOfMonth()->toDateString(),
            'subtotal' => '150000.0000', 'tax' => '27000.0000', 'currency_code' => 'TZS', 'issued_at' => now()->toDateString(),
            'due_at' => now()->addDays(14)->toDateString()])->assertSessionHasNoErrors();
        $invoice = DB::table('sub_invoices')->where('invoice_number', 'INV-ACME-0001')->first();
        $this->assertSame('177000.0000', (string) $invoice->total);
        $as()->post(route('platform.payments.store'), ['invoice_id' => $invoice->id, 'amount' => '177000.0000', 'currency_code' => 'TZS',
            'payment_method' => 'bank_transfer', 'provider_reference' => 'BANK-REF-1', 'paid_at' => now()->toDateTimeString()])->assertSessionHasNoErrors();
        $this->assertSame('paid', DB::table('sub_invoices')->where('id', $invoice->id)->value('status'));
        $payment = (int) DB::table('sub_payments')->where('invoice_id', $invoice->id)->value('id');
        $as()->post(route('platform.payments.reverse', $payment), ['reason' => 'Bank returned the transfer'])->assertSessionHasNoErrors();
        $this->assertNotSame('paid', DB::table('sub_invoices')->where('id', $invoice->id)->value('status'));
        $as()->post(route('platform.invoices.void', $invoice->id))->assertSessionHasNoErrors();
        $this->assertSame('void', DB::table('sub_invoices')->where('id', $invoice->id)->value('status'));
        foreach (['platform.subscriptions.show' => $subscription, 'platform.invoices.show' => $invoice->id, 'platform.payments.show' => $payment,
            'platform.tenants.show' => $tenant->id] as $routeName => $id) {
            $as()->get(route($routeName, $id))->assertOk();
        }

        // The owner works inside the institution: report mode lets a third branch through and the usage screen flags it.
        config(['subscriptions.quota_enforcement' => 'report']);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])->get(route('tenant.dashboard'))->assertOk();
        DB::table('branch_offices')->insert(['tenant_id' => $tenant->id, 'code' => 'ACME-HQ', 'name' => 'Head office', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now()]);
        foreach (['Second branch', 'Third branch'] as $name) {
            $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])->post(route('branches.store'), ['name' => $name])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(3, DB::table('branch_offices')->where('tenant_id', $tenant->id)->count());
        $as()->get(route('platform.usage.index'))->assertOk()->assertSee('Acme Microfinance Ltd');

        // Block mode refuses a fourth branch and keeps the three that exist.
        config(['subscriptions.quota_enforcement' => 'block']);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])->post(route('branches.store'), ['name' => 'Fourth branch'])
            ->assertSessionHasErrors('branches');
        $this->assertSame(3, DB::table('branch_offices')->where('tenant_id', $tenant->id)->count());
    }
}
