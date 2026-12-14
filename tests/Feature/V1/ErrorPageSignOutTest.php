<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Support\Facades\DB;

/**
 * A signed-in user who reaches an error page (403 and the like) can always sign out and sign in as someone else.
 * Before this, the error pages and the home page only offered "Dashboard", and /login sent a signed-in user back to
 * the dashboard that had refused them, so the browser stayed stuck on the error until its data was cleared.
 */
final class ErrorPageSignOutTest extends MariaDbTestCase
{
    private const PASSWORD = 'not-a-real-password';

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantRoleProvisioner::class)->syncCatalogue();
    }

    public function test_a_403_page_offers_sign_out_to_a_signed_in_user(): void
    {
        $tenant = $this->tenant('EPA');
        DB::table('tenant_institutions')->where('id', $tenant->id)->update(['status' => 'suspended']);

        $this->actingAs($tenant->owner)->get('/dashboard')->assertForbidden()
            ->assertSee('Your institution is not currently active.')
            ->assertSee('action="' . route('logout') . '"', false)
            ->assertSee('Sign out')
            ->assertSee('Signed in as')
            ->assertSee($tenant->owner->email);
    }

    public function test_after_a_403_the_user_signs_out_and_another_user_reaches_their_own_dashboard(): void
    {
        $refused = $this->tenant('EPB');
        DB::table('tenant_institutions')->where('id', $refused->id)->update(['status' => 'suspended']);
        $other = $this->tenant('EPC');

        $this->post(route('login.store'), ['email' => $refused->owner->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('tenant.dashboard'));
        $this->get('/dashboard')->assertForbidden()->assertSee('Sign out');

        // While signed in, /login goes back to the dashboard; that is why the error page needs its own sign-out.
        $this->get(route('login'))->assertRedirect(route('tenant.dashboard'));

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk();

        $this->post(route('login.store'), ['email' => $other->owner->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('tenant.dashboard'));
        $this->assertAuthenticatedAs($other->owner);
        $this->get('/dashboard')->assertOk()->assertSee('Institution EPC');
    }

    public function test_signing_in_drops_an_institution_selected_earlier_in_the_same_browser(): void
    {
        $earlier = $this->tenant('EPD');
        $mine = $this->tenant('EPE');

        $this->withSession(['active_tenant_id' => $earlier->id])
            ->post(route('login.store'), ['email' => $mine->owner->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('tenant.dashboard'))
            ->assertSessionMissing('active_tenant_id');
        $this->get('/dashboard')->assertOk()->assertSee('Institution EPE')->assertDontSee('Institution EPD');
    }

    public function test_the_home_page_offers_sign_out_next_to_the_dashboard_button(): void
    {
        $tenant = $this->tenant('EPF');

        $this->actingAs($tenant->owner)->get(route('marketing.home'))->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('data-msp-marketing-logout', false)
            ->assertSee('action="' . route('logout') . '"', false);

        auth()->logout();
        $this->get(route('marketing.home'))->assertOk()
            ->assertSee('Sign in')
            ->assertDontSee('data-msp-marketing-logout', false);
    }

    public function test_a_guest_on_an_error_page_is_offered_the_sign_in_page_only(): void
    {
        $this->get('/no-such-page-' . uniqid())->assertNotFound()
            ->assertSee('Return to Login')
            ->assertDontSee('data-msp-error-logout', false);
    }

    public function test_a_signed_in_platform_administrator_opening_login_goes_to_the_platform_dashboard(): void
    {
        $admin = $this->user('ep-admin', true);

        $this->actingAs($admin)->get(route('login'))->assertRedirect(route('platform.dashboard'));
        $this->actingAs($admin)->get(route('register'))->assertRedirect(route('platform.dashboard'));
    }
}
