<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Email verification (signed link) and password confirmation for the signed-in user.
 * Verification is recorded in sys_users.email_verified_at; V1 does not block unverified
 * users from tenant screens (no route uses the 'verified' middleware; see decision D-12).
 */
final class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->route('profile.show')->with('status', 'Your email address is already verified.')
            : view('auth.verify-email');
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->user();
        // The signed URL must belong to the signed-in user; never verify another account.
        abort_unless(hash_equals((string) $user->getKey(), $id)
            && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
        if (!$user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }
        return redirect()->route('profile.show')->with('status', 'Your email address has been verified.');
    }

    public function send(Request $request): RedirectResponse
    {
        if (!$request->user()->hasVerifiedEmail()) {
            try {
                $request->user()->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                report($e);
                return back()->withErrors(['email' => 'The verification email could not be sent. Try again later.']);
            }
        }
        return back()->with('status', 'verification-link-sent');
    }

    public function confirmForm(): View
    {
        return view('auth.confirm-password');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        if (!Hash::check((string) $request->input('password'), (string) $request->user()->getAuthPassword())) {
            return back()->withErrors(['password' => __('auth.password')]);
        }
        $request->session()->put('auth.password_confirmed_at', time());
        return redirect()->intended(route('profile.show'));
    }
}
