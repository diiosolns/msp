<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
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
 *
 * Tenant membership/authorization must also be enforced by tenant middleware
 * and policies. Authentication by itself does not grant tenant access.
 */
class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 60;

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
        $request->session()->regenerate();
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
