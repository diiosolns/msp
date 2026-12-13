<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\System\SysUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Phase 9E: every institution is created together with its owner account, whether platform staff register it
 * (Platform > Institutions > Register) or the institution registers itself (/register).
 *
 * The owner gets an active, is_owner membership and the institution-wide "Institution Owner" role. Call inside
 * the transaction that creates the institution, after the role catalogue was provisioned.
 */
final class InstitutionOwnerProvisioner
{
    /**
     * Platform registration: create the owner login (or reuse an existing institution login with that email) and
     * attach it. Returns [user id, whether the account is new]. A new account has an unusable random password; call
     * sendSetPasswordLink() after the transaction commits so the owner chooses their own.
     *
     * @return array{0:int,1:bool}
     */
    public function createOrAttach(int $tenantId, string $name, string $email, ?string $phone): array
    {
        $email = Str::lower(trim($email));
        $existing = SysUser::query()->where('email', $email)->first();
        if ($existing) {
            if ($existing->is_platform_admin || $existing->status === \App\Services\Scheduling\SystemIdentity::STATUS) {
                throw ValidationException::withMessages(['owner_email' => 'This email belongs to a platform account and cannot own an institution.']);
            }
            $this->attach($tenantId, (int) $existing->getKey());
            return [(int) $existing->getKey(), false];
        }

        $user = SysUser::create([
            'uuid' => (string) Str::uuid(),
            'name' => trim($name),
            'email' => $email,
            'phone' => $phone !== null && trim($phone) !== '' ? trim($phone) : null,
            'password' => Str::password(40),
            'is_platform_admin' => false,
            'status' => 'active',
        ]);
        $this->attach($tenantId, (int) $user->getKey());
        return [(int) $user->getKey(), true];
    }

    /** Owner membership (active, is_owner) and the "Institution Owner" role. Idempotent. */
    public function attach(int $tenantId, int $userId): void
    {
        $now = now();
        $membership = DB::table('tenant_users')->where('tenant_id', $tenantId)->where('user_id', $userId)->first();
        if ($membership) {
            DB::table('tenant_users')->where('id', $membership->id)->update(['is_owner' => true, 'status' => 'active', 'updated_at' => $now]);
        } else {
            do {
                $employeeNumber = 'EMP-' . Str::upper(Str::random(6));
            } while (DB::table('tenant_users')->where('tenant_id', $tenantId)->where('employee_number', $employeeNumber)->exists());

            DB::table('tenant_users')->insert([
                'tenant_id' => $tenantId, 'user_id' => $userId, 'employee_number' => $employeeNumber,
                'job_title' => 'Institution Owner', 'is_owner' => true, 'status' => 'active',
                'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $this->syncOwnerRole($tenantId, $userId, true);
    }

    /**
     * Keeps the institution-wide "Institution Owner" role in step with the owner flag: an owner holds it (created
     * with the default role catalogue when missing), a former owner loses it. Every path that sets or clears
     * tenant_users.is_owner calls this (registration, Platform > Users memberships, Access & Roles ownership).
     */
    public function syncOwnerRole(int $tenantId, int $userId, bool $owner, ?int $actorId = null): void
    {
        $now = now();
        if ($owner) {
            // Same idempotent catalogue + default roles as platform onboarding.
            app(\App\Services\Access\TenantRoleProvisioner::class)->provision($tenantId);
        }
        $roleId = DB::table('sys_roles')->where('tenant_id', $tenantId)->where('name', 'Institution Owner')->value('id');
        if (!$roleId) {
            return;
        }
        $assignment = DB::table('sys_user_roles')->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('role_id', $roleId)->whereNull('branch_id');
        if ($owner && !$assignment->exists()) {
            DB::table('sys_user_roles')->insert([
                'tenant_id' => $tenantId, 'user_id' => $userId, 'role_id' => $roleId, 'branch_id' => null,
                'assigned_by' => $actorId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        } elseif (!$owner) {
            $assignment->delete();
        }
        app(\App\Services\Access\PermissionResolver::class)->forget();
    }

    /** The owner of an institution (first active owner membership), for display. */
    public function ownerOf(int $tenantId): ?object
    {
        return DB::table('tenant_users')->join('sys_users', 'sys_users.id', '=', 'tenant_users.user_id')
            ->where('tenant_users.tenant_id', $tenantId)->where('tenant_users.is_owner', true)
            ->orderBy('tenant_users.id')->first(['sys_users.id', 'sys_users.name', 'sys_users.email', 'sys_users.phone', 'tenant_users.status']);
    }

    /** Mail the "set your password" (reset) link. A mail failure never undoes the registration. */
    public function sendSetPasswordLink(string $email): bool
    {
        try {
            return Password::broker()->sendResetLink(['email' => Str::lower(trim($email))]) === Password::RESET_LINK_SENT;
        } catch (Throwable $exception) {
            Log::warning('platform.tenant.owner_link_failed', ['error' => $exception->getMessage()]);
            return false;
        }
    }
}
