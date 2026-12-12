<?php

declare(strict_types=1);

namespace App\Services\Scheduling;

use App\Services\Access\PermissionResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Decision D-41 (decided, Phase 9C): institution-scoped scheduled tasks run for every active institution under one
 * system identity instead of a staff member each institution names.
 *
 * The identity is the sys_users row with status `system` (email system.scheduler@msp.invalid). That status can never
 * sign in, receive a password reset or pass any status check, and the row cannot be edited (User/SysUser guard).
 * It has no membership and no role: PermissionResolver gives it permissions only inside within(), for the one
 * institution being processed and only the codes the running task needs, in every branch. Outside within() it has
 * no permission anywhere. Audit rows of the task name it as the actor.
 */
final class SystemIdentity
{
    public const EMAIL = 'system.scheduler@msp.invalid';
    public const NAME = 'System (scheduled tasks)';
    public const STATUS = 'system';

    private ?int $tenantId = null;
    /** @var array<string,true> */
    private array $codes = [];

    /** The identity's user id, created on first use (migration 2026_12_20_000001 also creates it). */
    public static function userId(): int
    {
        $id = DB::table('sys_users')->where('email', self::EMAIL)->value('id');
        if ($id) {
            return (int) $id;
        }
        DB::table('sys_users')->insertOrIgnore(self::row());
        return (int) DB::table('sys_users')->where('email', self::EMAIL)->value('id');
    }

    public static function row(): array
    {
        return ['uuid' => (string) Str::uuid(), 'name' => self::NAME, 'email' => self::EMAIL,
            // Unusable: a hash of 64 random bytes nobody holds; the status refuses sign-in anyway.
            'password' => password_hash(bin2hex(random_bytes(64)), PASSWORD_BCRYPT), 'is_platform_admin' => 0,
            'status' => self::STATUS, 'created_at' => now(), 'updated_at' => now()];
    }

    public static function is(int $userId): bool
    {
        return $userId > 0 && DB::table('sys_users')->where('id', $userId)->where('status', self::STATUS)->exists();
    }

    /**
     * Run $work with the identity holding exactly $codes in every branch of $tenantId.
     *
     * @template T
     * @param  list<string>  $codes
     * @param  callable(): T  $work
     * @return T
     */
    public function within(int $tenantId, array $codes, callable $work): mixed
    {
        $resolver = app(PermissionResolver::class);
        [$previousTenant, $previousCodes] = [$this->tenantId, $this->codes];
        $this->tenantId = $tenantId;
        $this->codes = array_fill_keys(array_values(array_filter($codes, fn ($c) => !str_starts_with($c, 'platform.'))), true);
        $resolver->forget();
        try {
            return $work();
        } finally {
            [$this->tenantId, $this->codes] = [$previousTenant, $previousCodes];
            $resolver->forget();
        }
    }

    /** The codes the identity holds in $tenantId right now (empty outside within()). @return array<string,true> */
    public function grantsFor(int $tenantId): array
    {
        return $this->tenantId === $tenantId ? $this->codes : [];
    }
}
