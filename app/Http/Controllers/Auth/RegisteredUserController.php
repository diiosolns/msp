<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\System\SysUser;
use App\Models\Tenancy\TenantInstitution;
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
            'institution_type' => ['required', Rule::in(['microfinance', 'sacco', 'lending', 'other'])],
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
                $this->attachOwner($institution, $user);
                $this->assignOwnerRole($institution, $user);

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
            'country_code' => 'TZ',
            'currency_code' => 'TZS',
            'timezone' => 'Africa/Dar_es_Salaam',
    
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

    
    private function attachOwner(TenantInstitution $institution, SysUser $user): void
    {
        $now = now();
    
        // Generate a unique employee number within the institution.
        do {
            $employeeNumber = 'EMP-' . Str::upper(Str::random(6));
        } while (
            DB::table('tenant_users')
                ->where('tenant_id', $institution->getKey())
                ->where('employee_number', $employeeNumber)
                ->exists()
        );
    
        // Insert the institution owner with tenant-specific details.
        DB::table('tenant_users')->insert([
            'tenant_id' => $institution->getKey(),
            'user_id' => $user->getKey(),
            'employee_number' => $employeeNumber,
            'job_title' => 'Institution Owner',
            'is_owner' => true,
            'status' => 'active',
            'joined_at' => $now->toDateString(),
            'created_at' => $now,
            'updated_at' => $now,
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

    private function assignOwnerRole(TenantInstitution $institution, SysUser $user): void
    {
        $tenantId = (int) $institution->getKey();
        // Same idempotent catalogue + default roles as platform onboarding; the owner holds the
        // institution-wide "Institution Owner" role (is_owner already grants every catalogue code).
        $provisioner = app(\App\Services\Access\TenantRoleProvisioner::class);
        $provisioner->provision($tenantId);
        $roleId = DB::table('sys_roles')->where('tenant_id', $tenantId)->where('name', 'Institution Owner')->value('id');
        if ($roleId && !DB::table('sys_user_roles')->where('tenant_id', $tenantId)->where('user_id', $user->getKey())->where('role_id', $roleId)->exists()) {
            DB::table('sys_user_roles')->insert([
                'tenant_id' => $tenantId, 'user_id' => $user->getKey(), 'role_id' => $roleId, 'branch_id' => null,
                'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
