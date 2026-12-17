<?php

namespace App\Services\Loans;

use App\Support\Money\Decimal;
use App\Models\Loans\LoanAccount;
use App\Models\Loans\LoanApplication;
use App\Services\Clients\ClientEligibility;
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
     * Authorised resumption: open the undisbursed account of an application that is already finally approved but
     * has none (applications approved before account opening was connected to the decision, V1-D46).
     * Safe to retry: returns the existing account for the same application.
     */
    public function openFromApprovedApplication(LoanApplication $application): LoanAccount
    {
        $this->access->manage('loans.applications.disburse');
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
            return $this->openLocked($app, 'resumed');
        }, 3);
    }

    /**
     * Called once by LoanApprovalService::decide inside its transaction, with the application locked, when the
     * final approval level is recorded. The decision itself is the authorisation.
     */
    public function openOnFinalApproval(LoanApplication $lockedApplication): LoanAccount
    {
        if (!DB::transactionLevel()) {
            throw new \LogicException('Account opening on approval must run inside the decision transaction.');
        }
        abort_unless((int) $lockedApplication->tenant_id === (int) $this->access->id(), 404);
        return $this->openLocked($lockedApplication, 'final_approval');
    }

    private function openLocked(LoanApplication $app, string $trigger): LoanAccount
    {
        $tenantId = (int) $app->tenant_id;
        $existing = LoanAccount::query()->where('tenant_id', $tenantId)->where('application_id', $app->id)->lockForUpdate()->first();
        if ($existing) {
            return $existing;
        }
        if ($app->status !== 'approved') {
            throw ValidationException::withMessages([
                'application' => 'Only finally approved applications can open a loan account.',
            ]);
        }
        ClientEligibility::assertCredit($tenantId, (int) $app->client_id, 'application');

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
        $rate = (string) ($app->interest_rate ?? $product->annual_interest_rate);
        $termUnit = (string) ($app->term_unit ?: $product->term_unit);
        // The sanctioned terms must produce a schedule before an account exists (product method, term, frequency, fees).
        $fees = LoanTerms::assertSchedulable($app, Decimal::fmt($amount), (string) $product->interest_method, (int) $app->term,
            $termUnit, (string) $product->repayment_frequency, $rate);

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
            'annual_interest_rate' => $rate,
            'interest_method' => $product->interest_method,
            'term' => $app->term,
            'term_unit' => $termUnit,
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
            'loan_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $account->tenant_id, 'loan'),
        ]);

        $this->access->record('loan.account.opened', 'loan_accounts', $account->id, [], [
            'application_id' => $app->id,
            'loan_number' => $account->loan_number,
            'status' => $account->status,
            'trigger' => $trigger,
            'upfront_fees' => $fees['upfront'],
        ]);

        return $account->fresh();
    }

    /**
     * Activate only AFTER the disbursement workflow has recorded a completed, journal-posted disbursement.
     * Called inside LoanDisbursementService::finalizeConfirmedSettlement (same transaction, loan locked).
     * Generates the INITIAL schedule from the sanctioned terms, anchored on the disbursement date (distinct from
     * rescheduling, which replaces unpaid installments of an active loan), then sets every outstanding balance from
     * that schedule. One full disbursement per loan (no tranches).
     */
    public function activateAfterConfirmedDisbursement(LoanAccount $account): LoanAccount
    {
        $this->access->manage('loans.applications.disburse');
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

            $disbursedOn = $disbursement->disbursed_at->toDateString();
            if (DB::table('loan_schedules')->where('tenant_id', $tenantId)->where('loan_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'schedule' => 'A schedule already exists for an undisbursed loan; it was not generated from the sanctioned terms.',
                ]);
            }
            $application = LoanApplication::query()->where('tenant_id', $tenantId)->whereKey($locked->application_id)->firstOrFail();
            $rows = LoanTerms::initialSchedule($locked, $application, $disbursedOn);
            $now = now();
            DB::table('loan_schedules')->insert(array_map(fn (array $r) => [
                'tenant_id' => $tenantId, 'loan_id' => $locked->id, 'installment_number' => $r['installment_number'],
                'due_date' => $r['due_date'], 'opening_principal' => $r['opening_principal'], 'principal_due' => $r['principal_due'],
                'interest_due' => $r['interest_due'], 'fees_due' => $r['fees_due'], 'penalty_due' => '0.0000',
                'principal_paid' => '0.0000', 'interest_paid' => '0.0000', 'fees_paid' => '0.0000', 'penalty_paid' => '0.0000',
                'status' => 'pending', 'paid_at' => null, 'created_at' => $now, 'updated_at' => $now,
            ], $rows));
            $sum = fn (string $c) => Decimal::fmt(Decimal::add('0', ...array_column($rows, $c)));
            if (!Decimal::eq($sum('principal_due'), $locked->principal_amount)) {
                throw ValidationException::withMessages(['schedule' => 'Scheduled principal does not equal the approved principal.']);
            }

            $before = ['status' => $locked->status, 'principal_outstanding' => $locked->principal_outstanding];
            $locked->update([
                'status' => 'active',
                'disbursed_at' => $disbursedOn,
                'first_due_date' => $rows[0]['due_date'],
                'maturity_date' => end($rows)['due_date'],
                'principal_outstanding' => $locked->principal_amount,
                'interest_outstanding' => $sum('interest_due'),
                'fees_outstanding' => $sum('fees_due'),
                'penalty_outstanding' => '0.0000',
                'version' => (int) $locked->version + 1,
            ]);

            $this->access->record('loan.account.activated', 'loan_accounts', $locked->id, $before, [
                'status' => 'active',
                'disbursement_id' => $disbursement->id,
                'installments' => count($rows),
                'principal_outstanding' => $locked->principal_outstanding,
                'interest_outstanding' => $locked->interest_outstanding,
                'fees_outstanding' => $locked->fees_outstanding,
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
        $this->access->manage('loans.repayments.create');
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
    public function accessibleBranchIds(?string $permission = null): array
    {
        // Branches where $permission is held, or every branch the member works in.
        return $permission !== null ? $this->access->branchIdsFor($permission) : $this->access->accessibleBranchIds();
    }

    private function assertBranchAccess(int $branchId): void
    {
        abort_unless(in_array($branchId, $this->accessibleBranchIds(), true), 403,
            'You are not authorized to access this branch.');
    }
}
