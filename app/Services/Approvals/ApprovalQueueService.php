<?php

declare(strict_types=1);

namespace App\Services\Approvals;

use App\Services\Access\EffectivePermissionService;
use App\Services\Access\ApprovalLimitResolver;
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
    private const PERMISSION_VIEW = 'loans.view';
    private const PERMISSION_DECIDE = 'loans.approvals.decide';
    private const WAITING = ['submitted', 'under_review'];
    private const DECISIONS = ['approved', 'rejected', 'returned'];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly EffectivePermissionService $permissions,
        private readonly ApprovalLimitResolver $limits,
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

    /** The owner sees every branch; all other users see assigned, active branches only. */
    public function branches(): array
    {
        $owner = $this->isOwner();
        $query = DB::table('branch_offices as b')
            ->where('b.tenant_id', $this->tenantId())
            ->select(['b.id', 'b.name', 'b.code', 'b.status']);
        if (!$owner) {
            $query->join('branch_user_assignments as a', function ($join): void {
                $join->on('a.branch_id', '=', 'b.id')->on('a.tenant_id', '=', 'b.tenant_id');
            })->where('a.user_id', $this->userId())
                ->where(function ($q): void {
                    $q->whereNull('a.ended_at')->orWhere('a.ended_at', '>', now());
                });
        }
        return $query->distinct()->orderBy('b.name')->get()->all();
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
        return max(1, min(10, (int) config('loans.approval_levels', 1)));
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
            ->select(['a.id', 'a.application_number', 'a.branch_id', 'a.loan_product_id',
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

    private function currentCycle(int $applicationId): array
    {
        $terminalId = (int) (DB::table('loan_approvals')
            ->where('tenant_id', $this->tenantId())->where('application_id', $applicationId)
            ->whereIn('decision', ['returned', 'rejected'])->max('id') ?? 0);
        return DB::table('loan_approvals')->where('tenant_id', $this->tenantId())
            ->where('application_id', $applicationId)->where('id', '>', $terminalId)
            ->orderBy('id')->get(['approver_user_id', 'decision', 'approved_amount', 'approval_level'])->all();
    }

    /** Determine actionability without disclosing an unauthorized branch's data. */
    public function eligibility(object $app): array
    {
        $branchId = (int) $app->branch_id;
        if (!$this->can($branchId, self::PERMISSION_DECIDE)) return ['allowed' => false, 'reason' => 'Approval permission is not assigned.', 'limit' => null, 'level' => null];
        if (DB::table('branch_offices')->where('tenant_id', $this->tenantId())
            ->where('id', $branchId)->where('status', 'active')->doesntExist()) {
            return ['allowed' => false, 'reason' => 'Branch is not active.', 'limit' => null, 'level' => null];
        }
        if (!in_array((string) $app->status, self::WAITING, true)) return ['allowed' => false, 'reason' => 'Application is not pending.', 'limit' => null, 'level' => null];
        if ((int) ($app->assigned_officer_id ?? 0) === $this->userId()) return ['allowed' => false, 'reason' => 'Maker-checker: assigned officer cannot approve.', 'limit' => null, 'level' => null];
        $cycle = $this->currentCycle((int) $app->id);
        if (count(array_filter($cycle, fn ($d): bool => (int) $d->approver_user_id === $this->userId())) > 0) {
            return ['allowed' => false, 'reason' => 'You already decided this approval cycle.', 'limit' => null, 'level' => null];
        }
        $level = count(array_filter($cycle, static fn ($d): bool => $d->decision === 'approved')) + 1;
        if ($level > $this->requiredLevels()) return ['allowed' => false, 'reason' => 'Approval stages are complete.', 'limit' => null, 'level' => null];
        $max = $this->maxLimit((string) $app->currency_code, $branchId);
        //dd($max);
        if ($max === null || self::compareMoney($max, '0') <= 0) {
            return ['allowed' => false, 'reason' => 'No active approval limit for this currency and branch.', 'limit' => null, 'level' => $level];
        }
        return ['allowed' => true, 'reason' => null, 'limit' => $max, 'level' => $level];
    }

    public function maxLimit(string $currency, int $branchId): ?string
    {
        $limits = $this->limits->applicable($this->tenantId(), $this->userId(), self::TRANSACTION_TYPE, strtoupper($currency), $branchId);
        $max = null;
        foreach ($limits as $item) {
            $amount = (string) $item->maximum_amount;
            if ($max === null || self::compareMoney($amount, $max) > 0) $max = $amount;
        }
        return $max;
    }

    /** Reject unsafe MyISAM approval writes: row locks/rollback would not be reliable. */
    private function assertTransactionalStorage(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;
        $tables = ['loan_applications', 'loan_approvals', 'audit_logs'];
        $engines = DB::table('information_schema.TABLES')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->whereIn('TABLE_NAME', $tables)
            ->pluck('ENGINE', 'TABLE_NAME');
        foreach ($tables as $table) {
            abort_unless(strcasecmp((string) ($engines[$table] ?? ''), 'InnoDB') === 0,
                503, 'Approval decisions require InnoDB tables: ' . $table);
        }
    }

    public function decide(int $applicationId, array $input): int
    {
        $this->assertTransactionalStorage();
        $decision = (string) ($input['decision'] ?? '');
        if (!in_array($decision, self::DECISIONS, true)) throw ValidationException::withMessages(['decision' => 'Invalid decision.']);
        // Database tables must be transactional (InnoDB) for this lock to protect concurrent decisions.
        return DB::transaction(function () use ($applicationId, $decision, $input): int {
            $app = DB::table('loan_applications')->where('tenant_id', $this->tenantId())
                ->where('id', $applicationId)->lockForUpdate()->first();
            abort_unless($app, 404);
            $this->assertVisible((int) $app->branch_id);
            $currency = DB::table('loan_products')->where('tenant_id', $this->tenantId())
                ->where('id', $app->loan_product_id)->value('currency_code');
            abort_unless($currency, 422, 'Loan product currency is unavailable.');
            $app->currency_code = $currency;
            $eligible = $this->eligibility($app);
            abort_unless($eligible['allowed'], 403, $eligible['reason'] ?? 'Approval is not permitted.');
            $cycle = $this->currentCycle((int) $app->id);
            $prior = array_values(array_filter($cycle, static fn ($d): bool => $d->decision === 'approved'));
            $previous = $prior ? end($prior) : null;
            $amount = null;
            if ($decision === 'approved') {
                $amount = (string) ($input['approved_amount'] ?? $app->requested_amount);
                if (self::compareMoney($amount, '0') <= 0 || self::compareMoney($amount, (string) $app->requested_amount) > 0) {
                    throw ValidationException::withMessages(['approved_amount' => 'Amount must be positive and cannot exceed the requested amount.']);
                }
                if ($previous && self::compareMoney($amount, (string) $previous->approved_amount) > 0) {
                    throw ValidationException::withMessages(['approved_amount' => 'Amount cannot exceed the previous approval stage.']);
                }
                if (self::compareMoney($amount, (string) $eligible['limit']) > 0) {
                    throw ValidationException::withMessages(['approved_amount' => 'Amount exceeds your configured approval limit.']);
                }
            }
            $level = (int) $eligible['level'];
            $final = $decision === 'approved' && $level >= $this->requiredLevels();
            $status = match ($decision) {
                'rejected' => 'rejected', 'returned' => 'returned',
                default => $final ? 'approved' : 'under_review',
            };
            $before = ['status' => $app->status, 'approved_amount' => $app->approved_amount];
            $approvalId = (int) DB::table('loan_approvals')->insertGetId([
                'tenant_id' => $this->tenantId(), 'application_id' => $app->id,
                'approval_level' => $level, 'approver_user_id' => $this->userId(),
                'decision' => $decision, 'approved_amount' => $amount,
                'notes' => $input['notes'] ?? null, 'decided_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('loan_applications')->where('tenant_id', $this->tenantId())
                ->where('id', $app->id)->update([
                    'status' => $status,
                    'approved_amount' => $final ? $amount : null,
                    'rejection_reason' => $decision === 'rejected' ? ($input['notes'] ?? null) : null,
                    'updated_at' => now(),
                ]);
            $this->access->record('loan.application.decision.' . $decision, 'loan_approvals', $approvalId, $before, [
                'application_id' => $app->id, 'approval_level' => $level,
                'decision' => $decision, 'approved_amount' => $amount, 'status' => $status,
            ]);
            return $approvalId;
        }, 3);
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
