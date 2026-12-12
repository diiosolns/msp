<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Decision D-4 (decided): a self-registered institution is created `pending` and cannot be used until platform staff
 * holding platform.tenants.change_status approve it. There is no configuration that bypasses the approval.
 */
final class SelfRegistrationTest extends MariaDbTestCase
{
    private function register(string $email): \Illuminate\Testing\TestResponse
    {
        return $this->post('/register', ['institution_name' => 'Kilimo Credit', 'institution_type' => 'microfinance',
            'name' => 'Neema Owner', 'email' => $email, 'phone' => '+255700000123', 'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd', 'terms' => '1']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        app(TenantRoleProvisioner::class)->syncCatalogue();
    }

    public function test_registration_is_pending_until_platform_approval_and_cannot_be_configured_away(): void
    {
        foreach (['pending', 'active', 'anything'] as $i => $mode) {
            config(['microfinance_access.self_registration' => $mode]);
            $this->register("owner{$i}@kilimo.test")->assertRedirect(route('verification.notice'));
            $user = DB::table('sys_users')->where('email', "owner{$i}@kilimo.test")->first();
            $tenantId = (int) DB::table('tenant_users')->where('user_id', $user->id)->value('tenant_id');
            $tenant = DB::table('tenant_institutions')->where('id', $tenantId)->first();
            $this->assertSame('pending', $tenant->status, "mode {$mode}");
            $this->assertNull($tenant->onboarded_at);
            $this->assertSame('pending_approval', json_decode($tenant->metadata, true)['onboarding_status']);
            $this->assertTrue((bool) DB::table('tenant_users')->where('user_id', $user->id)->value('is_owner'));
            $this->post('/logout');
        }

        // The owner cannot use the institution while it is pending.
        DB::table('sys_users')->where('email', 'owner0@kilimo.test')->update(['email_verified_at' => now()]);
        $owner = \App\Models\User::query()->where('email', 'owner0@kilimo.test')->firstOrFail();
        $tenantId = (int) DB::table('tenant_users')->where('user_id', $owner->id)->value('tenant_id');
        $this->asMember($owner, $tenantId)->get('/dashboard')->assertForbidden()->assertSee('awaiting approval');

        // Platform staff without platform.tenants.change_status cannot approve it; a Platform Administrator can.
        $support = $this->user('reg-support', true, 'Platform Support Agent');
        $this->actingAs($support)->patch(route('platform.tenants.change-status', $tenantId), ['status' => 'active'])->assertForbidden();
        $this->assertSame('pending', DB::table('tenant_institutions')->where('id', $tenantId)->value('status'));
        $admin = $this->user('reg-admin', true, 'Platform Administrator');
        $this->actingAs($admin)->patch(route('platform.tenants.change-status', $tenantId), ['status' => 'active', 'reason' => 'Licence checked.'])
            ->assertSessionHasNoErrors();
        $tenant = DB::table('tenant_institutions')->where('id', $tenantId)->first();
        $meta = json_decode($tenant->metadata, true);
        $this->assertSame(['active', 'completed', $admin->id], [$tenant->status, $meta['onboarding_status'], $meta['approved_by']]);
        $this->assertNotNull($tenant->onboarded_at);
        $this->post('/logout');
        $this->asMember($owner, $tenantId)->get('/dashboard')->assertOk();
    }

    public function test_disabled_registration_is_not_found(): void
    {
        config(['microfinance_access.self_registration' => 'disabled']);
        $this->get('/register')->assertNotFound();
        $this->register('nobody@kilimo.test')->assertNotFound();
        $this->assertSame(0, DB::table('sys_users')->where('email', 'nobody@kilimo.test')->count());
    }
}
