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
            event(new Registered($user));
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
            ->with('status', 'Registration successful. Verify your email; institution activation may still be required.');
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
    
            // Institution status
            'status' => 'active',
    
            // Registration and license dates
            'onboarded_at' => $now,
            'license_expiry' => $now->copy()->addDays(30)->toDateString(),
    
            // Additional institution metadata
            'metadata' => [
                'registration_source' => 'self_registration',
                'onboarding_status' => 'completed',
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


    private function assignOwnerRole(TenantInstitution $institution, SysUser $user): void
    {
        $tenantId = (int) $institution->getKey();

        // Grant the baseline ability required by the tenant dashboard.
        DB::table('sys_permissions')->insertOrIgnore([
            'code' => 'tenant.view',
            'module' => 'tenant',
            'description' => 'View the institution dashboard',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = DB::table('sys_roles')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'tenant_admin',
            'description' => 'Initial institution owner and administrator',
            'scope' => 'tenant',
            'is_system' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('sys_user_roles')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->getKey(),
            'role_id' => $roleId,
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Avoid granting platform permissions to tenant administrators.
        // Extend this list as new modules are enabled; the owner gate in
        // TenantPermissionGate allows future tenant abilities in this tenant.
        $permissionIds = DB::table('sys_permissions')
            ->where('code', 'tenant.view')
            ->pluck('id');

        foreach ($permissionIds as $permissionId) {
            DB::table('sys_role_permissions')->insert([
                'tenant_id' => $tenantId,
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
