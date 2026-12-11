<?php
namespace App\Support;

use App\Services\Access\PermissionResolver;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class TenantAccess
{
    public function id(): int
    {
        $id = app(TenantContext::class)->id();
        abort_unless($id !== null, 403, 'No tenant context has been established.');
        return (int) $id;
    }

    /**
     * Whether the signed-in member may use $permission (anywhere in the institution, or in
     * $branchId when given). Delegates to PermissionResolver; null asks for owner authority.
     */
    public function canManage(?string $permission = null, ?int $branchId = null): bool
    {
        $id = $this->id();
        $user = auth()->user();
        if (!$user) return false;
        $resolver = app(PermissionResolver::class);
        $userId = (int) $user->getAuthIdentifier();
        // Do not infer authority merely from membership: no code means owner-only.
        if ($permission === null) return $resolver->isOwner($id, $userId);
        return $resolver->allows($id, $userId, $permission, $branchId);
    }

    public function manage(string $permission, ?int $branchId = null): void
    {
        abort_unless($this->canManage($permission, $branchId), 403, 'Insufficient permission for this operation.');
    }

    /** @return list<int> branches where the member holds $permission */
    public function branchIdsFor(string $permission): array
    {
        $user = auth()->user();
        return $user ? app(PermissionResolver::class)->branchIdsFor($this->id(), (int) $user->getAuthIdentifier(), $permission) : [];
    }

    /** @return list<int> branches the member works in (all for owners and institution-wide roles) */
    public function accessibleBranchIds(): array
    {
        $user = auth()->user();
        abort_unless($user && app(PermissionResolver::class)->isActiveMember($this->id(), (int) $user->getAuthIdentifier()), 403,
            'Active institution membership is required.');
        return app(PermissionResolver::class)->accessibleBranchIds($this->id(), (int) $user->getAuthIdentifier());
    }

    /** Owner or holder of an institution-wide role: sees every branch of the institution. */
    public function hasInstitutionWideAccess(): bool
    {
        $user = auth()->user();
        return $user !== null && app(PermissionResolver::class)->hasInstitutionWideAccess($this->id(), (int) $user->getAuthIdentifier());
    }

    public function isOwner(): bool
    {
        $user = auth()->user();
        return $user !== null && app(PermissionResolver::class)->isOwner($this->id(), (int) $user->getAuthIdentifier());
    }

    public function record(string $event, string $table, int $id, ?array $before = null, ?array $after = null): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id' => $this->id(), 'actor_user_id' => auth()->id(),
            'action' => $event, 'entity_type' => $table, 'entity_id' => $id,
            'before_values' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
            'after_values' => $after ? json_encode($after, JSON_THROW_ON_ERROR) : null,
            'ip_address' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 65000),
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
