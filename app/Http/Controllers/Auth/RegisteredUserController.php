<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\System\SysUser;
use App\Models\Tenancy\TenantInstitution;
use App\Services\Tenancy\InstitutionOwnerProvisioner;
use App\Support\InstitutionOptions;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

final class RegisteredUserController extends Controller
{
    public function create(): View
    {
        abort_if(self::mode() === 'disabled', 404);
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'institution_name' => ['required', 'string', 'min:3', 'max:191'],
            'institution_type' => ['required', Rule::in(array_keys(InstitutionOptions::types()))],
            // Phase 9E: chosen from lists on the form; older clients that do not send them get the Tanzania defaults.
            'country_code' => ['nullable', Rule::in(array_keys(InstitutionOptions::countries()))],
            'currency_code' => ['nullable', Rule::in(array_keys(InstitutionOptions::currencies()))],
            'timezone' => ['nullable', Rule::in(array_keys(InstitutionOptions::timezones()))],
            'name' => ['required', 'string', 'min:3', 'max:191'],
            'email' => ['required', 'email:rfc', 'max:191', Rule::unique('sys_users', 'email')],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()],
            'terms' => ['required', 'accepted'],
        ]);

        abort_if(self::mode() === 'disabled', 404);
        // Never let an authenticated session silently acquire another institution.
        abort_if(Auth::check(), 403, 'Sign out before registering another institution.');

        try {
            $result = DB::transaction(function () use ($validated): array {
                $institution = $this->createInstitution($validated);
                $user = $this->createAdministrator($validated);
                // Phase 9E: same owner membership and role as a platform-registered institution.
                app(InstitutionOwnerProvisioner::class)->attach((int) $institution->getKey(), (int) $user->getKey());

                return compact('institution', 'user');
            }, 3);
        } catch (Throwable $exception) {
            Log::error('Institution registration failed.', [
                'exception' => get_class($exception),
                'error' => $exception->getMessage(),
            ]);

            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['registration' => 'Unable to complete registration. Please try again or contact support.']);
        }

        /** @var SysUser $user */
        $user = $result['user'];
        /** @var TenantInstitution $institution */
        $institution = $result['institution'];

        // Mail delivery failure should not roll back a committed registration.
        try {
            // Dispatch with the authentication model so the verification mail (MustVerifyEmail) is sent.
            event(new Registered(\App\Models\User::query()->findOrFail($user->getKey())));
        } catch (Throwable $exception) {
            Log::warning('Registration verification notification failed.', [
                'user_id' => $user->getKey(),
                'error' => $exception->getMessage(),
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('active_tenant_id', (int) $institution->getKey());

        Log::info('Institution registration completed.', [
            'institution_id' => $institution->getKey(),
            'owner_user_id' => $user->getKey(),
        ]);

        return redirect()->route('verification.notice')
            ->with('status', 'Registration successful. Verify your email; the institution can be used once the platform approves it.');
    }

    
    private function createInstitution(array $data): TenantInstitution
    {
        $name = trim($data['institution_name']);
        $slugBase = Str::slug($name) ?: 'institution';
    
        $now = now();
    
        // Generate a unique institution code.
        do {
            $code = 'INS-' . Str::upper(Str::random(6));
        } while (
            TenantInstitution::where('code', $code)->exists()
        );
    
        // Generate a unique slug.
        do {
            $slug = Str::limit($slugBase, 175, '')
                . '-' . Str::lower(Str::random(12));
        } while (
            TenantInstitution::where('slug', $slug)->exists()
        );
    
        return TenantInstitution::create([
            'uuid' => (string) Str::uuid(),
    
            // Institution identifiers
            'code' => $code,
            'registration_number' => $code,
            'tax_number' => $code,
            'license_number' => $code,
    
            // Institution information
            'slug' => $slug,
            'legal_name' => $name,
            'trading_name' => $name,
            'institution_type' => $data['institution_type'],
    
            // Contact information
            'email' => Str::lower(trim($data['email'])),
            'phone' => trim($data['phone']),
    
            // Localization
            'country_code' => $data['country_code'] ?? InstitutionOptions::DEFAULT_COUNTRY,
            'currency_code' => $data['currency_code'] ?? InstitutionOptions::DEFAULT_CURRENCY,
            'timezone' => $data['timezone'] ?? InstitutionOptions::DEFAULT_TIMEZONE,
    
            // Institution status (decision D-4, decided): always 'pending' until platform staff holding
            // platform.tenants.change_status approve it (Platform > Institutions > status: active).
            'status' => 'pending',
    
            // Registration and license dates
            'onboarded_at' => null,
            'license_expiry' => $now->copy()->addDays(30)->toDateString(),
    
            // Additional institution metadata
            'metadata' => [
                'registration_source' => 'self_registration',
                'onboarding_status' => 'pending_approval',
                'license_duration_days' => 30,
            ],
    
            // Timestamps
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }


    private function createAdministrator(array $data): SysUser
    {
        return SysUser::create([
            'uuid' => (string) Str::uuid(),
            'name' => trim($data['name']),
            'email' => Str::lower(trim($data['email'])),
            'phone' => trim($data['phone']),
            // SysUser casts password as hashed; passing plaintext hashes once.
            'password' => $data['password'],
            'is_platform_admin' => false,
            'status' => 'active',
        ]);
    }

    /**
     * config('microfinance_access.self_registration'): pending (default) | disabled. Decision D-4 removed the former
     * 'active' value: any value other than 'disabled' registers a pending institution awaiting platform approval.
     */
    private static function mode(): string
    {
        return (string) config('microfinance_access.self_registration', 'pending') === 'disabled' ? 'disabled' : 'pending';
    }
}
