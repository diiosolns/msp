<?php

namespace App\Services\Loans;

use App\Support\Money\Decimal;
use App\Models\Loans\LoanAccount;
use App\Models\Loans\LoanApplication;
use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Loan account lifecycle service.
 *
 * This service never disburses money, posts journal entries, or fabricates
 * repayment schedules. Integrate it with your authorized disbursement,
 * accounting and repayment services to perform those actions.
 */
class LoanAccountService
{
    public function __construct(private readonly TenantAccess $access) {}

    /**
     * Open an undisbursed account from a finally approved application.
     * Safe to retry: returns the existing account for the same application.
     */
    public function openFromApprovedApplication(LoanApplication $application): LoanAccount
    {
        $this->access->manage('loans.create');
        $tenantId = (int) $this->access->id();
        abort_unless((int) $application->tenant_id === $tenantId, 404);

        return DB::transaction(function () use ($application, $tenantId) {
            // Lock the application to serialize concurrent account opening.
            $app = LoanApplication::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertBranchAccess((int) $app->branch_id);

            $existing = LoanAccount::query()
                ->where('tenant_id', $tenantId)
                ->where('application_id', $app->id)
                ->first();
            if ($existing) {
                return $existing;
            }

            if ($app->status !== 'approved') {
                throw ValidationException::withMessages([
                    'application' => 'Only finally approved applications can open a loan account.',
                ]);
            }

            $amount = (string) ($app->approved_amount ?? '0');
            if (!is_numeric($amount) || !Decimal::isPositive($amount) ||
                Decimal::cmp($amount, $app->requested_amount) > 0) {
                throw ValidationException::withMessages([
                    'approved_amount' => 'The application must have a valid approved amount.',
                ]);
            }

            $product = $app->loanProduct;
            abort_unless($product && (int) $product->tenant_id === $tenantId, 422,
                'The approved loan product could not be found.');

            $uuid = (string) Str::uuid();
            $account = LoanAccount::query()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $app->branch_id,
                'uuid' => $uuid,
                'loan_number' => 'PENDING-' . $uuid, // Unique while awaiting the auto-increment ID.
                'application_id' => $app->id,
                'client_id' => $app->client_id,
                'loan_product_id' => $app->loan_product_id,
                'currency_code' => $product->currency_code,
                'principal_amount' => $amount,
                'annual_interest_rate' => $app->interest_rate ?? $product->annual_interest_rate,
                'interest_method' => $product->interest_method,
                'term' => $app->term,
                'term_unit' => $app->term_unit ?: $product->term_unit,
                'repayment_frequency' => $product->repayment_frequency,
                'disbursed_at' => null,
                'first_due_date' => null,
                'maturity_date' => null,
                // No amount is outstanding before funds are actually disbursed.
                'principal_outstanding' => 0,
                'interest_outstanding' => 0,
                'fees_outstanding' => 0,
                'penalty_outstanding' => 0,
                'total_paid' => 0,
                'days_past_due' => 0,
                'status' => 'pending_disbursement',
                'closed_at' => null,
                'written_off_at' => null,
                'version' => 0,
            ]);

            $account->update([
                'loan_number' => 'LN-' . str_pad((string) $account->id, 8, '0', STR_PAD_LEFT),
            ]);

            $this->access->record('loan.account.opened', 'loan_accounts', $account->id, [], [
                'application_id' => $app->id,
                'loan_number' => $account->loan_number,
                'status' => $account->status,
            ]);

            return $account->fresh();
        }, 3);
    }

    /**
     * Activate only AFTER the separate disbursement workflow has:
     *  - recorded a completed, journal-posted disbursement, and
     *  - generated the loan's repayment schedule.
     *
     * This version deliberately supports one full disbursement, not tranches.
     */
    public function activateAfterConfirmedDisbursement(LoanAccount $account): LoanAccount
    {
        $this->access->manage('loans.update');
        $tenantId = (int) $this->access->id();
        abort_unless((int) $account->tenant_id === $tenantId, 404);

        return DB::transaction(function () use ($account, $tenantId) {
            $locked = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $this->assertBranchAccess((int) $locked->branch_id);

            if ($locked->status === 'active') {
                return $locked; // Idempotent retry.
            }
            if ($locked->status !== 'pending_disbursement') {
                throw ValidationException::withMessages([
                    'status' => 'Only pending-disbursement accounts can be activated.',
                ]);
            }

            $disbursements = $locked->loanDisbursements()
                ->where('tenant_id', $tenantId)
                ->where('status', config('loans.completed_disbursement_status', 'completed'))
                ->whereNotNull('disbursed_at')
                ->whereNotNull('journal_entry_id')
                ->get();

            if ($disbursements->count() !== 1) {
                throw ValidationException::withMessages([
                    'disbursement' => 'A single completed, journal-posted disbursement is required.',
                ]);
            }
            $disbursement = $disbursements->first();
            if ((string) $disbursement->currency_code !== (string) $locked->currency_code ||
                !Decimal::eq($disbursement->amount, $locked->principal_amount)) {
                throw ValidationException::withMessages([
                    'disbursement' => 'The completed disbursement must match the approved principal and currency.',
                ]);
            }

            $schedule = $locked->loanSchedules()->where('tenant_id', $tenantId);
            $firstDue = (clone $schedule)->min('due_date');
            $lastDue = (clone $schedule)->max('due_date');
            if (!$firstDue || !$lastDue) {
                throw ValidationException::withMessages([
                    'schedule' => 'Generate and validate the repayment schedule before activation.',
                ]);
            }

            $before = ['status' => $locked->status, 'principal_outstanding' => $locked->principal_outstanding];
            $locked->update([
                'status' => 'active',
                'disbursed_at' => $disbursement->disbursed_at->toDateString(),
                'first_due_date' => $firstDue,
                'maturity_date' => $lastDue,
                'principal_outstanding' => $locked->principal_amount,
                'version' => (int) $locked->version + 1,
            ]);

            $this->access->record('loan.account.activated', 'loan_accounts', $locked->id, $before, [
                'status' => 'active',
                'disbursement_id' => $disbursement->id,
                'principal_outstanding' => $locked->principal_outstanding,
            ]);

            return $locked->fresh();
        }, 3);
    }

    /**
     * Close only an account already fully settled by the repayment engine.
     * No balances are adjusted here.
     */
    public function closeIfFullySettled(LoanAccount $account): LoanAccount
    {
        $this->access->manage('loans.update');
        $tenantId = (int) $this->access->id();
        abort_unless((int) $account->tenant_id === $tenantId, 404);

        return DB::transaction(function () use ($account, $tenantId) {
            $locked = LoanAccount::query()->where('tenant_id', $tenantId)
                ->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $this->assertBranchAccess((int) $locked->branch_id);

            if ($locked->status === 'closed') {
                return $locked;
            }
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['status' => 'Only active loans can be closed.']);
            }
            foreach (['principal_outstanding', 'interest_outstanding', 'fees_outstanding', 'penalty_outstanding'] as $field) {
                if (!Decimal::isZero($locked->{$field})) {
                    throw ValidationException::withMessages([
                        'balance' => 'All principal, interest, fee and penalty balances must be zero.',
                    ]);
                }
            }
            $locked->update([
                'status' => 'closed',
                'closed_at' => now(),
                'days_past_due' => 0,
                'version' => (int) $locked->version + 1,
            ]);
            $this->access->record('loan.account.closed', 'loan_accounts', $locked->id,
                ['status' => 'active'], ['status' => 'closed']);
            return $locked->fresh();
        }, 3);
    }

    /** The same branch visibility rules used in other loan modules. */
    public function accessibleBranchIds(): array
    {
        $tenantId = (int) $this->access->id();
        $userId = (int) auth()->id();
        $membership = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('status', 'active')->first(['is_owner']);
        abort_unless($membership, 403, 'Active institution membership is required.');

        $isAdmin = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', function ($join) {
                $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
            })
            ->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')->exists();

        if ($membership->is_owner || $isAdmin) {
            return DB::table('branch_offices')->where('tenant_id', $tenantId)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return DB::table('branch_user_assignments as bua')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'bua.branch_id')->on('b.tenant_id', '=', 'bua.tenant_id');
            })
            ->where('bua.tenant_id', $tenantId)->where('bua.user_id', $userId)
            ->where(function ($query) {
                $query->whereNull('bua.ended_at')->orWhere('bua.ended_at', '>', now());
            })
            ->distinct()->pluck('bua.branch_id')->map(fn ($id) => (int) $id)->all();
    }

    private function assertBranchAccess(int $branchId): void
    {
        abort_unless(in_array($branchId, $this->accessibleBranchIds(), true), 403,
            'You are not authorized to access this branch.');
    }
}
