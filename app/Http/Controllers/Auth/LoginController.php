<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Session-based login for the Microfinance Management System.
 *
 * Routes:
 * GET  /login  -> create  (guest)
 * POST /login  -> store   (guest)
 * POST /logout -> destroy (auth)
 * GET  /two-factor -> twoFactorCreate (guest, only with a pending sign-in)
 * POST /two-factor -> twoFactorStore  (guest)
 *
 * Tenant membership/authorization must also be enforced by tenant middleware
 * and policies. Authentication by itself does not grant tenant access.
 */
class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 60;
    private const TWO_FACTOR_SECONDS = 300;
    private const PENDING = 'login.two_factor';

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $email = Str::lower(trim($validated['email']));
        $key = $this->throttleKey($email, $request);
        $this->ensureNotRateLimited($key);

        if (! Auth::attempt(['email' => $email, 'password' => $validated['password']], $request->boolean('remember'))) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);
            Log::notice('Authentication failed', ['ip' => $request->ip(), 'email_hash' => hash('sha256', $email)]);
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $user = Auth::user();

        if (! $this->accountIsActive($user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);
            throw ValidationException::withMessages(['email' => 'This account is inactive. Please contact your administrator.']);
        }

        RateLimiter::clear($key);

        // V1-D10: with two-factor sign-in on, the password alone does not sign in. The session only remembers who
        // passed the password step, for five minutes, until a current code or a recovery code is entered.
        if ($user instanceof User && app(TwoFactorService::class)->enabled($user)) {
            $remember = $request->boolean('remember');
            Auth::guard()->logoutCurrentDevice();
            $request->session()->regenerate();
            $request->session()->put(self::PENDING, ['id' => $user->id, 'remember' => $remember, 'expires' => time() + self::TWO_FACTOR_SECONDS]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        $this->forgetPreviousSelection($request);
        $this->recordSuccessfulLogin($user, $request);

        Log::info('Authentication succeeded', ['user_id' => $user->getAuthIdentifier(), 'ip' => $request->ip()]);

        // Intended destinations remain subject to auth, tenant and policy checks.
        return redirect()->intended($this->dashboardUrl($user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $userId = Auth::id();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Log::info('User logged out', ['user_id' => $userId, 'ip' => $request->ip()]);

        return redirect()->route('login')->with('status', 'You have been signed out.');
    }

    public function twoFactorCreate(Request $request): View|RedirectResponse
    {
        if (! $this->pendingTwoFactor($request)) {
            return redirect()->route('login')->withErrors(['email' => 'Sign in with your email and password first.']);
        }

        return view('auth.two-factor');
    }

    public function twoFactorStore(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $pending = $this->pendingTwoFactor($request);
        if (! $pending) {
            return redirect()->route('login')->withErrors(['email' => 'The sign-in took too long. Enter your email and password again.']);
        }
        $request->validate(['code' => ['nullable', 'string', 'max:10'], 'recovery_code' => ['nullable', 'string', 'max:20']]);

        $key = 'two-factor:'.$pending['id'];
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        $user = User::query()->find($pending['id']);
        $ok = $user && ($user->status ?? null) === 'active' && (
            filled($request->input('code')) ? $twoFactor->consumeCode($user, (string) $request->input('code'))
                : (filled($request->input('recovery_code')) && $twoFactor->consumeRecoveryCode($user, (string) $request->input('recovery_code'))));
        if (! $ok) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);
            Log::notice('Two-factor sign-in failed', ['user_id' => $pending['id'], 'ip' => $request->ip()]);
            throw ValidationException::withMessages([filled($request->input('recovery_code')) && ! filled($request->input('code')) ? 'recovery_code' : 'code'
                => 'That code is not valid. Use the newest code from your authenticator app, or an unused recovery code.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget(self::PENDING);
        Auth::login($user, (bool) $pending['remember']);
        $request->session()->regenerate();
        $this->forgetPreviousSelection($request);
        $this->recordSuccessfulLogin($user, $request);
        Log::info('Authentication succeeded', ['user_id' => $user->id, 'ip' => $request->ip(), 'two_factor' => true]);

        return redirect()->intended($this->dashboardUrl($user));
    }

    /** @return array{id:int,remember:bool,expires:int}|null */
    private function pendingTwoFactor(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || ($pending['expires'] ?? 0) < time()) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        return $pending;
    }

    /**
     * A new sign-in starts from the new user's own institution. An institution chosen earlier in the same browser
     * (by another account, or on an earlier visit) is dropped, so the user is not sent back to a page that refused
     * the previous account.
     */
    private function forgetPreviousSelection(Request $request): void
    {
        $request->session()->forget('active_tenant_id');
    }

    private function throttleKey(string $email, Request $request): string
    {
        return 'login:'.hash('sha256', $email.'|'.$request->ip());
    }

    private function ensureNotRateLimited(string $key): void
    {
        if (! RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return;
        }

        $seconds = RateLimiter::availableIn($key);
        throw ValidationException::withMessages([
            'email' => "Too many login attempts. Try again in {$seconds} seconds.",
        ]);
    }

    private function accountIsActive(Authenticatable $user): bool
    {
        // Your SysUser model is expected to expose a status column.
        // Adjust this predicate if your schema uses a different status vocabulary.
        return ($user->status ?? null) === 'active';
    }

    private function recordSuccessfulLogin(Authenticatable $user, Request $request): void
    {
        if (! method_exists($user, 'getTable')) {
            return;
        }

        $table = $user->getTable();
        if (Schema::hasColumn($table, 'last_login_at')) {
            $user->last_login_at = now();
        }
        if (Schema::hasColumn($table, 'last_login_ip')) {
            $user->last_login_ip = $request->ip();
        }
        if (method_exists($user, 'isDirty') && $user->isDirty()) {
            $user->save();
        }
    }

    private function dashboardUrl(Authenticatable $user): string
    {
        // Platform Administrator
        $isPlatformAdmin = method_exists($user, 'isPlatformAdmin')
            ? $user->isPlatformAdmin()
            : (bool) ($user->is_platform_admin ?? false);
    
        if ($isPlatformAdmin) {
            return route('platform.dashboard');
        }
    
        // All institution users:
        // Tenant Admin, Branch Manager, Loan Officer,
        // Accountant, Cashier, Auditor, etc.
        return route('tenant.dashboard');
    }
}
