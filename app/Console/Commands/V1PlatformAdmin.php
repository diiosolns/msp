<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\System\SysUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Supported bootstrap of the first platform administrator (V1-D18).
 *
 *   php artisan v1:platform-admin admin@example.org --name="Platform Admin"
 *
 * Creates the login if it does not exist (password asked interactively, never taken from an
 * argument, so it is not stored in shell history or logs) or promotes an existing active login.
 * Refuses when an active platform administrator already exists unless --additional is given;
 * further administrators should normally be managed from the platform screens.
 */
final class V1PlatformAdmin extends Command
{
    protected $signature = 'v1:platform-admin {email} {--name= : Display name for a new login} {--additional : Allow when an active platform administrator already exists}';

    protected $description = 'Create or promote the first platform administrator';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (Validator::make(['email' => $email], ['email' => 'required|email:rfc|max:191'])->fails()) {
            $this->error('A valid email address is required.');
            return self::FAILURE;
        }
        $existingAdmins = SysUser::query()->where('is_platform_admin', 1)->where('status', 'active')->count();
        if ($existingAdmins > 0 && !$this->option('additional')) {
            $this->error("An active platform administrator already exists ({$existingAdmins}). Use the platform screens, or pass --additional.");
            return self::FAILURE;
        }

        $user = SysUser::query()->where('email', $email)->first();
        if ($user) {
            if ($user->status !== 'active') {
                $this->error('That login is not active; activate it before promoting it.');
                return self::FAILURE;
            }
            $user->forceFill(['is_platform_admin' => 1])->save();
            Log::notice('v1.platform_admin.promoted', ['user_id' => $user->id]);
            $this->info("Promoted existing login #{$user->id} to platform administrator.");
            return self::SUCCESS;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Display name')));
        $password = (string) $this->secret('Password (min 12 characters, mixed case, number, symbol)');
        $confirm = (string) $this->secret('Confirm password');
        $v = Validator::make(['name' => $name, 'password' => $password, 'password_confirmation' => $confirm], [
            'name' => 'required|string|min:3|max:191',
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $message) {
                $this->error($message);
            }
            return self::FAILURE;
        }
        $user = DB::transaction(fn () => SysUser::query()->forceCreate([
            'uuid' => (string) Str::uuid(), 'name' => $name, 'email' => $email,
            'password' => Hash::make($password), 'password_changed_at' => now(),
            'is_platform_admin' => 1, 'status' => 'active',
        ]));
        Log::notice('v1.platform_admin.created', ['user_id' => $user->id]);
        $this->info("Created platform administrator #{$user->id}.");
        return self::SUCCESS;
    }
}
