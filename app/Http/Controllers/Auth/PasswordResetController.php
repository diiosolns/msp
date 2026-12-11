<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Forgot / reset password through Laravel's password broker (password_reset_tokens, 60 minute
 * tokens, broker throttling). Responses never reveal whether an address is registered, and
 * inactive logins can neither request nor complete a reset.
 */
final class PasswordResetController extends Controller
{
    private const GENERIC = 'If an active account exists for that address, a password reset link has been sent.';

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = Str::lower(trim($data['email']));
        if (User::query()->where('email', $email)->where('status', 'active')->exists()) {
            try {
                $status = Password::sendResetLink(['email' => $email]);
                if ($status !== Password::RESET_LINK_SENT) {
                    Log::notice('Password reset link not sent', ['status' => $status, 'email_hash' => hash('sha256', $email)]);
                }
            } catch (\Throwable $e) {
                Log::warning('Password reset mail failed', ['error' => get_class($e), 'email_hash' => hash('sha256', $email)]);
            }
        }
        return back()->with('status', self::GENERIC);
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()->symbols()],
        ]);
        $email = Str::lower(trim($data['email']));
        $status = Password::reset(
            ['email' => $email, 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $data['token']],
            function (User $user, string $password): void {
                abort_unless($user->status === 'active', 403, 'This account is inactive. Please contact your administrator.');
                $user->forceFill([
                    'password' => $password, // hashed by the model's 'hashed' cast
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();
                event(new PasswordReset($user));
            }
        );
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
        }
        Log::info('Password reset completed', ['email_hash' => hash('sha256', $email)]);
        return redirect()->route('login')->with('status', 'Your password has been reset. Sign in with the new password.');
    }
}
