<?php
namespace App\Services\Access;

/** Read-only permission resolver for application authorization integration (delegates to PermissionResolver). */
final class EffectivePermissionService
{
    public function __construct(private readonly PermissionResolver $resolver) {}

    public function allows(int $tenantId, int $userId, string $code, ?int $branchId=null): bool
    {
        return $this->resolver->allows($tenantId, $userId, $code, $branchId);
    }
}
