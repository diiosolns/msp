<?php

declare(strict_types=1);

namespace App\Services\Approvals;

use App\Services\Access\EffectivePermissionService;
use App\Services\Loans\LoanApprovalService;
use App\Support\TenantAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Loan approval queue adapter for the existing schema. All decisions are append-only.
 * This module does not approve other transaction types without a dedicated workflow adapter.
 */
final class ApprovalQueueService
{
    public const TRANSACTION_TYPE = 'loan_approval';
    private const PERMISSION_VIEW = 'approvals.view';
    private const PERMISSION_DECIDE = 'approvals.decide';
    private const WAITING = LoanApprovalService::WAITING;

    public function __construct(
        private readonly TenantAccess $access,
        private readonly EffectivePermissionService $permissions,
        private readonly LoanApprovalService $loans,
    ) {}

    public function tenantId(): int
    {
        $id = (int) $this->access->id();
        abort_unless($id > 0, 403, 'Tenant context is required.');
        return $id;
    }

    public function userId(): int
    {
        $id = (int) auth()->id();
        abort_unless($id > 0, 401);
        return $id;
    }

    public function isOwner(): bool
    {
        return (bool) $this->member()->is_owner;
    }

    private function member(): object
    {
        $member = DB::table('tenant_users')
            ->where('tenant_id', $this->tenantId())
            ->where('user_id', $this->userId())
            ->where('status', 'active')
            ->first(['is_owner']);
        abort_unless($member, 403, 'Active institution membership is required.');
        return $member;
    }

    /** Branches the member works in (PermissionResolver): all for owners and institution-wide roles, else current assignments. */
    public function branches(): array
    {
        $this->member();
        $ids = $this->access->accessibleBranchIds();
        if ($ids === []) return [];
        return DB::table('branch_offices as b')
            ->where('b.tenant_id', $this->tenantId())
            ->whereIn('b.id', $ids)
            ->select(['b.id', 'b.name', 'b.code', 'b.status'])
            ->orderBy('b.name')->get()->all();
    }

    public function branchIds(): array
    {
        return array_map(static fn ($branch): int => (int) $branch->id, $this->branches());
    }

    public function assertBranch(int $branchId): void
    {
        abort_unless(in_array($branchId, $this->branchIds(), true), 403, 'Branch access denied.');
    }

    public function can(int $branchId, string $permission): bool
    {
        if (!in_array($branchId, $this->branchIds(), true)) return false;
        return $this->permissions->allows($this->tenantId(), $this->userId(), $permission, $branchId);
    }

    public function canSee(int $branchId): bool
    {
        return $this->can($branchId, self::PERMISSION_VIEW) || $this->can($branchId, self::PERMISSION_DECIDE);
    }

    public function visibleBranchIds(): array
    {
        return array_values(array_filter($this->branchIds(), fn (int $id): bool => $this->canSee($id)));
    }

    public function assertQueueAccess(): void
    {
        $this->member();
        abort_unless($this->visibleBranchIds() !== [], 403, 'You have no approval queue access.');
    }

    public function assertVisible(int $branchId): void
    {
        abort_unless($this->canSee($branchId), 403, 'Approval record access denied.');
    }

    public function requiredLevels(): int
    {
        return $this->loans->requiredLevels($this->tenantId());
    }

    public function queueQuery(): Builder
    {
        return DB::table('loan_applications as a')
            ->join('branch_offices as b', function ($join): void {
                $join->on('b.id', '=', 'a.branch_id')->on('b.tenant_id', '=', 'a.tenant_id');
            })
            ->join('loan_products as p', function ($join): void {
                $join->on('p.id', '=', 'a.loan_product_id')->on('p.tenant_id', '=', 'a.tenant_id');
            })
            ->where('a.tenant_id', $this->tenantId())
            ->whereIn('a.branch_id', $this->visibleBranchIds())
            ->whereIn('a.status', self::WAITING)
            ->select(['a.id', 'a.tenant_id', 'a.client_id', 'a.application_number', 'a.branch_id', 'a.loan_product_id',
                'a.assigned_officer_id', 'a.requested_amount', 'a.status', 'a.submitted_at',
                'a.created_at', 'b.name as branch_name', 'b.status as branch_status', 'p.name as product_name',
                'p.currency_code']);
    }

