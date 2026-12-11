<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\AccountingCrudController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ExpenseController extends AccountingCrudController
{
    protected string $module = 'expenses';

    /**
     * POST accounting/expenses/{expense}/approve (Phase 5). Checker step: a different user holding
     * accounting.expenses.approve in the expense branch approves a draft. Payment then goes through the
     * settlement handoff (Payments > Settlements, source "expense_payment"); the expense becomes `paid`
     * only when its settlement journal is posted.
     */
    public function approve(Request $request, int $expense): RedirectResponse
    {
        $this->access->update('accounting.expenses.approve');
        $tenant = $this->access->tenantId();
        DB::transaction(function () use ($expense, $tenant) {
            $row = $this->register->base('expenses')->where('id', $expense)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless(app(\App\Support\TenantAccess::class)->canManage('accounting.expenses.approve', (int) $row->branch_id), 403);
            abort_unless($row->status === 'draft', 422, 'Only a draft expense can be approved.');
            abort_if((int) $row->requested_by === (int) auth()->id(), 403, 'The requester cannot approve their own expense.');
            abort_unless(DB::table('acc_expense_categories')->where('tenant_id', $tenant)->where('id', $row->category_id)->whereNotNull('gl_account_id')->exists(), 422,
                'The expense category needs a GL account before approval.');
            DB::table('acc_expenses')->where('tenant_id', $tenant)->where('id', $expense)->update([
                'status' => 'approved', 'approved_by' => (int) auth()->id(), 'approved_at' => now(), 'updated_at' => now(),
            ]);
            $this->access->audit('accounting.expenses.approved', 'acc_expenses', $expense, ['status' => 'draft'], ['status' => 'approved']);
        }, 3);
        return back()->with('success', 'Expense approved. Pay it through Payments > Settlements.');
    }
}
