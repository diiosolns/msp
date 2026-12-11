<?php

namespace App\Services\Loans;

use App\Support\Money\Decimal;
use App\Models\Loans\LoanApplication;
use App\Models\Loans\LoanAppraisal;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Financial assessment only; never approves, rejects or disburses a loan. */
class LoanAppraisalService
{
    public function __construct(private readonly TenantAccess $access) {}

    public function create(array $data): LoanAppraisal
    {
        $this->access->manage('loans.update');
        return DB::transaction(function () use ($data) {
            $tenantId = $this->access->id();
            $application = LoanApplication::query()->where('tenant_id', $tenantId)
                ->whereKey($data['application_id'])->lockForUpdate()->firstOrFail();
            $this->assertCanAppraise($application);
            if (LoanAppraisal::query()->where('tenant_id', $tenantId)
                ->where('application_id', $application->id)->exists()) {
                throw ValidationException::withMessages(['application_id' => 'This application already has an appraisal. Edit the existing appraisal.']);
            }
            $this->assertAmounts($application, $data);
            $appraisal = LoanAppraisal::query()->create([
                'tenant_id' => $tenantId,
                'application_id' => $application->id,
                'officer_id' => auth()->id(),
                'income' => $data['income'],
                'expenses' => $data['expenses'],
                'existing_debt' => $data['existing_debt'],
                'debt_service_ratio' => $this->ratio($data),
                'recommended_amount' => $data['recommended_amount'],
                'recommendation' => $data['recommendation'],
                'notes' => $data['notes'] ?? null,
                'appraised_at' => now(),
            ]);
            // Appraisal moves a submitted application into review; no approval decision is made.
            if ($application->status === 'submitted') {
                $application->update(['status' => 'under_review']);
            }
            $this->access->record('loan.appraisal.created', 'loan_appraisals', $appraisal->id, null, $this->auditData($appraisal));
            return $appraisal->fresh();
        }, 3);
    }

    public function update(LoanAppraisal $appraisal, array $data): LoanAppraisal
    {
        $this->access->manage('loans.update');
        abort_unless((int) $appraisal->tenant_id === (int) $this->access->id(), 404);
        return DB::transaction(function () use ($appraisal, $data) {
            $appraisal = LoanAppraisal::query()->where('tenant_id', $this->access->id())
                ->whereKey($appraisal->id)->lockForUpdate()->firstOrFail();
            $application = LoanApplication::query()->where('tenant_id', $this->access->id())
                ->whereKey($appraisal->application_id)->lockForUpdate()->firstOrFail();
            $this->assertCanAppraise($application);
            abort_unless((int) $appraisal->officer_id === (int) auth()->id(), 403, 'Only the original appraising officer may edit this appraisal.');
            $this->assertAmounts($application, $data);
            $before = $this->auditData($appraisal);
            // Application and officer are immutable after appraisal creation.
            $appraisal->update([
                'income' => $data['income'],
                'expenses' => $data['expenses'],
                'existing_debt' => $data['existing_debt'],
                'debt_service_ratio' => $this->ratio($data),
                'recommended_amount' => $data['recommended_amount'],
                'recommendation' => $data['recommendation'],
                'notes' => $data['notes'] ?? null,
                'appraised_at' => now(),
            ]);
            $this->access->record('loan.appraisal.updated', 'loan_appraisals', $appraisal->id, $before, $this->auditData($appraisal));
            return $appraisal->fresh();
        }, 3);
    }

    private function assertCanAppraise(LoanApplication $application): void
    {
        abort_unless((int) $application->tenant_id === (int) $this->access->id(), 404);
        $this->assertBranchAccess((int) $application->branch_id);
        if (!in_array($application->status, ['submitted', 'under_review'], true)) {
            throw ValidationException::withMessages(['application_id' => 'Only submitted or under-review applications may be appraised.']);
        }
        if ($application->loanApprovals()->exists()) {
            throw ValidationException::withMessages(['application_id' => 'This application has approval history. Its appraisal is locked.']);
        }
        // Assigned officer or an authorized supervisor can appraise (both require loans.update).
    }

    private function assertAmounts(LoanApplication $application, array $data): void
    {
        if ($data['recommendation'] === 'recommend_approval' && !Decimal::isPositive($data['recommended_amount'])) {
            throw ValidationException::withMessages(['recommended_amount' => 'A positive recommended amount is required for approval recommendations.']);
        }
        if (Decimal::cmp($data['recommended_amount'], $application->requested_amount) > 0) {
            throw ValidationException::withMessages(['recommended_amount' => 'Recommended amount cannot exceed the requested amount.']);
        }
        if (Decimal::cmp(Decimal::add($data['expenses'], $data['existing_debt']), $data['income']) > 0 && $data['recommendation'] === 'recommend_approval') {
            throw ValidationException::withMessages(['recommendation' => 'Available income is insufficient for a positive recommendation.']);
        }
    }

    /** Percentage of monthly income committed to existing monthly debt payments. */
    private function ratio(array $data): ?string
    {
        if (!Decimal::isPositive($data['income'])) return null; // Undefined denominator; do not invent 0%.
        return Decimal::fmt(Decimal::div(Decimal::mul($data['existing_debt'], '100', 12), $data['income'], Decimal::RATE), Decimal::RATE);
    }

    private function auditData(LoanAppraisal $record): array
    {
        return $record->only(['application_id', 'officer_id', 'income', 'expenses', 'existing_debt',
            'debt_service_ratio', 'recommended_amount', 'recommendation', 'notes', 'appraised_at']);
    }

    private function assertBranchAccess(int $branchId): void
    {
        $tenantId = $this->access->id();
        $userId = auth()->id();
        $member = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('status', 'active')->first(['is_owner']);
        abort_unless($member, 403, 'Active institution membership is required.');
        $branchExists = DB::table('branch_offices')->where('tenant_id', $tenantId)->where('id', $branchId)->exists();
        abort_unless($branchExists, 404);
        if ($member->is_owner) return;
        $admin = DB::table('sys_user_roles as ur')->join('sys_roles as r', function ($join) {
            $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
        })->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')->exists();
        if ($admin) return;
        $assigned = DB::table('branch_user_assignments as bua')->join('branch_offices as b', function ($join) {
            $join->on('b.id', '=', 'bua.branch_id')->on('b.tenant_id', '=', 'bua.tenant_id');
        })->where('bua.tenant_id', $tenantId)->where('bua.user_id', $userId)
            ->where('bua.branch_id', $branchId)
            ->where(function ($q) { $q->whereNull('bua.ended_at')->orWhere('bua.ended_at', '>', now()); })
            ->exists();
        abort_unless($assigned, 403, 'You cannot appraise applications in this branch.');
    }
}
