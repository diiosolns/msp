<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Models\System\SysUser;
use App\Models\User;
use App\Support\Seeders\PermissionCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Decision D-5: platform staff hold only the platform.* codes of the platform roles assigned to them.
 *
 * Platform roles live in the existing Spatie tables (roles, permissions, role_has_permissions, model_has_roles,
 * guard `microfinance_access.guard`); their definitions are the "Platform *" entries of config/microfinance_access.php
 * `roles`. A code is allowed only for an active login with is_platform_admin that holds a role granting it.
 * The flag alone grants nothing. Tenant rules never grant platform.* (PermissionResolver rule 7).
 */
final class PlatformPermissionResolver
{
    public const SUPER_ROLE = 'Platform Super Administrator';

    /** @var array<int, list<string>> */
    private array $codes = [];

    /** @return list<string> the platform.* codes the login holds (empty unless active platform staff). */
    public function codes(object $user): array
    {
        $id = (int) ($user->id ?? 0);
        if ($id <= 0 || !(bool) ($user->is_platform_admin ?? false) || ($user->status ?? 'active') !== 'active') {
            return [];
        }
        return $this->codes[$id] ??= $this->load($id);
    }

    public function allows(object $user, string $code): bool
    {
        return str_starts_with($code, 'platform.') && in_array($code, $this->codes($user), true);
    }

    public function flush(): void
    {
        $this->codes = [];
    }

    /** @return list<string> role names held by the login. */
    public function roles(int $userId): array
    {
        if (!Schema::hasTable('model_has_roles')) {
            return [];
        }
        return DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('m.model_id', $userId)->whereIn('m.model_type', self::morphTypes())
            ->where('r.guard_name', self::guard())->where('r.name', 'like', 'Platform %')
            ->orderBy('r.name')->pluck('r.name')->all();
    }

    /** @return array<string, list<string>> platform role name => codes it grants (from config). */
    public static function definitions(): array
    {
        $roles = [];
        foreach (config('microfinance_access.roles', []) as $name => $patterns) {
            if (str_starts_with((string) $name, 'Platform ')) {
                $roles[$name] = PermissionCatalogue::forRole($patterns);
            }
        }
        return $roles;
    }

