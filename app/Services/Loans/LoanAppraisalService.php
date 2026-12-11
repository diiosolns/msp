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
        $this->access->manage('loans.appraisals.create');
        return DB::transaction(function () use ($data) {
            $tenantId = $this->access->id();
            $application = LoanApplication::query()->where('tenant_id', $tenantId)
                ->whereKey($data['application_id'])->lockForUpdate()->firstOrFail();
            $this->assertCanAppraise($application, 'loans.appraisals.create');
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
        $this->access->manage('loans.appraisals.update');
        abort_unless((int) $appraisal->tenant_id === (int) $this->access->id(), 404);
        return DB::transaction(function () use ($appraisal, $data) {
            $appraisal = LoanAppraisal::query()->where('tenant_id', $this->access->id())
                ->whereKey($appraisal->id)->lockForUpdate()->firstOrFail();
            $application = LoanApplication::query()->where('tenant_id', $this->access->id())
                ->whereKey($appraisal->application_id)->lockForUpdate()->firstOrFail();
            $this->assertCanAppraise($application, 'loans.appraisals.update');
            // Within a submission only the original appraiser edits. An appraisal from an earlier
            // submission is stale: any authorised appraiser re-appraises and becomes its officer.
            $stale = $application->submitted_at !== null && $appraisal->appraised_at !== null
                && $appraisal->appraised_at->lt($application->submitted_at);
            abort_unless($stale || (int) $appraisal->officer_id === (int) auth()->id(), 403, 'Only the original appraising officer may edit this appraisal.');
            $this->assertAmounts($application, $data);
            $before = $this->auditData($appraisal);
            // The application is immutable; the officer changes only when a stale appraisal is redone.
            $appraisal->update([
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
            if ($application->status === 'submitted') {
                $application->update(['status' => 'under_review']);
            }
            $this->access->record('loan.appraisal.updated', 'loan_appraisals', $appraisal->id, $before, $this->auditData($appraisal));
            return $appraisal->fresh();
        }, 3);
    }

    private function assertCanAppraise(LoanApplication $application, string $code): void
    {
        abort_unless((int) $application->tenant_id === (int) $this->access->id(), 404);
        $this->assertBranchAccess((int) $application->branch_id);
        abort_unless(app(\App\Services\Access\PermissionResolver::class)->allows((int) $this->access->id(), (int) auth()->id(), $code, (int) $application->branch_id),
            403, 'You cannot appraise applications in this branch.');
        if (!in_array($application->status, ['submitted', 'under_review'], true)) {
            throw ValidationException::withMessages(['application_id' => 'Only submitted or under-review applications may be appraised.']);
        }
        // Only decisions in the current approval cycle lock the appraisal: after a return and
        // resubmission the application is appraised again.
        if (app(LoanApprovalService::class)->currentCycle((int) $application->tenant_id, (int) $application->id) !== []) {
            throw ValidationException::withMessages(['application_id' => 'This submission already has an approval decision. Its appraisal is locked.']);
        }
        // The assigned officer may appraise; the appraiser and the assigned officer are both
        // barred from deciding (LoanApprovalService::eligibility).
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
        $userId = (int) auth()->id();
        $resolver = app(\App\Services\Access\PermissionResolver::class);
        abort_unless($resolver->isActiveMember($tenantId, $userId), 403, 'Active institution membership is required.');
        $branchExists = DB::table('branch_offices')->where('tenant_id', $tenantId)->where('id', $branchId)->exists();
        abort_unless($branchExists, 404);
        abort_unless(in_array($branchId, $resolver->accessibleBranchIds($tenantId, $userId), true), 403, 'You cannot appraise applications in this branch.');
    }
}
