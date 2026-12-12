<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * V1-D10: the signed-in user's own two-factor settings. Turning it on, off, or replacing recovery codes requires a
 * recent password confirmation (password.confirm middleware); turning it off also requires a current code.
 */
final class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $pendingSecret = ! $this->twoFactor->enabled($user) ? $this->twoFactor->secretFor($user) : null;

        return view('auth.profile.two-factor', [
            'user' => $user,
            'enabled' => $this->twoFactor->enabled($user),
            'pendingSecret' => $pendingSecret,
            'provisioningUri' => $pendingSecret ? $this->twoFactor->provisioningUri($user, $pendingSecret) : null,
            'remaining' => $this->twoFactor->remainingRecoveryCodes($user),
            'recoveryCodes' => session('two_factor_recovery_codes'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($this->twoFactor->enabled($user)) {
            return redirect()->route('profile.two-factor')->with('status', 'Two-factor sign-in is already on.');
        }
        $this->twoFactor->begin($user);
        Log::info('Two-factor enrolment started', ['user_id' => $user->id]);

        return redirect()->route('profile.two-factor')
            ->with('status', 'Add the key to your authenticator app, then enter the code it shows.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $codes = $this->twoFactor->confirm($request->user(), (string) $request->input('code'));
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code does not match. Check the time on your phone and try the newest code.']);
        }
        Log::notice('Two-factor sign-in turned on', ['user_id' => $request->user()->id]);

        return redirect()->route('profile.two-factor')->with('two_factor_recovery_codes', $codes)
            ->with('status', 'Two-factor sign-in is on. Store these recovery codes somewhere safe; they are shown only once.');
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->twoFactor->enabled($user), 404);
        $codes = $this->twoFactor->regenerateRecoveryCodes($user);
        Log::notice('Two-factor recovery codes replaced', ['user_id' => $user->id]);

        return redirect()->route('profile.two-factor')->with('two_factor_recovery_codes', $codes)
            ->with('status', 'New recovery codes created. The old ones no longer work.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($this->twoFactor->enabled($user)) {
            $request->validate(['code' => ['required', 'string', 'max:20']]);
            $code = (string) $request->input('code');
            if (! $this->twoFactor->consumeCode($user, $code) && ! $this->twoFactor->consumeRecoveryCode($user, $code)) {
                throw ValidationException::withMessages(['code' => 'Enter a current code or an unused recovery code to turn two-factor sign-in off.']);
            }
        }
        $this->twoFactor->disable($user);
        Log::notice('Two-factor sign-in turned off', ['user_id' => $user->id]);

        return redirect()->route('profile.two-factor')->with('status', 'Two-factor sign-in is off.');
    }
}
