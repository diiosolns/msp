<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** V1-D10: time-based one-time passwords for sign-in (enrol, confirm, challenge, replay, recovery, off). */
final class TwoFactorAuthenticationTest extends MariaDbTestCase
{
    private const PASSWORD = 'Correct-horse-42';

    private function newUser(): User
    {
        return User::query()->create([
            'uuid' => (string) Str::uuid(), 'name' => 'Two Factor', 'email' => 'tf-'.Str::lower(Str::random(6)).'@example.test',
            'password' => self::PASSWORD, 'status' => 'active', 'is_platform_admin' => true,
        ]);
    }

    private function service(): TwoFactorService
    {
        return app(TwoFactorService::class);
    }

    private function codeIn(User $user, int $steps = 0): string
    {
        return $this->service()->codeAt($this->service()->secretFor($user->fresh()), intdiv(time(), 30) + $steps);
    }

    public function test_codes_match_the_rfc_6238_reference_values(): void
    {
        // RFC 6238 appendix B, SHA-1 secret "12345678901234567890"; the RFC prints 8 digits, authenticators show 6.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', $this->service()->codeAt($secret, intdiv(59, 30)));
        $this->assertSame('081804', $this->service()->codeAt($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', $this->service()->codeAt($secret, intdiv(1234567890, 30)));
    }

    public function test_enrolment_needs_a_recent_password_and_a_matching_code(): void
    {
        $user = $this->newUser();

        // Without a recent password confirmation the request goes to the confirm-password screen.
        $this->actingAs($user)->post(route('profile.two-factor.store'))->assertRedirect(route('password.confirm'));
        $this->assertNull($user->fresh()->two_factor_secret);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.two-factor.store'))->assertRedirect(route('profile.two-factor'));
        $secret = $this->service()->secretFor($user->fresh());
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertNotSame($secret, DB::table('sys_users')->where('id', $user->id)->value('two_factor_secret'), 'stored encrypted');
        $this->actingAs($user)->get(route('profile.two-factor'))->assertOk()->assertSee(trim(chunk_split($secret, 4, ' ')));

        // Not yet required at sign-in; a wrong code does not turn it on.
        $this->assertFalse($this->service()->enabled($user->fresh()));
        $this->actingAs($user)->post(route('profile.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        $page = $this->actingAs($user)->followingRedirects()->post(route('profile.two-factor.confirm'), ['code' => $this->codeIn($user)]);
        $page->assertOk()->assertSee('Recovery codes (shown once)');
        $this->assertTrue($this->service()->enabled($user->fresh()));
        $this->assertSame(8, $this->service()->remainingRecoveryCodes($user->fresh()));
        $this->assertSame(1, preg_match_all('/Recovery codes \(shown once\)/', $page->getContent()));
        $this->actingAs($user)->get(route('profile.two-factor'))->assertOk()->assertDontSee('Recovery codes (shown once)');
    }

    public function test_sign_in_asks_for_a_code_and_each_code_works_once(): void
    {
        $user = $this->newUser();
        $this->service()->begin($user);
        $codes = $this->service()->confirm($user->fresh(), $this->codeIn($user));
        $this->assertCount(8, $codes);

        // Password alone: not signed in, sent to the code step.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Authentication code');

        // The code already used to confirm cannot be replayed.
        $this->post(route('two-factor.challenge.store'), ['code' => $this->codeIn($user)])->assertSessionHasErrors('code');
        $this->assertGuest();

        // A newer code (next step, within the drift window) signs in.
        $this->post(route('two-factor.challenge.store'), ['code' => $this->codeIn($user, 1)])->assertRedirect(route('platform.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->post(route('logout'));

        // A recovery code works once.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.challenge.store'), ['recovery_code' => strtolower($codes[0])])->assertRedirect(route('platform.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.challenge.store'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
        $this->assertSame(7, $this->service()->remainingRecoveryCodes($user->fresh()));
    }

    public function test_the_code_step_expires_refuses_guessing_and_suspended_users(): void
    {
        $user = $this->newUser();
        $this->service()->begin($user);
        $this->service()->confirm($user->fresh(), $this->codeIn($user));

        // No password step: nothing to complete.
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->post(route('two-factor.challenge.store'), ['code' => $this->codeIn($user, 1)])->assertRedirect(route('login'));
        $this->assertGuest();

        // Expired password step.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        $this->withSession(['login.two_factor' => ['id' => $user->id, 'remember' => false, 'expires' => time() - 1]])
            ->post(route('two-factor.challenge.store'), ['code' => $this->codeIn($user, 1)])->assertRedirect(route('login'));
        $this->assertGuest();

        // Five wrong codes lock the step even for the right one.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.challenge.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.challenge.store'), ['code' => $this->codeIn($user, 1)])->assertSessionHasErrors('code');
        $this->assertGuest();
        \Illuminate\Support\Facades\RateLimiter::clear('two-factor:'.$user->id);

        // Suspended between the two steps.
        DB::table('sys_users')->where('id', $user->id)->update(['status' => 'suspended']);
        $this->post(route('two-factor.challenge.store'), ['code' => $this->codeIn($user, 1)])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_turning_it_off_needs_a_recent_password_and_a_code(): void
    {
        $user = $this->newUser();
        $this->service()->begin($user);
        $this->service()->confirm($user->fresh(), $this->codeIn($user));
        $confirmed = ['auth.password_confirmed_at' => time()];

        $this->actingAs($user->fresh())->delete(route('profile.two-factor.destroy'), ['code' => $this->codeIn($user, 1)])
            ->assertRedirect(route('password.confirm'));
        $this->actingAs($user->fresh())->withSession($confirmed)->delete(route('profile.two-factor.destroy'), ['code' => '123456'])
            ->assertSessionHasErrors('code');
        $this->assertTrue($this->service()->enabled($user->fresh()));

        $this->actingAs($user->fresh())->withSession($confirmed)->delete(route('profile.two-factor.destroy'), ['code' => $this->codeIn($user, 1)])
            ->assertRedirect(route('profile.two-factor'));
        $fresh = $user->fresh();
        $this->assertFalse($this->service()->enabled($fresh));
        $this->assertNull($fresh->two_factor_secret);

        // Password alone signs in again.
        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('platform.dashboard'));
        $this->assertAuthenticatedAs($user);
    }
}
