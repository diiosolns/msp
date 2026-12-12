<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Phase 9D: profile photos, institution logos served by the application, one identity in navbar and sidebar,
 * and decision D-39 (the theme panel is restricted to the institution's branding).
 */
final class ProfileBrandingTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    public function test_a_user_uploads_and_removes_a_profile_photo_seen_only_inside_their_institutions(): void
    {
        Storage::fake('local');
        $this->bootPhase5();
        $owner = $this->u['owner'];

        // No photo yet: initials, never the stock picture.
        $page = $this->as('owner')->get(route('profile.edit'))->assertOk()->assertSee('Upload photo');
        $page->assertDontSee('assets/avatars/0001.jpg');

        $this->as('owner')->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->create('notes.txt', 3, 'text/plain')])
            ->assertSessionHasErrorsIn('photo', ['photo']);
        $this->as('owner')->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->image('big.png', 300, 300)->size(3000)])
            ->assertSessionHasErrorsIn('photo', ['photo']);

        $this->as('owner')->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->image('me.png', 200, 200)])->assertSessionHasNoErrors();
        $path = DB::table('sys_users')->where('id', $owner->id)->value('avatar_path');
        $this->assertStringStartsWith('avatars/' . $owner->id . '/', (string) $path);
        Storage::disk('local')->assertExists($path);
        $url = \App\Support\Ui\ViewerIdentity::avatarUrl(DB::table('sys_users')->where('id', $owner->id)->first());
        $this->u['owner'] = $owner->fresh(); // tests reuse the signed-in model; a real request loads it fresh

        // Shown in the navbar, the sidebar and the profile pages.
        $dashboard = $this->as('owner')->get(route('tenant.dashboard'))->assertOk();
        $this->assertGreaterThanOrEqual(2, substr_count($dashboard->getContent(), $url));
        $this->as('owner')->get(route('profile.show'))->assertOk()->assertSee($url, false);

        // Served to the person and colleagues; another institution's user gets 404.
        $this->as('owner')->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->as('cashier')->get($url)->assertOk();
        $this->as('outsider')->get($url)->assertNotFound();
        auth()->guard('web')->forgetUser(); $this->flushSession();
        $this->get($url)->assertRedirect();

        // Replacing deletes the old file; removing clears it.
        $this->as('owner')->post(route('profile.photo.store'), ['photo' => UploadedFile::fake()->image('me2.jpg', 100, 100)])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $second = DB::table('sys_users')->where('id', $owner->id)->value('avatar_path');
        $this->as('owner')->delete(route('profile.photo.destroy'))->assertRedirect(route('profile.edit'));
        $this->assertNull(DB::table('sys_users')->where('id', $owner->id)->value('avatar_path'));
        Storage::disk('local')->assertMissing($second);
    }

    public function test_the_institution_logo_is_served_by_the_application_and_shown_in_the_menu(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->bootPhase5();
        $this->as('owner')->put(route('tenant.settings.profile.update'), ['email' => 'p5@example.test', 'timezone' => 'Africa/Dar_es_Salaam',
            'logo' => UploadedFile::fake()->image('logo.png', 240, 80)])->assertSessionHasNoErrors();
        $tenant = DB::table('tenant_institutions')->where('id', $this->t->id)->first();
        Storage::disk('local')->assertExists($tenant->logo_path);
        $url = \App\Support\Ui\ViewerIdentity::logoUrl($tenant);

        $this->as('owner')->get(route('tenant.settings.profile'))->assertOk()->assertSee($url, false)->assertDontSee('/storage/tenant-logos', false);
        $this->as('cashier')->get(route('tenant.dashboard'))->assertOk()->assertSee($url, false);
        $this->as('cashier')->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->as('outsider')->get($url)->assertNotFound();
        $this->actingAs($this->user('p9d-platform', true))->get($url)->assertOk();

        // A logo uploaded before Phase 9D (public disk) is still served; a new upload replaces and removes it.
        Storage::disk('public')->put('tenant-logos/' . $this->t->id . '/old.png', UploadedFile::fake()->image('old.png', 10, 10)->getContent());
        DB::table('tenant_institutions')->where('id', $this->t->id)->update(['logo_path' => 'tenant-logos/' . $this->t->id . '/old.png']);
        $this->as('cashier')->get(route('media.logo', $this->t->id))->assertOk();
        $this->as('owner')->put(route('tenant.settings.profile.update'), ['email' => 'p5@example.test', 'timezone' => 'Africa/Dar_es_Salaam',
            'logo' => UploadedFile::fake()->image('new.png', 240, 80)])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing('tenant-logos/' . $this->t->id . '/old.png');
    }

    public function test_navbar_and_sidebar_show_the_same_role_for_an_owner_without_a_role_row(): void
    {
        $this->bootPhase5();
        DB::table('sys_user_roles')->where('tenant_id', $this->t->id)->where('user_id', $this->u['owner']->id)->delete();
        $html = $this->as('owner')->get(route('tenant.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('No Role Assigned', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'Institution Owner'));

        // My Profile runs outside the institution middleware but shows the same menu and identity.
        $profile = $this->as('cashier')->get(route('profile.edit'))->assertOk()->getContent();
        $this->assertStringNotContainsString('No modules are available', $profile);
        $this->assertStringContainsString(route('tenant.dashboard'), $profile);
    }

    public function test_d39_branding_is_set_once_for_the_institution_by_an_administrator(): void
    {
        $this->bootPhase5();
        $html = $this->as('cashier')->get(route('tenant.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Institution branding', $html);
        $this->assertStringContainsString('set by its administrator', $html);
        $this->assertStringNotContainsString('name="navbar-position"', $html, 'Layout options are no longer offered.');
        $this->assertStringNotContainsString('tabler-theme.min.js', $html);
        $this->assertStringNotContainsString('data-bs-theme-primary', $html);

        $this->as('cashier')->put(route('tenant.settings.branding.update'), ['primary' => 'green', 'font' => 'serif', 'base' => 'slate', 'radius' => '0'])
            ->assertForbidden();
        $this->as('owner')->put(route('tenant.settings.branding.update'), ['primary' => 'hotpink', 'font' => 'comic', 'base' => 'slate', 'radius' => '9'])
            ->assertSessionHasErrors(['primary', 'font', 'radius']);
        $this->as('owner')->put(route('tenant.settings.branding.update'), ['primary' => 'green', 'font' => 'serif', 'base' => 'slate', 'radius' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertSame('tenant.branding.updated', DB::table('audit_logs')->where('tenant_id', $this->t->id)->latest('id')->value('action'));

        // Everyone in the institution sees it; another institution and the platform keep the standard look.
        $html = $this->as('cashier')->get(route('tenant.dashboard'))->assertOk()->getContent();
        foreach (['data-bs-theme-primary="green"', 'data-bs-theme-font="serif"', 'data-bs-theme-base="slate"', 'data-bs-theme-radius="0"'] as $attr) {
            $this->assertStringContainsString($attr, $html);
        }
        $this->assertStringNotContainsString('data-bs-theme-primary', $this->as('outsider')->get(route('tenant.dashboard'))->getContent());
        $platform = $this->actingAs($this->user('p9d-admin', true))->get(route('platform.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-bs-theme-primary', $platform);
        $this->assertStringNotContainsString('aria-label="Institution branding"', $platform);

        // The owner's panel offers the save button with the saved values checked.
        $owner = $this->as('owner')->get(route('tenant.dashboard'))->getContent();
        $this->assertStringContainsString('Save for the institution', $owner);
        $this->assertMatchesRegularExpression('/name="primary" value="green"[^>]*checked/', $owner);

        // Pages outside the institution middleware (help centre) render the panel too, without a tenant context.
        $this->as('owner')->get('/help/docs/getting-started')->assertOk()->assertSee('Save for the institution')->assertSee('data-bs-theme-primary="green"', false);
        $this->as('cashier')->get('/help/docs/getting-started')->assertOk()->assertSee('set by its administrator');
    }
}
