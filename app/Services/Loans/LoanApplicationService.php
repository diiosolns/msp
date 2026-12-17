<?php

namespace App\Services\Loans;

use App\Support\Money\Decimal;
use App\Models\Loans\LoanApplication;
use App\Models\Loans\LoanProduct;
use App\Services\Access\PermissionResolver;
use App\Services\Clients\ClientEligibility;
use App\Support\TenantAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Application creation and draft maintenance. Approval/disbursement are separate workflows.
 * Never trust tenant IDs, application numbers, rates or decision fields from a request.
 */
class LoanApplicationService
{
    public function __construct(private readonly TenantAccess $access) {}

    public function create(array $data): LoanApplication
    {
        $uploadedPaths = [];
        try {
            return DB::transaction(function () use ($data, &$uploadedPaths) {
                $tenantId = $this->access->id();
                $this->assertBranchPermission('loans.applications.create', (int) $data['branch_id']);
                $this->checkReferences($data, $tenantId);
                $product = $this->product($data['loan_product_id'], $tenantId);
                $this->validateTerms($data, $product);
                $metadata = $this->metadata($data, $tenantId, $product);

                // Both uuid and application_number are server-controlled and immutable.
                // Temporary value satisfies a NOT NULL column before the auto-increment ID exists.
                $app = LoanApplication::query()->create([
                    'tenant_id' => $tenantId,
                    'branch_id' => $data['branch_id'],
                    'uuid' => (string) Str::uuid(),
                    'application_number' => 'TMP-' . Str::upper((string) Str::ulid()),
                    'client_id' => $data['client_id'],
                    'group_id' => $data['group_id'] ?? null,
                    'loan_product_id' => $product->id,
                    'requested_amount' => $data['requested_amount'],
                    'approved_amount' => null,
                    'term' => $data['term'],
                    'term_unit' => $product->term_unit,
                    'purpose' => $data['purpose'] ?? null,
                    'interest_rate' => $product->annual_interest_rate,
                    'submitted_at' => null,
                    'status' => 'draft',
                    'assigned_officer_id' => auth()->id(),
                    'risk_score' => null,
                    'rejection_reason' => null,
                    'metadata' => $metadata,
                ]);
                $app->update(['application_number' => app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int) $app->tenant_id, 'loan_application')]);
                $this->syncSecurity($app, $data, $uploadedPaths);
                $this->access->record('loan.application.created', 'loan_applications', $app->id, null, $this->auditValues($app));
                return $app->fresh();
            }, 3);
        } catch (Throwable $e) {
            foreach ($uploadedPaths as $path) Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function update(LoanApplication $app, array $data): LoanApplication
    {
        $this->assertTenant($app);
        $this->assertEditable($app);
        $uploadedPaths = [];
        try {
            return DB::transaction(function () use ($app, $data, &$uploadedPaths) {
                $app = LoanApplication::query()->where('tenant_id', $this->access->id())
                    ->lockForUpdate()->findOrFail($app->id);
                $this->assertEditable($app);
                $this->assertBranchPermission('loans.applications.update', (int) $app->branch_id);
                $this->assertBranchPermission('loans.applications.update', (int) $data['branch_id']);
                $this->checkReferences($data, $this->access->id());
                $product = $this->product($data['loan_product_id'], $this->access->id());
                $this->validateTerms($data, $product);
                $before = $this->auditValues($app);
                // An officer who has left the branch cannot keep the file: the editor takes it over.
                $officer = $this->officerEligible((int) $app->assigned_officer_id, (int) $data['branch_id'])
                    ? (int) $app->assigned_officer_id : (int) auth()->id();
                $app->update([
                    'branch_id' => $data['branch_id'],
                    'client_id' => $data['client_id'],
                    'group_id' => $data['group_id'] ?? null,
                    'loan_product_id' => $product->id,
                    'requested_amount' => $data['requested_amount'],
                    'term' => $data['term'],
                    'term_unit' => $product->term_unit,
                    'purpose' => $data['purpose'] ?? null,
                    'interest_rate' => $product->annual_interest_rate,
                    'assigned_officer_id' => $officer,
                    'metadata' => $this->metadata($data, $this->access->id(), $product),
                ]);
                $this->syncSecurity($app, $data, $uploadedPaths);
                $this->access->record('loan.application.updated', 'loan_applications', $app->id, $before, $this->auditValues($app));
                return $app->fresh();
            }, 3);
        } catch (Throwable $e) {
            foreach ($uploadedPaths as $path) Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    /** Optional: expose through a separate POST loans.applications.submit route. */
    public function submit(LoanApplication $app): LoanApplication
    {
        $this->assertTenant($app);
        return DB::transaction(function () use ($app) {
            $app = LoanApplication::query()->where('tenant_id', $this->access->id())
                ->lockForUpdate()->findOrFail($app->id);
            $this->assertEditable($app);
            $tenantId = (int) $this->access->id();
            $this->assertBranchPermission('loans.applications.submit', (int) $app->branch_id);
            $product = $this->product($app->loan_product_id, $tenantId);
            // Re-validate everything that may have changed since the draft was saved.
            $data = ['branch_id' => $app->branch_id, 'client_id' => $app->client_id, 'group_id' => $app->group_id,
                'requested_amount' => (string) $app->requested_amount, 'term' => $app->term];
            $this->checkReferences($data, $tenantId);
            $this->validateTerms($data, $product);
            if (DB::table('branch_offices')->where('tenant_id', $tenantId)->where('id', $app->branch_id)->where('status', 'active')->doesntExist()) {
                throw ValidationException::withMessages(['branch_id' => 'The branch is not active.']);
            }
            if (!$this->officerEligible((int) $app->assigned_officer_id, (int) $app->branch_id)) {
                throw ValidationException::withMessages(['assigned_officer_id' =>
                    'The assigned loan officer is no longer an active officer of this branch. Edit and save the application to take it over.']);
            }
            $metadata = $this->metadata(['metadata' => $app->metadata] + $data, $tenantId, $product);
            if ($product->requires_guarantor && !$app->loanApplicationGuarantors()->exists()) {
                throw ValidationException::withMessages(['guarantors' => 'This product requires at least one guarantor.']);
            }
            if ($product->requires_collateral && !$app->loanApplicationCollaterals()->exists()) {
                throw ValidationException::withMessages(['collaterals' => 'This product requires at least one collateral.']);
            }
            $before = $this->auditValues($app);
            $app->update(['status' => 'submitted', 'submitted_at' => now(), 'approved_amount' => null,
                'rejection_reason' => null, 'metadata' => $metadata]);
            $this->access->record('loan.application.submitted', 'loan_applications', $app->id, $before, $this->auditValues($app));
            return $app->fresh();
        }, 3);
    }

    private function syncSecurity(LoanApplication $app, array $data, array &$uploadedPaths): void
    {
        $tenantId = $this->access->id();
        $collaterals = collect($data['collaterals'] ?? [])->filter(fn ($row) => !empty($row['selected']));
        $guarantors = collect($data['guarantors'] ?? [])->filter(fn ($row) => !empty($row['selected']));

        // IDs are checked against this applicant and tenant; never trust submitted IDs alone.
        $collateralIds = $collaterals->keys()->map(fn ($id) => (int) $id)->all();
        $guarantorIds = $guarantors->keys()->map(fn ($id) => (int) $id)->all();
        $validCollateralIds = DB::table('client_collaterals')->where('tenant_id', $tenantId)
            ->where('client_id', $app->client_id)->whereIn('id', $collateralIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($validCollateralIds) !== count($collateralIds)) {
            throw ValidationException::withMessages(['collaterals' => 'One or more collaterals do not belong to this client.']);
        }
        $validGuarantorIds = DB::table('client_guarantors')->where('tenant_id', $tenantId)
            ->where(function ($q) use ($app) { $q->whereNull('client_id')->orWhere('client_id', $app->client_id); })
            ->whereIn('id', $guarantorIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($validGuarantorIds) !== count($guarantorIds)) {
            throw ValidationException::withMessages(['guarantors' => 'One or more guarantors are not eligible for this client.']);
        }

        // Preserve existing link IDs and acceptance timestamps when a selection is retained.
        $app->loanApplicationCollaterals()->whereNotIn('collateral_id', $collateralIds)->delete();
        foreach ($collaterals as $id => $row) {
            $app->loanApplicationCollaterals()->updateOrCreate(
                ['tenant_id' => $tenantId, 'collateral_id' => (int) $id],
                ['pledged_value' => $row['pledged_value'], 'status' => 'pledged']
            );
        }
        $app->loanApplicationGuarantors()->whereNotIn('guarantor_id', $guarantorIds)->delete();
        foreach ($guarantors as $id => $row) {
            $existing = $app->loanApplicationGuarantors()->where('tenant_id', $tenantId)
                ->where('guarantor_id', (int) $id)->first();
            if (!$existing) {
                $app->loanApplicationGuarantors()->create([
                    'tenant_id' => $tenantId,
                    'guarantor_id' => (int) $id,
                    'guaranteed_amount' => $row['guaranteed_amount'],
                    'accepted_at' => null,
                    'status' => 'pending',
                ]);
            } elseif (!Decimal::eq($existing->guaranteed_amount, $row['guaranteed_amount'])) {
                // A revised guarantee requires fresh acceptance.
                $existing->update([
                    'guaranteed_amount' => $row['guaranteed_amount'],
                    'accepted_at' => null,
                    'status' => 'pending',
                ]);
            }
        }

        // Documents are append-only in this form; verification is a separate workflow.
        foreach ($data['documents'] ?? [] as $row) {
            /** @var UploadedFile $file */
            $file = $row['file'];
            $path = $file->store('loan-applications/' . $tenantId . '/' . $app->uuid, 'local');
            if (!$path) throw ValidationException::withMessages(['documents' => 'Document upload failed.']);
            $uploadedPaths[] = $path;
            $app->loanApplicationDocuments()->create([
                'tenant_id' => $tenantId,
                'document_type' => $row['document_type'],
                'storage_path' => $path,
                'uploaded_by' => auth()->id(),
                'verified_by' => null,
                'verified_at' => null,
            ]);
        }
    }

    private function checkReferences(array $data, int $tenantId): void
    {
        $client = DB::table('client_profiles')->where('tenant_id', $tenantId)
            ->where('branch_id', $data['branch_id'])->where('id', $data['client_id'])->first(['id']);
        if (!$client) throw ValidationException::withMessages(['client_id' => 'Select a client in the chosen branch.']);
        ClientEligibility::assertCredit($tenantId, (int) $data['client_id'], 'client_id');
        if (!empty($data['group_id'])) {
            $group = DB::table('client_groups')->where('tenant_id', $tenantId)
                ->where('branch_id', $data['branch_id'])->where('id', $data['group_id'])->first(['id', 'status']);
            if (!$group) throw ValidationException::withMessages(['group_id' => 'The group must belong to the selected branch.']);
            if ($group->status !== 'active') throw ValidationException::withMessages(['group_id' => 'The group is not active.']);
            $member = DB::table('client_group_members')->where('tenant_id', $tenantId)
                ->where('group_id', $data['group_id'])->where('client_id', $data['client_id'])
                ->where(function ($q) { $q->whereNull('joined_at')->orWhereDate('joined_at', '<=', today()); })
                ->where(function ($q) { $q->whereNull('left_at')->orWhereDate('left_at', '>=', today()); })->exists();
            if (!$member) throw ValidationException::withMessages(['group_id' => 'The applicant must be a current member of the selected group.']);
        }
    }

    private function assertBranchPermission(string $code, int $branchId): void
    {
        abort_unless(app(PermissionResolver::class)->allows((int) $this->access->id(), (int) auth()->id(), $code, $branchId), 403,
            'You are not authorized for loan applications in this branch.');
    }

    /** An officer is an active member who may originate applications in the branch. */
    private function officerEligible(int $userId, int $branchId): bool
    {
        return $userId > 0 && app(PermissionResolver::class)->allows((int) $this->access->id(), $userId, 'loans.applications.create', $branchId);
    }

    /** Free-form metadata is kept; the fee schedule is always the server's quote for the product. */
    private function metadata(array $data, int $tenantId, LoanProduct $product): array
    {
        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        unset($metadata['fees'], $metadata['fees_upfront_total'], $metadata['fees_quoted_at']);
        $quote = LoanFees::quote($tenantId, (int) $product->id, (string) $data['requested_amount']);
        LoanFees::assertAffordable($quote, (string) $data['requested_amount']);
        return $metadata + ['fees' => $quote['fees'], 'fees_upfront_total' => $quote['upfront_total'], 'fees_quoted_at' => now()->toIso8601String()];
    }

    private function product(int $id, int $tenantId): LoanProduct
    {
        return LoanProduct::query()->where('tenant_id', $tenantId)->findOrFail($id);
    }

    private function validateTerms(array $data, LoanProduct $product): void
    {
        if ($product->status !== 'active' || ($product->effective_from && $product->effective_from->gt(today())) ||
            ($product->effective_to && $product->effective_to->lt(today()))) {
            throw ValidationException::withMessages(['loan_product_id' => 'This loan product is not currently available.']);
        }
        if (Decimal::cmp($data['requested_amount'], $product->min_principal) < 0 ||
            Decimal::cmp($data['requested_amount'], $product->max_principal) > 0) {
            throw ValidationException::withMessages(['requested_amount' => 'Requested amount is outside the product limits.']);
        }
        if ((int) $data['term'] < (int) $product->min_term || (int) $data['term'] > (int) $product->max_term) {
            throw ValidationException::withMessages(['term' => 'Loan term is outside the product limits.']);
        }
        $tenantId = $this->access->id();
        $selected = collect($data['collaterals'] ?? [])->filter(fn ($r) => !empty($r['selected']));
        if ($selected->isNotEmpty()) {
            $bad = DB::table('client_collaterals')->where('tenant_id', $tenantId)
                ->whereIn('id', $selected->keys())->where('currency_code', '!=', $product->currency_code)->exists();
            if ($bad) throw ValidationException::withMessages(['collaterals' => 'Collateral currency must match the product currency.']);
        }
    }

    private function assertTenant(LoanApplication $app): void
    {
        abort_unless((int) $app->tenant_id === $this->access->id(), 404);
    }

    private function assertEditable(LoanApplication $app): void
    {
        abort_unless(in_array($app->status, ['draft', 'returned'], true), 403, 'Only draft or returned applications can be edited or submitted.');
    }

    private function auditValues(LoanApplication $app): array
    {
        return $app->only(['id', 'uuid', 'application_number', 'branch_id', 'client_id', 'group_id',
            'loan_product_id', 'requested_amount', 'term', 'term_unit', 'interest_rate', 'status', 'submitted_at']);
    }
}
