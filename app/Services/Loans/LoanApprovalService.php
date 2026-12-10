<?php

namespace App\Services\Loans;

use App\Models\Loans\LoanApplication;
use App\Models\Loans\LoanApproval;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Append-only loan decisions. No disbursement is performed here.
 * Approval levels and financial authority are server-controlled.
 */
class LoanApprovalService
{
    public function __construct(private readonly TenantAccess $access) {}

    /**
     * @param array{decision:string,approved_amount?:numeric-string|int|float|null,notes?:string|null} $data
     */
    public function decide(LoanApplication $application, array $data): LoanApproval
    {
        $this->access->manage('loans.approve');
        $tenantId = $this->access->id();
        $userId = (int) auth()->id();

        abort_unless((int) $application->tenant_id === $tenantId, 404);
        $decision = (string) $data['decision'];
        if (!in_array($decision, ['approved', 'rejected', 'returned'], true)) {
            throw ValidationException::withMessages(['decision' => 'Invalid approval decision.']);
        }

        return DB::transaction(function () use ($application, $data, $tenantId, $userId, $decision) {
            // Lock the *actual* application row, not a separate first() query on the model.
            $app = LoanApplication::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertBranchAccess($tenantId, $userId, (int) $app->branch_id);

            if (!in_array($app->status, ['submitted', 'under_review'], true)) {
                throw ValidationException::withMessages([
                    'decision' => 'Only submitted or under-review applications may receive a decision.',
                ]);
            }
            if ((int) $app->assigned_officer_id === $userId) {
                throw ValidationException::withMessages([
                    'decision' => 'The assigned loan officer cannot approve their own application (maker-checker control).',
                ]);
            }

            // The table has no approval-cycle column. A returned/rejected decision ends
            // the prior cycle; approvals in that cycle do not count after resubmission.
            $lastTerminalId = (int) (LoanApproval::query()
                ->where('tenant_id', $tenantId)
                ->where('application_id', $app->id)
                ->whereIn('decision', ['returned', 'rejected'])
                ->max('id') ?? 0);

            $currentCycle = LoanApproval::query()
                ->where('tenant_id', $tenantId)
                ->where('application_id', $app->id)
                ->where('id', '>', $lastTerminalId);

            if ((clone $currentCycle)->where('approver_user_id', $userId)->exists()) {
                throw ValidationException::withMessages([
                    'decision' => 'You have already recorded a decision in the current approval cycle.',
                ]);
            }

            $priorApproved = (clone $currentCycle)->where('decision', 'approved')
                ->orderByDesc('id')->first();
            $level = (int) (clone $currentCycle)->where('decision', 'approved')->count() + 1;
            $requiredLevels = max(1, min(10, (int) config('loans.approval_levels', 1)));

            if ($level > $requiredLevels) {
                throw ValidationException::withMessages(['decision' => 'All approval levels are already complete.']);
            }

            $amount = null;
            if ($decision === 'approved') {
                $amount = (string) ($data['approved_amount'] ?? $app->requested_amount);
                if ($this->compareDecimal($amount, '0') <= 0 ||
                    $this->compareDecimal($amount, (string) $app->requested_amount) > 0) {
                    throw ValidationException::withMessages([
                        'approved_amount' => 'Approved amount must be positive and not exceed the requested amount.',
                    ]);
                }
                if ($priorApproved && $this->compareDecimal($amount, (string) $priorApproved->approved_amount) > 0) {
                    throw ValidationException::withMessages([
                        'approved_amount' => 'Approved amount cannot exceed the previous approval level.',
                    ]);
                }
                $this->assertApprovalLimit($tenantId, $userId, $amount, (string) $app->loanProduct?->currency_code);
            }

            $before = [
                'status' => $app->status,
                'approved_amount' => $app->approved_amount,
                'rejection_reason' => $app->rejection_reason,
            ];
            $approval = LoanApproval::query()->create([
                'tenant_id' => $tenantId,
                'application_id' => $app->id,
                'approval_level' => $level,
                'approver_user_id' => $userId,
                'decision' => $decision,
                'approved_amount' => $amount,
                'notes' => $data['notes'] ?? null,
                'decided_at' => now(),
            ]);

            $isFinal = $decision === 'approved' && $level >= $requiredLevels;
            $nextStatus = match ($decision) {
                'rejected' => 'rejected',
                'returned' => 'returned',
                default => $isFinal ? 'approved' : 'under_review',
            };
            $app->update([
                'status' => $nextStatus,
                'approved_amount' => $isFinal ? $amount : null,
                'rejection_reason' => $decision === 'rejected' ? ($data['notes'] ?? null) : null,
            ]);

            $this->access->record(
                'loan.application.decision.' . $decision,
                'loan_approvals',
                $approval->id,
                $before,
                [
                    'application_id' => $app->id,
                    'approval_level' => $level,
                    'decision' => $decision,
                    'approved_amount' => $amount,
                    'application_status' => $nextStatus,
                ]
            );

            return $approval->fresh();
        }, 3);
    }

