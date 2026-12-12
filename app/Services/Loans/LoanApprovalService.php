<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Models\Loans\LoanApplication;
use App\Models\Loans\LoanApproval;
use App\Services\Access\ApprovalLimitResolver;
use App\Services\Access\PermissionResolver;
use App\Services\Clients\ClientEligibility;
use App\Support\Money\Decimal;
use App\Support\TenantAccess;
use App\Support\TenantPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The single loan decision rule. Both entry points call decide():
 *  - POST /loans/applications/{id}/approval (loans.approvals.decide)
 *  - POST /approvals/{id}/decide            (approvals.decide)
 * Decisions are append-only. No disbursement is performed here.
 *
 * Approval levels (TenantPolicy::approvalLevels), the appraisal requirement and limits
 * (sys_approval_limits, transaction_type loan_approval) are server-controlled.
 * A returned or rejected decision ends the approval cycle; approvals in an ended cycle do not
 * count after resubmission. Rejected is terminal: the client applies again with a new application.
 */
class LoanApprovalService
{
    public const TRANSACTION_TYPE = 'loan_approval';
    public const WAITING = ['submitted', 'under_review'];
    public const DECISIONS = ['approved', 'rejected', 'returned'];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly PermissionResolver $resolver,
        private readonly ApprovalLimitResolver $limits,
    ) {}

    public function requiredLevels(?int $tenantId = null): int
    {
        return TenantPolicy::approvalLevels($tenantId ?? (int) $this->access->id());
    }

    /**
     * Whether the current user may record a decision now, without locking.
     * Decision D-17: the approval limit cumulates per client exposure, so `headroom` = limit - exposure is what this
     * approver may still approve for the client; `limit` stays the configured maximum.
     * @return array{allowed:bool, reason:?string, can_approve:bool, approve_reason:?string, limit:?string, level:?int, exposure?:?string, headroom?:?string}
     */
    public function eligibility(object $app, string $permission = 'loans.approvals.decide'): array
    {
        $tenantId = (int) $this->access->id();
        $userId = (int) auth()->id();
        $deny = static fn (string $reason, ?int $level = null): array =>
            ['allowed' => false, 'reason' => $reason, 'can_approve' => false, 'approve_reason' => $reason, 'limit' => null, 'level' => $level,
                'exposure' => null, 'headroom' => null];

        $branchId = (int) $app->branch_id;
        if (!$this->resolver->isActiveMember($tenantId, $userId)) return $deny('Active institution membership is required.');
        if (!$this->resolver->allows($tenantId, $userId, $permission, $branchId)) return $deny('Approval permission is not assigned for this branch.');
        if (DB::table('branch_offices')->where('tenant_id', $tenantId)->where('id', $branchId)->where('status', 'active')->doesntExist()) {
            return $deny('Branch is not active.');
        }
        if (!in_array((string) $app->status, self::WAITING, true)) return $deny('Application is not awaiting a decision.');
        if ((int) ($app->assigned_officer_id ?? 0) === $userId) return $deny('Maker-checker: the assigned loan officer cannot decide this application.');
        $appraisal = $this->appraisal($tenantId, $app);
        if ($appraisal !== null && (int) $appraisal->officer_id === $userId) {
            return $deny('Maker-checker: the appraising officer cannot decide this application.');
        }
        $cycle = $this->currentCycle($tenantId, (int) $app->id);
        foreach ($cycle as $d) {
            if ((int) $d->approver_user_id === $userId) return $deny('You already decided in this approval cycle.');
        }
        $approved = array_values(array_filter($cycle, static fn ($d): bool => $d->decision === 'approved'));
        $level = count($approved) + 1;
        if ($level > $this->requiredLevels($tenantId)) return $deny('Approval levels are complete.');

        $currency = (string) ($app->currency_code ?? DB::table('loan_products')->where('tenant_id', $tenantId)
            ->where('id', $app->loan_product_id)->value('currency_code'));
        $limit = $this->maxLimit($tenantId, $userId, $currency, $branchId);
        $approveReason = null;
        $exposure = $this->clientExposure($tenantId, (int) $app->client_id, $currency, (int) $app->id);
        $headroom = null;
        if ($limit !== null && Decimal::isPositive($limit)) {
            $headroom = Decimal::fmt(Decimal::sub($limit, $exposure));
        }
        if ($limit === null || !Decimal::isPositive($limit)) {
            $approveReason = 'No active approval limit for this currency and branch. You may reject or return.';
            $limit = null;
        } elseif (!Decimal::isPositive($headroom)) {
            $approveReason = sprintf('The client\'s existing exposure of %s %s already uses your approval limit of %s (limits cumulate per client, D-17). You may reject or return.',
                $currency, $exposure, $limit);
        } elseif (TenantPolicy::requireAppraisal($tenantId) && $appraisal === null) {
            $approveReason = 'An appraisal for the current submission is required before approval.';
        } elseif ($appraisal !== null && $appraisal->recommendation !== 'recommend_approval' && TenantPolicy::requireAppraisal($tenantId)) {
            $approveReason = 'The appraisal does not recommend approval. Return the application for re-appraisal or reject it.';
        } elseif ($reasons = ClientEligibility::creditReasons($tenantId, (int) $app->client_id)) {
            $approveReason = implode(' ', $reasons);
        }
        return ['allowed' => true, 'reason' => null, 'can_approve' => $approveReason === null,
            'approve_reason' => $approveReason, 'limit' => $limit, 'level' => $level, 'exposure' => $exposure, 'headroom' => $headroom];
    }

    /**
     * Decision D-17: the client's current credit exposure in one currency, which an approval limit is measured against
     * together with the amount being approved. Open loan accounts count with their outstanding principal; accounts
     * approved but not yet disbursed count with their full principal (the commitment). Closed, written-off and
     * cancelled accounts, and the application being decided, do not count.
     */
    public function clientExposure(int $tenantId, int $clientId, string $currency, ?int $excludeApplicationId = null): string
    {
        $rows = DB::table('loan_accounts')->where('tenant_id', $tenantId)->where('client_id', $clientId)
            ->where('currency_code', $currency)->whereNotIn('status', ['closed', 'written_off', 'cancelled'])
            ->when($excludeApplicationId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('application_id')
                ->orWhere('application_id', '<>', $excludeApplicationId)))
            ->get(['status', 'principal_amount', 'principal_outstanding']);
        $total = '0';
        foreach ($rows as $r) {
            $total = Decimal::add($total, (string) ($r->status === 'pending_disbursement' ? $r->principal_amount : $r->principal_outstanding));
        }
        return Decimal::fmt($total);
    }

    /** Fingerprint of the state a decision form was rendered from. Any intervening change invalidates it. */
    public function decisionToken(object $app): string
    {
        $tenantId = (int) $app->tenant_id;
        $lastDecision = (int) (DB::table('loan_approvals')->where('tenant_id', $tenantId)
            ->where('application_id', $app->id)->max('id') ?? 0);
        $appraisal = DB::table('loan_appraisals')->where('tenant_id', $tenantId)->where('application_id', $app->id)
            ->orderByDesc('id')->first(['id', 'updated_at', 'recommended_amount']);
        return hash('sha256', implode('|', [$app->id, $app->status, Decimal::fmt($app->requested_amount),
            (string) $app->submitted_at, $lastDecision, $appraisal?->id, (string) $appraisal?->updated_at,
            $appraisal?->recommended_amount === null ? '' : Decimal::fmt($appraisal->recommended_amount)]));
    }

    /**
     * @param array{decision:string,approved_amount?:mixed,notes?:?string,decision_token?:?string} $data
     */
    public function decide(LoanApplication|int $application, array $data, string $permission = 'loans.approvals.decide'): LoanApproval
    {
        $tenantId = (int) $this->access->id();
        $userId = (int) auth()->id();
        abort_unless($tenantId > 0 && $userId > 0, 403);
        $applicationId = $application instanceof LoanApplication ? (int) $application->id : $application;
        if ($application instanceof LoanApplication) abort_unless((int) $application->tenant_id === $tenantId, 404);
        $decision = (string) ($data['decision'] ?? '');
        if (!in_array($decision, self::DECISIONS, true)) {
            throw ValidationException::withMessages(['decision' => 'Invalid approval decision.']);
        }
        $notes = trim((string) ($data['notes'] ?? '')) ?: null;
        if ($decision !== 'approved' && $notes === null) {
            throw ValidationException::withMessages(['notes' => 'A reason is required to reject or return an application.']);
        }
        $this->assertTransactionalStorage();

        return DB::transaction(function () use ($tenantId, $userId, $applicationId, $data, $decision, $notes, $permission) {
            // Lock order: application, then client (see ClientKycWorkflowService::invalidate).
            $app = LoanApplication::query()->where('tenant_id', $tenantId)->whereKey($applicationId)->lockForUpdate()->first();
            abort_unless($app !== null, 404);
            abort_unless(in_array((int) $app->branch_id, $this->resolver->accessibleBranchIds($tenantId, $userId), true), 404);
            abort_unless($this->resolver->allows($tenantId, $userId, $permission, (int) $app->branch_id), 403,
                'You are not authorized to decide applications in this branch.');
            DB::table('client_profiles')->where('tenant_id', $tenantId)->where('id', $app->client_id)->lockForUpdate()->first(['id']);

            $token = (string) ($data['decision_token'] ?? '');
            if ($token === '' || !hash_equals($this->decisionToken($app), $token)) {
                throw ValidationException::withMessages(['decision' =>
                    'This application changed after you opened it (another decision, appraisal or resubmission). Reload and review it again.']);
            }
            $product = DB::table('loan_products')->where('tenant_id', $tenantId)->where('id', $app->loan_product_id)->first();
            abort_unless($product !== null, 422, 'Loan product is unavailable.');
            $app->currency_code = $product->currency_code;
            $check = $this->eligibility($app, $permission);
            unset($app->currency_code);
            if (!$check['allowed']) {
                throw ValidationException::withMessages(['decision' => $check['reason']]);
            }
            $level = (int) $check['level'];
            $cycle = $this->currentCycle($tenantId, (int) $app->id);
            $approved = array_values(array_filter($cycle, static fn ($d): bool => $d->decision === 'approved'));
            $previous = $approved === [] ? null : end($approved);

            $amount = null;
            if ($decision === 'approved') {
                if (!$check['can_approve']) {
                    throw ValidationException::withMessages(['approved_amount' => $check['approve_reason']]);
                }
                ClientEligibility::assertCredit($tenantId, (int) $app->client_id, 'decision');
                $amount = $data['approved_amount'] ?? null;
                if ($amount === null || $amount === '' || !Decimal::isValid($amount) || !Decimal::isPositive($amount)) {
                    throw ValidationException::withMessages(['approved_amount' => 'Enter a positive approved amount with at most four decimal places.']);
                }
                $amount = Decimal::fmt($amount);
                $this->assertAmount($tenantId, $app, $product, $amount, $previous, (string) $check['limit'], (string) $check['exposure']);
            }

            $before = ['status' => $app->status, 'approved_amount' => $app->approved_amount, 'rejection_reason' => $app->rejection_reason];
            $approval = LoanApproval::query()->create([
                'tenant_id' => $tenantId,
                'application_id' => $app->id,
                'approval_level' => $level,
                'approver_user_id' => $userId,
                'decision' => $decision,
                'approved_amount' => $amount,
                'notes' => $notes,
                'decided_at' => now(),
            ]);
            $isFinal = $decision === 'approved' && $level >= $this->requiredLevels($tenantId);
            $nextStatus = match ($decision) {
                'rejected' => 'rejected',
                'returned' => 'returned',
                default => $isFinal ? 'approved' : 'under_review',
            };
            $app->update([
                'status' => $nextStatus,
                'approved_amount' => $isFinal ? $amount : null,
                'rejection_reason' => $decision === 'approved' ? null : $notes,
            ]);
            $this->access->record('loan.application.decision.' . $decision, 'loan_approvals', $approval->id, $before, [
                'application_id' => $app->id, 'approval_level' => $level, 'required_levels' => $this->requiredLevels($tenantId),
                'decision' => $decision, 'approved_amount' => $amount, 'application_status' => $nextStatus,
                'entry_point' => $permission,
            ]);
            if ($isFinal) {
                // V1-D46: the final approval opens the undisbursed account exactly once, in the same transaction.
                app(LoanAccountService::class)->openOnFinalApproval($app->fresh());
            }
            return $approval->fresh();
        }, 3);
    }

    private function assertAmount(int $tenantId, LoanApplication $app, object $product, string $amount, ?object $previous, string $limit, string $exposure = '0'): void
    {
        $fail = static fn (string $m) => throw ValidationException::withMessages(['approved_amount' => $m]);
        if (Decimal::cmp($amount, $app->requested_amount) > 0) $fail('Approved amount cannot exceed the requested amount.');
        if ($previous !== null && Decimal::cmp($amount, $previous->approved_amount) > 0) $fail('Approved amount cannot exceed the previous approval level.');
        if (Decimal::cmp($amount, $product->min_principal) < 0) $fail('Approved amount is below the product minimum principal.');
        if (Decimal::cmp($amount, $product->max_principal) > 0) $fail('Approved amount is above the product maximum principal.');
        $appraisal = $this->appraisal($tenantId, $app);
        if ($appraisal !== null && $appraisal->recommended_amount !== null && Decimal::cmp($amount, $appraisal->recommended_amount) > 0) {
            $fail('Approved amount cannot exceed the appraisal recommended amount.');
        }
        // D-17: a lower amount than the previous level is allowed (checked above only as an upper bound), and the limit
        // cumulates per client exposure: existing exposure plus this amount must fit the approver's limit.
        if (Decimal::cmp($amount, $limit) > 0) $fail('Amount exceeds your configured approval limit.');
        if (Decimal::cmp(Decimal::add($exposure, $amount), $limit) > 0) {
            $fail(sprintf('The client\'s existing exposure of %s plus this amount exceeds your approval limit of %s; you may approve at most %s.',
                $exposure, $limit, Decimal::fmt(Decimal::sub($limit, $exposure))));
        }
        LoanFees::assertAffordable(LoanFees::quote($tenantId, (int) $app->loan_product_id, $amount), $amount, 'approved_amount');
    }

    /** The appraisal of the current submission (appraised at or after the last submission), if any. */
    public function appraisal(int $tenantId, object $app): ?object
    {
        $row = DB::table('loan_appraisals')->where('tenant_id', $tenantId)->where('application_id', $app->id)
            ->orderByDesc('id')->first();
        if ($row === null) return null;
        if ($app->submitted_at !== null && strtotime((string) $row->appraised_at) < strtotime((string) $app->submitted_at)) return null;
        return $row;
    }

    /** @return list<object> decisions after the last return/rejection */
    public function currentCycle(int $tenantId, int $applicationId): array
    {
        $terminalId = (int) (DB::table('loan_approvals')->where('tenant_id', $tenantId)->where('application_id', $applicationId)
            ->whereIn('decision', ['returned', 'rejected'])->max('id') ?? 0);
        return DB::table('loan_approvals')->where('tenant_id', $tenantId)->where('application_id', $applicationId)
            ->where('id', '>', $terminalId)->orderBy('id')
            ->get(['id', 'approver_user_id', 'decision', 'approved_amount', 'approval_level'])->all();
    }

    public function maxLimit(int $tenantId, int $userId, string $currency, int $branchId): ?string
    {
        $max = null;
        foreach ($this->limits->applicable($tenantId, $userId, self::TRANSACTION_TYPE, $currency, $branchId) as $row) {
            if ($max === null || Decimal::cmp($row->maximum_amount, $max) > 0) $max = Decimal::fmt($row->maximum_amount);
        }
        return $max;
    }

    /** Row locks and rollback are meaningless on MyISAM: refuse to decide rather than risk a double decision. */
    private function assertTransactionalStorage(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;
        $tables = ['loan_applications', 'loan_approvals', 'loan_appraisals', 'client_profiles', 'audit_logs'];
        $engines = DB::table('information_schema.TABLES')->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->whereIn('TABLE_NAME', $tables)->pluck('ENGINE', 'TABLE_NAME');
        foreach ($tables as $table) {
            abort_unless(strcasecmp((string) ($engines[$table] ?? ''), 'InnoDB') === 0, 503,
                'Approval decisions require InnoDB tables: ' . $table);
        }
    }
}
