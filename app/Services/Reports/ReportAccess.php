<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/** Fail-closed branch access. Never accept branch or tenant IDs from the browser as authority. */
final class ReportAccess
{

    public function __construct(private readonly TenantAccess $tenant) {}

    public function tenantId(): int
    {
        $id = (int) $this->tenant->id();
        abort_unless($id > 0, 403, 'Institution context required.');
        return $id;
    }

    public function userId(): int
    {
        $id = (int) auth()->id();
        abort_unless($id > 0, 401);
        return $id;
    }

    /**
     * Institution-wide reporting scope: reports.view held institution-wide (owner or institution role, not denied).
     * Kept under the historical name: callers treat it as "may report across every branch".
     */
    public function owner(): bool
    {
        $userId = (int) auth()->id();
        return $userId > 0 && app(\App\Services\Access\PermissionResolver::class)->allowsInstitutionWide(
            $this->tenantId(), $userId, (string) config('reporting.view_permission', 'reports.view'));
    }

    /** Permission decisions go through PermissionResolver; explicit denies bind owners too (D-2). */
    public function canView(string $type): bool
    {
        if (!$this->tenant->canManage((string) config('reporting.view_permission', 'reports.view'))) return false;
        $specific = config('reporting.report_permissions.'.$type);
        return !$specific || $this->tenant->canManage((string) $specific);
    }

    /** The general reporting permission (hub page). */
    public function canGeneral(): bool
    {
        return $this->tenant->canManage((string) config('reporting.view_permission', 'reports.view'));
    }

    public function assertView(string $type): void
    {
        abort_unless($this->canView($type), 403, 'You are not permitted to view this report.');
    }

    public function canExport(string $type): bool
    {
        return $this->canView($type)
            && $this->tenant->canManage((string) config('reporting.export_permission', 'reports.export'));
    }

    public function assertExport(string $type): void
    {
        abort_unless($this->canExport($type), 403, 'Report export permission required.');
    }

    public function branches(): Collection
    {
        $ids = $this->assignedBranchIds();
        if (!$ids) return collect();
        return DB::table('branch_offices')->where('tenant_id', $this->tenantId())->whereIn('id', $ids)->orderBy('id')->get();
    }

    /** Branches the member may report on: all for institution-wide access, else current assignments where reports.view is held. */
    public function assignedBranchIds(): array
    {
        return array_values(array_intersect($this->tenant->accessibleBranchIds(),
            $this->tenant->branchIdsFor((string) config('reporting.view_permission', 'reports.view'))));
    }

    /** Null = owner institution-wide; otherwise explicit, authorized branch ID(s). */
    public function scope(?int $branchId): array
    {
        $valid = $this->assignedBranchIds();
        if ($branchId !== null) {
            abort_unless(in_array($branchId, $valid, true), 403, 'Branch access denied.');
            return [$branchId];
        }
        return $this->owner() ? [] : $valid;
    }

    public function assertBranchScopeAvailable(?int $branchId): array
    {
        $scope = $this->scope($branchId);
        abort_if(!$this->owner() && !$scope, 403, 'No assigned branch access.');
        return $scope;
    }
}
