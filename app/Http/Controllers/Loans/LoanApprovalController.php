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
        $this->access->manage('loans.approve');
        abort_unless((int) $application->tenant_id === $this->access->id(), 404);
        $tenantId = $this->access->id();
        $userId = (int) auth()->id();
        $member = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('status', 'active')->first(['is_owner']);
        abort_unless($member, 403);
        $isAdmin = DB::table('sys_user_roles as ur')->join('sys_roles as r', function ($join) {
            $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
        })->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')->exists();
        if (!$member->is_owner && !$isAdmin) {
            $assigned = DB::table('branch_user_assignments')
                ->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->where('branch_id', $application->branch_id)
                ->where(function ($q) { $q->whereNull('ended_at')->orWhere('ended_at', '>', now()); })
                ->exists();
            abort_unless($assigned, 403);
        }
        $approval = $this->service->decide($application, $request->validated());
        return redirect()->route('loans.approvals.show', $approval->id)
            ->with('success', 'Loan approval decision recorded successfully.');
    }
}
