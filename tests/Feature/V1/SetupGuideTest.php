<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Setup\InstitutionSetupGuide;
use App\Services\Setup\PlatformSetupGuide;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9C: the institution setup guide (institution owner and platform views) and the platform setup guide,
 * with progress worked out from records.
 */
final class SetupGuideTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    public function test_the_institution_guide_ticks_steps_from_records_and_shows_progress(): void
    {
        $this->seedAccessCatalogue();
        $t = $this->tenant('SG');
        $guide = app(InstitutionSetupGuide::class);
        $before = $guide->for($t->id);
        $steps = collect($before['steps'])->keyBy('key');
        $this->assertTrue($steps['branches']['done'], 'The head office branch exists.');
        $this->assertTrue($steps['activation']['done']);
        $this->assertFalse($steps['loan_products']['done']);
        $this->assertFalse($steps['subscription']['done']);
        $this->assertSame((int) floor(100 * $before['completed'] / $before['total']), $before['percentage']);
        $this->assertLessThan(100, $before['percentage']);

        DB::table('loan_products')->insert(['tenant_id' => $t->id, 'code' => 'SG-LP', 'name' => 'Group loan', 'currency_code' => 'TZS',
            'min_principal' => '1000.0000', 'max_principal' => '100000.0000', 'term_unit' => 'months', 'interest_method' => 'flat',
            'annual_interest_rate' => '0.24000000', 'repayment_frequency' => 'monthly', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $after = $guide->for($t->id);
        $this->assertTrue(collect($after['steps'])->firstWhere('key', 'loan_products')['done']);
        $this->assertSame($before['completed'] + 1, $after['completed']);

        // The owner sees the guide with ticks, the percentage and links; the dashboard points to it while incomplete.
        $page = $this->asMember($t->owner, $t->id)->get(route('tenant.setup.index'))->assertOk();
        $page->assertSee($after['percentage'] . '%')->assertSee('Completed')->assertSee('data-setup-step="loan_products" data-done="1"', false)
            ->assertSee('data-setup-step="kyc" data-done="0"', false)->assertSee(route('tenant.kyc-requirements.index'), false)
            ->assertSee('Done by the platform');
        $this->asMember($t->owner, $t->id)->get(route('tenant.dashboard'))->assertOk()->assertSee('Open setup guide');
    }

    public function test_staff_without_settings_access_cannot_open_the_guide(): void
    {
        $this->bootPhase5();
        $this->as('cashier')->get(route('tenant.setup.index'))->assertForbidden();
        $this->as('cashier')->get(route('tenant.dashboard'))->assertDontSee('Open setup guide');
        $this->as('owner')->get(route('tenant.setup.index'))->assertOk();
    }

    public function test_the_platform_guide_and_each_institution_guide_for_platform_staff(): void
    {
        $this->seedAccessCatalogue();
        $t = $this->tenant('SGP');
        $super = $this->user('sg-super', true);
        $this->assertFalse(collect(app(PlatformSetupGuide::class)->steps()['steps'])->firstWhere('key', 'plans')['done']);
        DB::table('sub_plans')->insert(['code' => 'BASIC', 'name' => 'Basic', 'price' => '0.0000', 'currency_code' => 'TZS', 'billing_cycle' => 'monthly',
            'max_branches' => 0, 'max_users' => 0, 'max_clients' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $guide = app(PlatformSetupGuide::class)->steps();
        $steps = collect($guide['steps'])->keyBy('key');
        $this->assertTrue($steps['owner']['done']);
        $this->assertFalse($steps['owner_security']['done'], 'Two-factor is not on yet.');
        $this->assertTrue($steps['plans']['done']);
        $this->assertTrue($steps['first_institution']['done']);

        $this->actingAs($super)->get(route('platform.setup.index'))->assertOk()->assertSee('Platform setup')->assertSee($guide['percentage'] . '%')
            ->assertSee('Institution SGP')->assertSee(route('platform.tenants.setup', $t->id), false);
        $this->actingAs($super)->get(route('platform.tenants.setup', $t->id))->assertOk()->assertSee('Institution setup: Institution SGP')
            ->assertSee(route('platform.tenants.accounting.index', $t->id), false);
        $this->actingAs($super)->get(route('platform.tenants.show', $t->id))->assertOk()->assertSee('Open institution setup guide');
        $this->actingAs($super)->get(route('platform.onboarding.index', ['status' => 'active']))->assertOk()->assertSee(route('platform.tenants.setup', $t->id), false);
        $this->actingAs($super)->get(route('platform.tenants.setup', 999999))->assertNotFound();

        // Codes per route (D-5): support staff may view institutions but not the platform settings guide.
        $support = $this->user('sg-support', true, 'Platform Support Agent');
        $this->actingAs($support)->get(route('platform.tenants.setup', $t->id))->assertOk();
        $this->actingAs($support)->get(route('platform.setup.index'))->assertForbidden();
        // An institution owner is not platform staff.
        $this->actingAs($t->owner)->get(route('platform.tenants.setup', $t->id))->assertForbidden();
    }
}
