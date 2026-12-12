<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Access\PlatformPermissionResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Decision D-5: operator assignment of platform roles from the server shell (docs/V1_OPERATIONS.md §3).
 *
 *   php artisan v1:platform-role owner@example.org                                   # list roles and codes
 *   php artisan v1:platform-role owner@example.org --role="Platform Super Administrator"
 *   php artisan v1:platform-role support@example.org --role="Platform Support Agent" --revoke
 *
 * Used once after the upgrade to V1 (the migration assigns no role) and to recover when no active Super
 * Administrator remains. Day-to-day assignment is done on Platform Users by staff with platform.users.assign_roles.
 * Every change is written to audit_logs (actor: none = operator shell).
 */
final class V1PlatformRole extends Command
{
    protected $signature = 'v1:platform-role {email} {--role=* : Platform role to assign (repeatable)} {--revoke : Remove the given roles instead}';

    protected $description = 'List, assign or revoke platform roles of a platform staff login';

    public function handle(PlatformPermissionResolver $resolver): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = DB::table('sys_users')->where('email', $email)->first();
        if (!$user) {
            $this->error('No login with that email address.');
            return self::FAILURE;
        }
        PlatformPermissionResolver::provision();
        foreach ((array) $this->option('role') as $role) {
            try {
                $changed = $resolver->change(null, (int) $user->id, (string) $role, !$this->option('revoke'));
            } catch (ValidationException $e) {
                $this->error(implode(' ', $e->validator->errors()->all()));
                return self::FAILURE;
            }
            $this->info(($this->option('revoke') ? 'Revoked' : 'Assigned')." {$role}: ".($changed ? 'done' : 'no change'));
        }
        $user = DB::table('sys_users')->where('id', $user->id)->first();
        $roles = $resolver->roles((int) $user->id);
        $this->line("Login #{$user->id} ({$user->status}, platform staff: ".($user->is_platform_admin ? 'yes' : 'no').')');
        $this->line('Roles: '.($roles === [] ? 'none (no platform page is reachable)' : implode(', ', $roles)));
        $this->line('Codes: '.count($resolver->codes($user)));
        $this->line('Active Super Administrators: '.PlatformPermissionResolver::activeSuperAdministrators());
        return self::SUCCESS;
    }
}