    /** Defense in depth: service calls must also enforce branch-level access. */
    private function assertBranchAccess(int $tenantId, int $userId, int $branchId): void
    {
        $member = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('status', 'active')->first(['is_owner']);
        abort_unless($member, 403);
        if ($member->is_owner) {
            return;
        }
        $admin = DB::table('sys_user_roles as ur')->join('sys_roles as r', function ($join) {
            $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
        })->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')->exists();
        if ($admin) {
            return;
        }
        $assigned = DB::table('branch_user_assignments as bua')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'bua.branch_id')->on('b.tenant_id', '=', 'bua.tenant_id');
            })->where('bua.tenant_id', $tenantId)->where('bua.user_id', $userId)
            ->where('bua.branch_id', $branchId)
            ->where(function ($q) { $q->whereNull('bua.ended_at')->orWhere('bua.ended_at', '>', now()); })
            ->exists();
        abort_unless($assigned, 403, 'You are not authorized to approve applications in this branch.');
    }

    /**
     * Check explicit active approval limits. No matching limit means no authority.
     * Add a sys_approval_limits record with transaction_type=loan_approval.
     */
    private function assertApprovalLimit(int $tenantId, int $userId, string $amount, string $currency): void
    {
        $roleIds = DB::table('sys_user_roles')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->pluck('role_id')->all();

        $limits = DB::table('sys_approval_limits')
            ->where('tenant_id', $tenantId)
            ->where('transaction_type', 'loan_approval')
            ->where('currency_code', $currency)
            ->where('active', true)
            ->where(function ($query) use ($userId, $roleIds) {
                $query->where('user_id', $userId);
                if ($roleIds !== []) {
                    $query->orWhereIn('role_id', $roleIds);
                }
            })
            ->pluck('maximum_amount');

        $authorized = $limits->contains(fn ($limit) => $this->compareDecimal($amount, (string) $limit) <= 0);
        if (!$authorized) {
            throw ValidationException::withMessages([
                'approved_amount' => 'No active approval authority covers this amount and currency. Contact your administrator.',
            ]);
        }
    }

    /** Exact positive decimal comparison up to 4 fractional digits; no floating-point rounding. */
    private function compareDecimal(string $a, string $b): int
    {
        $normalize = static function (string $value): string {
            $value = trim($value);
            if (!preg_match('/^\+?\d+(?:\.\d{1,4})?$/D', $value)) {
                throw ValidationException::withMessages(['approved_amount' => 'Invalid monetary amount.']);
            }
            [$whole, $fraction] = array_pad(explode('.', ltrim($value, '+'), 2), 2, '');
            $whole = ltrim($whole, '0');
            return ($whole === '' ? '0' : $whole) . str_pad($fraction, 4, '0');
        };
        $a = $normalize($a);
        $b = $normalize($b);
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }
}
