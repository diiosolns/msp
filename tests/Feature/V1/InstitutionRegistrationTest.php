<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Access\TenantRoleProvisioner;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Phase 9E: institution register / edit forms (platform) and self-registration choose type, country, currency and
 * timezone from lists, and every new institution is created with its owner account.
 */
final class InstitutionRegistrationTest extends MariaDbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        app(TenantRoleProvisioner::class)->syncCatalogue();
    }

    private function payload(array $override = []): array
    {
        return $override + ['code' => 'KIL', 'slug' => 'kilimo', 'legal_name' => 'Kilimo Microfinance Ltd',
            'institution_type' => 'sacco', 'email' => 'info@kilimo.example.test', 'country_code' => 'KE', 'currency_code' => 'KES',
            'timezone' => 'Africa/Nairobi', 'owner_name' => 'Amina Juma', 'owner_email' => 'Amina@Kilimo.example.test',
            'owner_phone' => '+254700000001'];
    }

    public function test_register_form_offers_select_lists_and_owner_fields(): void
    {
        $admin = $this->user('9e-admin', true);
        $html = $this->actingAs($admin)->get(route('platform.tenants.create'))->assertOk()
            ->assertSee('<select', false)
            ->assertSeeInOrder(['Microfinance Institution', 'SACCO', 'Lending Company', 'Other Financial Institution'])
            ->assertSee('TZ — Tanzania', false)->assertSee('TZS — Tanzanian Shilling', false)->assertSee('Africa/Dar es Salaam (UTC+03:00)', false)
            ->assertSee('Institution Owner')->assertSee('name="owner_email"', false)
            ->getContent();
        foreach (['institution_type', 'country_code', 'currency_code', 'timezone'] as $field) {
            $this->assertMatchesRegularExpression('/<select[^>]*name="' . $field . '"/s', $html, "{$field} is a select");
            $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="' . $field . '"/s', $html, "{$field} is not a text box");
        }
        $this->assertMatchesRegularExpression('/<option value="TZ"\s+selected/', $html, 'Tanzania is preselected');
    }

    public function test_platform_registration_creates_the_owner_account_with_owner_role_and_set_password_link(): void
    {
        $admin = $this->user('9e-admin', true);
        $response = $this->actingAs($admin)->post(route('platform.tenants.store'), $this->payload())->assertSessionHasNoErrors();

        $tenant = DB::table('tenant_institutions')->where('code', 'KIL')->first();
        $response->assertRedirect(route('platform.tenants.show', $tenant->id));
        $this->assertSame(['sacco', 'KE', 'KES', 'Africa/Nairobi', 'pending'],
            [$tenant->institution_type, $tenant->country_code, $tenant->currency_code, $tenant->timezone, $tenant->status]);

        $owner = DB::table('sys_users')->where('email', 'amina@kilimo.example.test')->first();
        $this->assertNotNull($owner, 'Owner account is created with the institution.');
        $this->assertSame(['Amina Juma', '+254700000001', 'active', 0], [$owner->name, $owner->phone, $owner->status, (int) $owner->is_platform_admin]);
        $membership = DB::table('tenant_users')->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->first();
        $this->assertTrue((bool) $membership->is_owner);
        $this->assertSame('active', $membership->status);
        $roleId = DB::table('sys_roles')->where('tenant_id', $tenant->id)->where('name', 'Institution Owner')->value('id');
        $this->assertTrue(DB::table('sys_user_roles')->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->where('role_id', $roleId)->exists());

        Notification::assertSentTo(\App\Models\User::query()->findOrFail($owner->id), ResetPassword::class);
        $response->assertSessionHas('success', fn ($m) => str_contains($m, 'amina@kilimo.example.test') && str_contains($m, 'set the password'));

        // The show page labels the type; the edit page shows the owner read-only and keeps the selects.
        $this->actingAs($admin)->get(route('platform.tenants.show', $tenant->id))->assertOk()->assertSee('SACCO');
        $this->actingAs($admin)->get(route('platform.tenants.edit', $tenant->id))->assertOk()
            ->assertSee('Amina Juma')->assertSee('amina@kilimo.example.test')->assertDontSee('name="owner_email"', false)
            ->assertSee('<option value="KE" selected', false);
    }

    public function test_register_rejects_values_outside_the_lists_and_creates_nothing(): void
    {
        $admin = $this->user('9e-admin', true);
        $this->actingAs($admin)->post(route('platform.tenants.store'), $this->payload([
            'institution_type' => 'bank', 'country_code' => 'XX', 'currency_code' => 'ABC', 'timezone' => 'Mars/Base',
            'owner_name' => '', 'owner_email' => 'not-an-email',
        ]))->assertSessionHasErrors(['institution_type', 'country_code', 'currency_code', 'timezone', 'owner_name', 'owner_email']);
        $this->assertFalse(DB::table('tenant_institutions')->where('code', 'KIL')->exists());
        $this->assertFalse(DB::table('sys_users')->where('email', 'not-an-email')->exists());
    }

    public function test_existing_institution_user_is_made_owner_and_platform_accounts_are_refused(): void
    {
        $admin = $this->user('9e-admin', true);
        $existing = $this->user('9e-existing');
        $this->actingAs($admin)->post(route('platform.tenants.store'), $this->payload(['owner_email' => $existing->email]))
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'existing account was made owner'));
        $tenantId = (int) DB::table('tenant_institutions')->where('code', 'KIL')->value('id');
        $this->assertTrue((bool) DB::table('tenant_users')->where('tenant_id', $tenantId)->where('user_id', $existing->id)->value('is_owner'));
        $this->assertSame(1, DB::table('sys_users')->where('email', $existing->email)->count());
        Notification::assertNothingSentTo($existing);

        // A platform account cannot be made owner; the whole registration rolls back.
        $this->actingAs($admin)->post(route('platform.tenants.store'), $this->payload(['code' => 'KIL2', 'slug' => 'kilimo-2', 'owner_email' => $admin->email]))
            ->assertSessionHasErrors('owner_email');
        $this->assertFalse(DB::table('tenant_institutions')->where('code', 'KIL2')->exists());
    }

    public function test_edit_uses_the_lists_but_keeps_an_older_free_text_value(): void
    {
        $admin = $this->user('9e-admin', true);
        $tenant = $this->tenant('OLD');
        DB::table('tenant_institutions')->where('id', $tenant->id)->update(['institution_type' => 'Community Bank']);
        $base = ['code' => 'OLD', 'slug' => 'old', 'legal_name' => 'Institution OLD', 'email' => 'old@example.test',
            'country_code' => 'TZ', 'currency_code' => 'TZS', 'timezone' => 'Africa/Dar_es_Salaam'];

        $this->actingAs($admin)->get(route('platform.tenants.edit', $tenant->id))->assertOk()
            ->assertSee('Community Bank (current)')->assertSee('<option value="Community Bank" selected', false);
        // Saving without touching the type keeps it; another free-text value is refused; a listed value is accepted.
        $this->actingAs($admin)->put(route('platform.tenants.update', $tenant->id), $base + ['institution_type' => 'Community Bank'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('platform.tenants.update', $tenant->id), $base + ['institution_type' => 'Pawn Shop'])
            ->assertSessionHasErrors('institution_type');
        $this->actingAs($admin)->put(route('platform.tenants.update', $tenant->id), ['institution_type' => 'lending', 'currency_code' => 'USD'] + $base)
            ->assertSessionHasNoErrors();
        $row = DB::table('tenant_institutions')->where('id', $tenant->id)->first();
        $this->assertSame(['lending', 'USD'], [$row->institution_type, $row->currency_code]);
        $this->assertSame(1, DB::table('tenant_users')->where('tenant_id', $tenant->id)->where('is_owner', true)->count(), 'Edit does not add owners.');
    }

    public function test_self_registration_uses_the_same_lists_and_creates_the_owner(): void
    {
        $this->get('/register')->assertOk()
            ->assertSee('name="country_code"', false)->assertSee('name="currency_code"', false)->assertSee('name="timezone"', false)
            ->assertSeeInOrder(['Microfinance Institution', 'SACCO', 'Lending Company', 'Other Financial Institution']);

        $this->post('/register', ['institution_name' => 'Pwani Lenders', 'institution_type' => 'lending', 'country_code' => 'UG',
            'currency_code' => 'UGX', 'timezone' => 'Africa/Kampala', 'name' => 'Baraka Owner', 'email' => 'baraka@pwani.test',
            'phone' => '+256700000001', 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd', 'terms' => '1'])
            ->assertRedirect(route('verification.notice'));
        $user = DB::table('sys_users')->where('email', 'baraka@pwani.test')->first();
        $membership = DB::table('tenant_users')->where('user_id', $user->id)->first();
        $this->assertTrue((bool) $membership->is_owner);
        $tenant = DB::table('tenant_institutions')->where('id', $membership->tenant_id)->first();
        $this->assertSame(['lending', 'UG', 'UGX', 'Africa/Kampala'], [$tenant->institution_type, $tenant->country_code, $tenant->currency_code, $tenant->timezone]);
        $roleId = DB::table('sys_roles')->where('tenant_id', $tenant->id)->where('name', 'Institution Owner')->value('id');
        $this->assertTrue(DB::table('sys_user_roles')->where('user_id', $user->id)->where('role_id', $roleId)->exists());
        $this->post('/logout');

        $this->post('/register', ['institution_name' => 'Bad Lists', 'institution_type' => 'bank', 'country_code' => 'XX',
            'currency_code' => 'XYZ', 'timezone' => 'Mars/Base', 'name' => 'Bad Owner', 'email' => 'bad@lists.test',
            'phone' => '+255700000009', 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd', 'terms' => '1'])
            ->assertSessionHasErrors(['institution_type', 'country_code', 'currency_code', 'timezone']);
        $this->assertFalse(DB::table('sys_users')->where('email', 'bad@lists.test')->exists());
    }
}