    public function applyFilters(Builder $query, array $filters, bool $history = false): Builder
    {
        if (!empty($filters['branch_id'])) {
            $id = (int) $filters['branch_id'];
            $this->assertVisible($id);
            $query->where('a.branch_id', $id);
        }
        if (!empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where('a.application_number', 'like', '%' . $term . '%');
        }
        if (!empty($filters['from'])) $query->whereDate($history ? 'd.decided_at' : 'a.submitted_at', '>=', $filters['from']);
        if (!empty($filters['to'])) $query->whereDate($history ? 'd.decided_at' : 'a.submitted_at', '<=', $filters['to']);
        if (!empty($filters['status'])) {
            $query->where($history ? 'd.decision' : 'a.status', $filters['status']);
        }
        return $query;
    }

    public function historyQuery(): Builder
    {
        return DB::table('loan_approvals as d')
            ->join('loan_applications as a', function ($join): void {
                $join->on('a.id', '=', 'd.application_id')->on('a.tenant_id', '=', 'd.tenant_id');
            })
            ->join('branch_offices as b', function ($join): void {
                $join->on('b.id', '=', 'a.branch_id')->on('b.tenant_id', '=', 'a.tenant_id');
            })
            ->join('loan_products as p', function ($join): void {
                $join->on('p.id', '=', 'a.loan_product_id')->on('p.tenant_id', '=', 'a.tenant_id');
            })
            ->where('d.tenant_id', $this->tenantId())
            ->whereIn('a.branch_id', $this->visibleBranchIds())
            ->select(['d.id', 'd.application_id', 'd.approval_level', 'd.approver_user_id',
                'd.decision', 'd.approved_amount', 'd.notes', 'd.decided_at',
                'a.application_number', 'a.branch_id', 'a.requested_amount',
                'b.name as branch_name', 'p.currency_code']);
    }

    public function application(int $id): object
    {
        $row = DB::table('loan_applications as a')
            ->join('branch_offices as b', function ($join): void {
                $join->on('b.id', '=', 'a.branch_id')->on('b.tenant_id', '=', 'a.tenant_id');
            })
            ->join('loan_products as p', function ($join): void {
                $join->on('p.id', '=', 'a.loan_product_id')->on('p.tenant_id', '=', 'a.tenant_id');
            })
            ->where('a.tenant_id', $this->tenantId())->where('a.id', $id)
            ->select(['a.*', 'b.name as branch_name', 'p.name as product_name', 'p.currency_code'])
            ->first();
        abort_unless($row, 404);
        $this->assertVisible((int) $row->branch_id);
        return $row;
    }

    public function decisions(int $applicationId): array
    {
        return DB::table('loan_approvals as d')
            ->leftJoin('sys_users as u', 'u.id', '=', 'd.approver_user_id')
            ->where('d.tenant_id', $this->tenantId())
            ->where('d.application_id', $applicationId)
            ->orderBy('d.id')
            ->get(['d.id', 'd.approval_level', 'd.approver_user_id', 'u.name as approver_name',
                'd.decision', 'd.approved_amount', 'd.notes', 'd.decided_at'])->all();
    }

    /** Determine actionability without disclosing an unauthorized branch's data (LoanApprovalService rule). */
    public function eligibility(object $app): array
    {
        if (!$this->canSee((int) $app->branch_id)) {
            return ['allowed' => false, 'reason' => 'Approval record access denied.', 'can_approve' => false, 'approve_reason' => null, 'limit' => null, 'level' => null];
        }
        return $this->loans->eligibility($app, self::PERMISSION_DECIDE);
    }

    public function decisionToken(object $app): string
    {
        return $this->loans->decisionToken($app);
    }

    public function maxLimit(string $currency, int $branchId): ?string
    {
        return $this->loans->maxLimit($this->tenantId(), $this->userId(), $currency, $branchId);
    }

    /** Same rule as the register entry point; only the permission code differs. */
    public function decide(int $applicationId, array $input): int
    {
        $this->assertQueueAccess();
        return (int) $this->loans->decide($applicationId, $input, self::PERMISSION_DECIDE)->id;
    }

    /** Exact comparison for non-negative DECIMAL(20,4) strings without floating point. */
    public static function compareMoney(string $a, string $b): int
    {
        $normalize = static function (string $value): string {
            $value = trim($value);
            if (!preg_match('/^\+?\d{1,16}(?:\.\d{1,4})?$/D', $value)) {
                throw ValidationException::withMessages(['approved_amount' => 'Amount must be a non-negative decimal with at most four fractional digits.']);
            }
            [$whole, $fraction] = array_pad(explode('.', ltrim($value, '+'), 2), 2, '');
            return (ltrim($whole, '0') ?: '0') . '.' . str_pad($fraction, 4, '0');
        };
        $x = $normalize($a); $y = $normalize($b);
        return strlen($x) <=> strlen($y) ?: strcmp($x, $y);
    }
}
