<?php
namespace App\Services\Loans;

use App\Models\Loans\{LoanCollectionCase, LoanCollectionAction};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LoanCollectionService
{
    public function __construct(private readonly LoanCollectionsAccess $scope) {}

    public function query(): Builder
    {
        $this->scope->authorize('loans.collections.view');
        return $this->scope->scoped(LoanCollectionCase::class);
    }

    public function find(int $id): LoanCollectionCase
    {
        return $this->query()->with(['loan.client', 'assignedTo',
            'loanCollectionActions' => fn ($q) => $q->orderByDesc('performed_at')])->findOrFail($id);
    }

    public function open(array $data): LoanCollectionCase
    {
        $loan = $this->scope->loan((int) $data['loan_id'], 'loans.collections.create');
        if (!in_array($loan->status, ['active', 'overdue', 'in_arrears', 'written_off'], true)) {
            throw ValidationException::withMessages(['loan_id' => 'Loan is not eligible for a collection case.']);
        }
        if (!empty($data['assigned_to'])) $this->assertTenantUser((int) $data['assigned_to']);
        return DB::transaction(function () use ($data, $loan) {
            $existing = LoanCollectionCase::query()->where('tenant_id', $this->scope->tenantId())
                ->where('loan_id', $loan->id)->whereIn('case_status', ['open', 'in_progress'])->lockForUpdate()->first();
            if ($existing) return $existing;
            $case = LoanCollectionCase::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'loan_id' => $loan->id,
                'assigned_to' => $data['assigned_to'] ?? auth()->id(),
                'opened_at' => now(), 'case_status' => 'open',
                'priority' => $data['priority'] ?? 'medium',
                'next_action_at' => $data['next_action_at'] ?? null, 'closed_at' => null,
            ]);
            $this->scope->audit('loan.collection.opened', 'loan_collection_cases', $case->id, null, $case->toArray());
            return $case;
        });
    }

    public function addAction(int $caseId, array $data): LoanCollectionAction
    {
        $this->scope->authorize('loans.collections.manage');
        return DB::transaction(function () use ($caseId, $data) {
            $case = $this->query()->whereKey($caseId)->lockForUpdate()->firstOrFail();
            if (!in_array($case->case_status, ['open', 'in_progress'], true)) {
                throw ValidationException::withMessages(['case' => 'Only open collection cases can receive actions.']);
            }
            $action = LoanCollectionAction::query()->create([
                'tenant_id' => $this->scope->tenantId(), 'case_id' => $case->id,
                'action_type' => $data['action_type'], 'notes' => $data['notes'] ?? null,
                'promise_to_pay_amount' => $data['promise_to_pay_amount'] ?? null,
                'promise_to_pay_date' => $data['promise_to_pay_date'] ?? null,
                'performed_by' => auth()->id(), 'performed_at' => now(),
                'next_follow_up_at' => $data['next_follow_up_at'] ?? null,
            ]);
            $case->case_status = 'in_progress';
            if (!empty($data['next_follow_up_at'])) $case->next_action_at = $data['next_follow_up_at'];
            $case->save();
            $this->scope->audit('loan.collection.action', 'loan_collection_actions', $action->id, null, $action->toArray());
            return $action;
        });
    }

    public function close(int $id): LoanCollectionCase
    {
        $this->scope->authorize('loans.collections.close');
        return DB::transaction(function () use ($id) {
            $case = $this->query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($case->case_status, ['open', 'in_progress'], true), 422);
            $before = $case->toArray();
            $case->update(['case_status' => 'closed', 'closed_at' => now(), 'next_action_at' => null]);
            $this->scope->audit('loan.collection.closed', 'loan_collection_cases', $case->id, $before, $case->toArray());
            return $case;
        });
    }

    private function assertTenantUser(int $userId): void
    {
        abort_unless(DB::table('tenant_users')->where('tenant_id', $this->scope->tenantId())
            ->where('user_id', $userId)->where('status', 'active')->exists(), 422, 'Invalid assigned officer.');
    }
}
