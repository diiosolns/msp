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
 *
 * Unattended installs supply the password from outside the command line (Phase 9): --password-file (a
 * file only its owner can read, e.g. created by the deployment tool and removed afterwards) or
 * --password-stdin. The password is never accepted as an argument, printed or logged.
 */
final class V1PlatformAdmin extends Command
{
    protected $signature = 'v1:platform-admin {email} {--name= : Display name for a new login} {--additional : Allow when an active platform administrator already exists}'
        .' {--password-file= : Read the new password from this file (first line); the file must not be readable by group or others}'
        .' {--password-stdin : Read the new password from standard input (first line)}'
        .' {--role=* : Platform role to assign (decision D-5). Default: Platform Super Administrator when no active one exists}';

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
            return $this->assignRoles((int) $user->id);
        }

        $name = trim((string) ($this->option('name') ?: ($this->input->isInteractive() ? $this->ask('Display name') : '')));
        $supplied = $this->suppliedPassword();
        if ($supplied === false) {
            return self::FAILURE;
        }
        if ($supplied === null && !$this->input->isInteractive()) {
            $this->error('No password source: run interactively, or pass --password-file or --password-stdin.');
            return self::FAILURE;
        }
        $password = $supplied ?? (string) $this->secret('Password (min 12 characters, mixed case, number, symbol)');
        $confirm = $supplied ?? (string) $this->secret('Confirm password');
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
        return $this->assignRoles((int) $user->id);
    }

    /** Decision D-5: the flag alone reaches no platform page; the login needs at least one platform role. */
    private function assignRoles(int $userId): int
    {
        \App\Services\Access\PlatformPermissionResolver::provision();
        $roles = (array) $this->option('role');
        if ($roles === [] && \App\Services\Access\PlatformPermissionResolver::activeSuperAdministrators() === 0) {
            $roles = [\App\Services\Access\PlatformPermissionResolver::SUPER_ROLE];
        }
        $resolver = app(\App\Services\Access\PlatformPermissionResolver::class);
        foreach ($roles as $role) {
            try {
                $resolver->change(null, $userId, (string) $role, true);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->error(implode(' ', $e->validator->errors()->all()));
                return self::FAILURE;
            }
            $this->info("Assigned platform role: {$role}.");
        }
        if ($roles === []) {
            $this->warn('No platform role assigned: this login reaches no platform page until a role is given (--role, or Platform Users).');
        }
        return self::SUCCESS;
    }

    /** null: ask interactively; false: refused (message shown); string: the supplied password. */
    private function suppliedPassword(): string|false|null
    {
        $file = $this->option('password-file');
        $stdin = (bool) $this->option('password-stdin');
        if ($file && $stdin) {
            $this->error('Use either --password-file or --password-stdin.');
            return false;
        }
        if ($file) {
            $file = (string) $file;
            if (!is_file($file) || is_link($file) || !is_readable($file)) {
                $this->error('The password file does not exist or cannot be read.');
                return false;
            }
            if (DIRECTORY_SEPARATOR === '/' && (fileperms($file) & 0077) !== 0) {
                $this->error('The password file is readable by group or others: chmod 600 it first.');
                return false;
            }
            return rtrim((string) strtok((string) file_get_contents($file), "\n"), "\r");
        }
        if ($stdin) {
            $line = fgets(STDIN);
            return $line === false ? '' : rtrim($line, "\r\n");
        }
        return null;
    }
}
