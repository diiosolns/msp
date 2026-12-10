<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;

/** Fail-closed branch access. Never accept branch or tenant IDs from the browser as authority. */
final class ReportAccess
{
    private ?object $membership = null;
    private bool $loaded = false;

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

    private function membership(): ?object
    {
        if ($this->loaded) return $this->membership;
        $this->loaded = true;
        if (!Schema::hasTable('tenant_users')) return null;
        $userColumn = Schema::hasColumn('tenant_users', 'user_id') ? 'user_id'
            : (Schema::hasColumn('tenant_users', 'sys_user_id') ? 'sys_user_id' : null);
        if (!$userColumn || !Schema::hasColumn('tenant_users', 'tenant_id')) return null;
        $this->membership = DB::table('tenant_users')
            ->where('tenant_id', $this->tenantId())->where($userColumn, $this->userId())
            ->when(Schema::hasColumn('tenant_users', 'status'), fn($q) => $q->whereIn('status', ['active', 'enabled']))
            ->first();
        return $this->membership;
    }

    public function owner(): bool
    {
        $m = $this->membership();
        return $m !== null && (int) ($m->is_owner ?? 0) === 1;
    }

    public function canView(string $type): bool
    {
        if (!$this->membership()) return false;
        if ($this->owner()) return true;
        if (!$this->tenant->canManage((string) config('reporting.view_permission', 'reports.view'))) return false;
        $specific = config('reporting.report_permissions.'.$type);
        return !$specific || $this->tenant->canManage((string) $specific);
    }

    public function assertView(string $type): void
    {
        abort_unless($this->canView($type), 403, 'You are not permitted to view this report.');
    }

    public function canExport(string $type): bool
    {
        return $this->canView($type) && ($this->owner()
            || $this->tenant->canManage((string) config('reporting.export_permission', 'reports.export')));
    }

    public function assertExport(string $type): void
    {
        abort_unless($this->canExport($type), 403, 'Report export permission required.');
    }

    public function branches(): Collection
    {
        if (!Schema::hasTable('branch_offices') || !Schema::hasColumn('branch_offices', 'tenant_id')) {
            return collect();
        }
        $q = DB::table('branch_offices')->where('tenant_id', $this->tenantId());
        if (!$this->owner()) {
            $ids = $this->assignedBranchIds();
            if (!$ids) return collect();
            $q->whereIn('id', $ids);
        }
        return $q->orderBy('id')->get();
    }

    public function assignedBranchIds(): array
    {
        if (!$this->membership()) return [];
        if ($this->owner()) {
            return Schema::hasTable('branch_offices')
                ? DB::table('branch_offices')->where('tenant_id', $this->tenantId())->pluck('id')->map(fn($v) => (int)$v)->all()
                : [];
        }
        $ids = [];
        if (isset($this->membership()->branch_id) && (int) $this->membership()->branch_id > 0) {
            $ids[] = (int) $this->membership()->branch_id;
        }
        // Optional pivot; only use if its user and tenant columns can be verified.
        foreach (['tenant_user_branches', 'sys_user_branches'] as $pivot) {
            if (!Schema::hasTable($pivot) || !Schema::hasColumn($pivot, 'branch_id')) continue;
            $userColumn = Schema::hasColumn($pivot, 'user_id') ? 'user_id'
                : (Schema::hasColumn($pivot, 'sys_user_id') ? 'sys_user_id' : null);
            if (!$userColumn) continue;
            $q = DB::table($pivot)->where($userColumn, $this->userId());
            if (Schema::hasColumn($pivot, 'tenant_id')) $q->where('tenant_id', $this->tenantId());
            else continue; // Never trust a pivot without institution scoping.
            $ids = array_merge($ids, $q->pluck('branch_id')->map(fn($v) => (int)$v)->all());
        }
        $ids = array_values(array_unique(array_filter($ids, fn($v) => $v > 0)));
        if (!$ids || !Schema::hasTable('branch_offices')) return [];
        return DB::table('branch_offices')->where('tenant_id', $this->tenantId())
            ->whereIn('id', $ids)->pluck('id')->map(fn($v) => (int)$v)->all();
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