    /**
     * Inserts missing platform permissions, roles and role grants into the Spatie tables. Never deletes, never
     * assigns a role to a user. Idempotent; used by the migration, the seeder and v1:install.
     */
    public static function provision(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('role_has_permissions')) {
            return;
        }
        $guard = self::guard();
        $now = now();
        foreach (array_keys(PermissionCatalogue::all()) as $code) {
            if (str_starts_with($code, 'platform.')) {
                DB::table('permissions')->insertOrIgnore(['name' => $code, 'guard_name' => $guard, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        $ids = DB::table('permissions')->where('guard_name', $guard)->pluck('id', 'name')->all();
        foreach (self::definitions() as $name => $codes) {
            DB::table('roles')->insertOrIgnore(['name' => $name, 'guard_name' => $guard, 'created_at' => $now, 'updated_at' => $now]);
            $roleId = (int) DB::table('roles')->where('name', $name)->where('guard_name', $guard)->value('id');
            foreach ($codes as $code) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $ids[$code]]);
            }
        }
        if (class_exists(\Spatie\Permission\PermissionRegistrar::class)) {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /**
     * Assigns or revokes one platform role. $actorId null = the operator's shell (v1:install, v1:platform-role).
     * From the screens: the actor needs platform.users.assign_roles, may not change their own roles, and may only
     * grant or remove a role whose codes they all hold. The last active Super Administrator cannot lose the role.
     */
    public function change(?int $actorId, int $userId, string $role, bool $grant): bool
    {
        $definitions = self::definitions();
        if (!isset($definitions[$role])) {
            throw ValidationException::withMessages(['role' => "Unknown platform role: {$role}"]);
        }
        $target = DB::table('sys_users')->where('id', $userId)->first();
        if (!$target || !(bool) $target->is_platform_admin || $target->status !== 'active') {
            throw ValidationException::withMessages(['role' => 'Platform roles are only for active platform staff logins.']);
        }
        if ($actorId !== null) {
            $actor = DB::table('sys_users')->where('id', $actorId)->first();
            if (!$actor || !$this->allows($actor, 'platform.users.assign_roles')) {
                abort(403, 'Assigning platform roles needs platform.users.assign_roles.');
            }
            if ($actorId === $userId) {
                throw ValidationException::withMessages(['role' => 'You cannot change your own platform roles.']);
            }
            if (array_diff($definitions[$role], $this->codes($actor)) !== []) {
                throw ValidationException::withMessages(['role' => "You can only assign or remove roles whose permissions you hold yourself ({$role})."]);
            }
        }
        self::provision();
        $roleId = (int) DB::table('roles')->where('name', $role)->where('guard_name', self::guard())->value('id');
        $changed = DB::transaction(function () use ($userId, $roleId, $role, $grant): bool {
            $row = ['role_id' => $roleId, 'model_type' => User::class, 'model_id' => $userId];
            $held = DB::table('model_has_roles')->where('role_id', $roleId)->where('model_id', $userId)
                ->whereIn('model_type', self::morphTypes())->lockForUpdate()->exists();
            if ($grant) {
                return $held ? false : DB::table('model_has_roles')->insert($row);
            }
            if (!$held) {
                return false;
            }
            if ($role === self::SUPER_ROLE) {
                $others = DB::table('model_has_roles as m')->join('sys_users as u', 'u.id', '=', 'm.model_id')
                    ->where('m.role_id', $roleId)->whereIn('m.model_type', self::morphTypes())->where('m.model_id', '!=', $userId)
                    ->where('u.is_platform_admin', 1)->where('u.status', 'active')->lockForUpdate()->count();
                if ($others === 0) {
                    throw ValidationException::withMessages(['role' => 'At least one other active Platform Super Administrator is required.']);
                }
            }
            return DB::table('model_has_roles')->where('role_id', $roleId)->where('model_id', $userId)
                ->whereIn('model_type', self::morphTypes())->delete() > 0;
        });
        if ($changed) {
            DB::table('sys_platform_audit_events')->insert([
                'actor_user_id' => $actorId, 'action' => $grant ? 'platform.role.assigned' : 'platform.role.revoked',
                'target_user_id' => $userId, 'details' => json_encode(['role' => $role]),
                'ip_address' => app()->runningInConsole() ? null : request()->ip(),
                'occurred_at' => now(), 'created_at' => now(),
            ]);
            Log::notice($grant ? 'v1.platform_role.assigned' : 'v1.platform_role.revoked', ['user_id' => $userId, 'role' => $role, 'actor' => $actorId]);
        }
        $this->flush();
        return $changed;
    }

    /** Active platform staff holding the Super Administrator role. */
    public static function activeSuperAdministrators(): int
    {
        if (!Schema::hasTable('model_has_roles')) {
            return 0;
        }
        return DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')
            ->join('sys_users as u', 'u.id', '=', 'm.model_id')
            ->whereIn('m.model_type', self::morphTypes())->where('r.guard_name', self::guard())->where('r.name', self::SUPER_ROLE)
            ->where('u.is_platform_admin', 1)->where('u.status', 'active')->distinct()->count('u.id');
    }

    /** @return list<string> */
    private function load(int $userId): array
    {
        if (!Schema::hasTable('model_has_roles')) {
            return [];
        }
        return DB::table('model_has_roles as m')
            ->join('roles as r', 'r.id', '=', 'm.role_id')
            ->join('role_has_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('m.model_id', $userId)->whereIn('m.model_type', self::morphTypes())
            ->where('r.guard_name', self::guard())->where('r.name', 'like', 'Platform %')
            ->where('p.name', 'like', 'platform.%')
            ->distinct()->orderBy('p.name')->pluck('p.name')->all();
    }

    /** @return list<string> */
    private static function morphTypes(): array
    {
        return [User::class, SysUser::class];
    }

    private static function guard(): string
    {
        return (string) config('microfinance_access.guard', 'web');
    }
}
