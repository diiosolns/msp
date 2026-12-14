<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9G: one domain may be assigned to several institutions. On a shared domain each signed-in user reaches the
 * institution they are an active member of; a member of several chooses; anyone else is refused.
 */
final class SharedTenantDomainTest extends MariaDbTestCase
{
    private const HOST = 'shared.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantRoleProvisioner::class)->syncCatalogue();
    }

    private function share(object ...$tenants): void
    {
        foreach ($tenants as $tenant) {
            DB::table('tenant_domains')->insert(['tenant_id' => $tenant->id, 'domain' => self::HOST, 'is_primary' => true,
                'verified_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_platform_admin_can_assign_the_same_domain_to_several_institutions(): void
    {
        $a = $this->tenant('SDA');
        $b = $this->tenant('SDB');
        $admin = $this->user('9g-admin', true);

        $this->actingAs($admin)->post(route('platform.domains.store'), ['tenant_id' => $a->id, 'domain' => self::HOST, 'is_primary' => 1])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('platform.domains.store'), ['tenant_id' => $b->id, 'domain' => 'SHARED.example.test.', 'is_primary' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('tenant_domains')->where('domain', self::HOST)->count());

        // The same institution still cannot list a domain twice.
        $this->actingAs($admin)->post(route('platform.domains.store'), ['tenant_id' => $a->id, 'domain' => self::HOST])
            ->assertSessionHasErrors(['domain' => 'This institution already has this domain.']);
        $this->assertSame(2, DB::table('tenant_domains')->where('domain', self::HOST)->count());

        $this->actingAs($admin)->get(route('platform.domains.index'))->assertOk()->assertSee('Shared · 2');
        $first = (int) DB::table('tenant_domains')->where('tenant_id', $a->id)->value('id');
        $this->actingAs($admin)->get(route('platform.domains.show', $first))->assertOk()
            ->assertSee('Shared domain')->assertSee('Institution SDB');
    }

    public function test_each_owner_reaches_their_own_institution_on_a_shared_domain(): void
    {
        $a = $this->tenant('SDC');
        $b = $this->tenant('SDD');
        $this->share($a, $b);

        $this->actingAs($a->owner)->get('http://' . self::HOST . '/dashboard')->assertOk()
            ->assertSee('Institution SDC')->assertDontSee('Institution SDD');
        auth()->logout();
        $this->actingAs($b->owner)->get('http://' . self::HOST . '/dashboard')->assertOk()
            ->assertSee('Institution SDD')->assertDontSee('Institution SDC');
    }

    public function test_outsider_on_a_shared_domain_is_refused_with_a_clear_message(): void
    {
        $a = $this->tenant('SDE');
        $b = $this->tenant('SDF');
        $outside = $this->tenant('SDG');
        $this->share($a, $b);

        $this->actingAs($outside->owner)->get('http://' . self::HOST . '/dashboard')->assertForbidden()
            ->assertSee('is shared by several institutions', false);
    }

    public function test_member_of_several_sharing_institutions_chooses_and_only_sees_this_domains_institutions(): void
    {
        $a = $this->tenant('SDH');
        $b = $this->tenant('SDI');
        $elsewhere = $this->tenant('SDJ');
        $this->share($a, $b);
        foreach ([$b, $elsewhere] as $t) {
            DB::table('tenant_users')->insert(['tenant_id' => $t->id, 'user_id' => $a->owner->id, 'is_owner' => true,
                'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
        $url = 'http://' . self::HOST;

        $this->actingAs($a->owner)->get($url . '/dashboard')->assertRedirect(route('tenant.select'));
        $this->actingAs($a->owner)->get($url . '/institutions/select')->assertOk()
            ->assertSee('Institution SDH')->assertSee('Institution SDI')->assertDontSee('Institution SDJ');

        // An institution that does not use this domain cannot be selected here.
        $this->actingAs($a->owner)->post($url . '/institutions/select', ['tenant_id' => $elsewhere->id])
            ->assertSessionHasErrors('tenant_id');

        $this->actingAs($a->owner)->post($url . '/institutions/select', ['tenant_id' => $b->id])
            ->assertRedirect(route('tenant.dashboard'));
        $this->actingAs($a->owner)->get($url . '/dashboard')->assertOk()->assertSee('Institution SDI');
    }

    public function test_a_single_institution_domain_keeps_its_previous_behaviour(): void
    {
        $a = $this->tenant('SDK');
        $b = $this->tenant('SDL');
        $this->share($a);

        $this->actingAs($a->owner)->get('http://' . self::HOST . '/dashboard')->assertOk()->assertSee('Institution SDK');
        auth()->logout();
        $this->actingAs($b->owner)->get('http://' . self::HOST . '/dashboard')->assertForbidden()
            ->assertSee('is the custom domain of Institution SDK', false);
    }

    public function test_migration_replaces_the_platform_wide_unique_key_and_is_resumable(): void
    {
        $indexes = fn () => collect(\Illuminate\Support\Facades\Schema::getIndexes('tenant_domains'))->pluck('name')->all();
        $this->assertNotContains('tenant_domains_domain_unique', $indexes());
        $this->assertContains('tenant_domains_tenant_id_domain_unique', $indexes());

        $migration = require database_path('migrations/2026_12_23_000001_v1_shared_tenant_domains.php');
        $migration->down();
        $this->assertContains('tenant_domains_domain_unique', $indexes());
        $migration->up();
        $migration->up(); // idempotent
        $this->assertNotContains('tenant_domains_domain_unique', $indexes());

        // Rolling back is refused once a domain is actually shared.
        $this->share($this->tenant('SDM'), $this->tenant('SDN'));
        $this->assertThrows(fn () => $migration->down(), \RuntimeException::class, 'shared by several institutions');
    }
}
