<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\ProfileAccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class ProfileController extends Controller
{
    public function __construct(private readonly ProfileAccessService $access) {}

    public function show(Request $request): View
    {
        abort_unless($request->user(), 401);

        return view('auth.profile.show', [
            'user' => $request->user(),
            'access' => $this->access->forUser($request->user()),
        ]);
    }

    public function edit(Request $request): View
    {
        abort_unless($request->user(), 401);

        return view('auth.profile.edit', [
            'user' => $request->user(),
            'access' => $this->access->forUser($request->user()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $table = $user->getTable(); // sys_users in this application; never hard-code 'users'.
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique($table, 'email')->ignore($user->getKey(), $user->getKeyName()),
            ],
        ];

        if (Schema::hasColumn($table, 'phone')) {
            $rules['phone'] = ['nullable', 'string', 'max:30'];
        }

        $data = $request->validateWithBag('profile', $rules);
        $emailChanged = strcasecmp((string) $user->email, $data['email']) !== 0;

        // Whitelist writable attributes; roles, tenant_id, status, admin flags and
        // permissions are NEVER editable through the self-service profile.
        $user->name = $data['name'];
        $user->email = $data['email'];
        if (array_key_exists('phone', $data)) {
            $user->phone = $data['phone'];
        }
        if ($emailChanged && $user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail) {
            $user->email_verified_at = null;
        }
        $user->save();

        return redirect()->route('profile.edit')->with('success', 'Your profile details have been updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        if (!Hash::check($data['current_password'], $user->getAuthPassword())) {
            return back()->withErrors([
                'current_password' => 'The current password is incorrect.',
            ], 'password');
        }

        $user->password = Hash::make($data['password']);
        if (Schema::hasColumn($user->getTable(), 'password_changed_at')) {
            $user->password_changed_at = now();
        }
        $user->save();

        // Refresh the current session; the application may additionally revoke
        // other sessions/tokens through its existing security policy.
        $request->session()->regenerate();

        return redirect()->route('profile.edit')->with('success', 'Your password has been changed successfully.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user(), 401);
        // Self-service deletion is deliberately disabled: an owner/admin account
        // may have active institution, financial and audit obligations.
        return back()->withErrors([
            'account' => 'Account deletion requires administrator approval.',
        ]);
    }
}
