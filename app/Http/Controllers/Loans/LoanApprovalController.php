<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loans\ApproveLoanRequest;
use App\Models\Loans\LoanApplication;
use App\Services\Loans\LoanApprovalService;
use App\Support\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Compatibility controller for older POST routes pointing at LoanApprovalController@store.
 * New installations should use LoanApprovalRegisterController@decide.
 */
class LoanApprovalController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanApprovalService $service
    ) {}

    public function store(ApproveLoanRequest $request, LoanApplication $application): RedirectResponse
    {
        abort_unless((int) $application->tenant_id === $this->access->id(), 404);
        $this->access->manage('loans.approvals.decide', (int) $application->branch_id);
        $approval = $this->service->decide($application, $request->validated());
        return redirect()->route('loans.approvals.show', $approval->id)
            ->with('success', 'Loan approval decision recorded successfully.');
    }
}
