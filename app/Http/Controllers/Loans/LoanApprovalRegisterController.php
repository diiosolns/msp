<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loans\ApproveLoanRequest;
use App\Models\Access\BranchOffice;
use App\Models\Loans\LoanApplication;
use App\Models\Loans\LoanApproval;
use App\Services\Loans\LoanApprovalService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Approval queue, immutable decision register and individual decision detail.
 * Decision creation uses the separate POST loans.approvals.decide route.
 */
class LoanApprovalRegisterController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanApprovalService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.view');
        $tenantId = $this->access->id();
        $branchIds = $this->accessibleBranchIds();
        $query = LoanApplication::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['submitted', 'under_review'])
            ->with(['client', 'loanProduct', 'branch', 'assignedOfficer']);

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('application_number', 'like', "%{$term}%")
                    ->orWhereHas('client', fn ($client) => $client
                        ->where('client_number', 'like', "%{$term}%")
                        ->orWhere('first_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")
                        ->orWhere('business_name', 'like', "%{$term}%"));
            });
        }
        if ($request->filled('branch_id')) {
            $branchId = (int) $request->input('branch_id');
            $this->assertBranchAccess($branchId);
            $query->where('branch_id', $branchId);
        }

        return view('loans.approvals.index', [
            'records' => $query->orderBy('submitted_at')->orderBy('id')->paginate(20)->withQueryString(),
            'branches' => $this->accessibleBranches($branchIds),
            'canApprove' => $this->access->canManage('loans.approve'),
            'requiredLevels' => max(1, min(10, (int) config('loans.approval_levels', 1))),
        ]);
    }

    /** Approval history, not a resource method; requires its own named GET route. */
    public function history(Request $request): View
    {
        $this->access->manage('loans.view');
        $tenantId = $this->access->id();
        $branchIds = $this->accessibleBranchIds();

        $query = LoanApproval::query()->where('tenant_id', $tenantId)
            ->whereHas('application', fn ($app) => $app
                ->where('tenant_id', $tenantId)->whereIn('branch_id', $branchIds))
            ->with(['application.client', 'application.loanProduct', 'application.branch', 'approverUser']);

        if ($request->filled('decision') && in_array($request->input('decision'), ['approved', 'rejected', 'returned'], true)) {
            $query->where('decision', $request->input('decision'));
        }
        if ($request->filled('branch_id')) {
            $branchId = (int) $request->input('branch_id');
            $this->assertBranchAccess($branchId);
            $query->whereHas('application', fn ($app) => $app->where('branch_id', $branchId));
        }
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->whereHas('application', fn ($app) => $app
                ->where('application_number', 'like', "%{$term}%"));
        }
        return view('loans.approvals.history', [
            'records' => $query->orderByDesc('decided_at')->orderByDesc('id')->paginate(20)->withQueryString(),
            'branches' => $this->accessibleBranches($branchIds),
        ]);
    }

    /** Show a single approval record, using the resource show route. */
    public function show(int $id): View
    {
        $this->access->manage('loans.view');
        $record = LoanApproval::query()
            ->where('tenant_id', $this->access->id())
            ->whereHas('application', fn ($app) => $app
                ->where('tenant_id', $this->access->id())
                ->whereIn('branch_id', $this->accessibleBranchIds()))
            ->with([
                'approverUser', 'application.client', 'application.branch',
                'application.loanProduct', 'application.assignedOfficer',
            ])->findOrFail($id);

        $timeline = LoanApproval::query()
            ->where('tenant_id', $this->access->id())
            ->where('application_id', $record->application_id)
            ->with('approverUser')
            ->orderBy('id')->get();

        return view('loans.approvals.show', compact('record', 'timeline'));
    }

    /** POST /loans/applications/{application}/approval */
    public function decide(ApproveLoanRequest $request, LoanApplication $application): RedirectResponse
    {
        $this->access->manage('loans.approve');
        abort_unless((int) $application->tenant_id === $this->access->id(), 404);
        $this->assertBranchAccess((int) $application->branch_id);

        $approval = $this->service->decide($application, $request->validated());

        return redirect()->route('loans.approvals.show', $approval->id)
            ->with('success', 'Loan approval decision recorded successfully.');
    }

    private function accessibleBranches(array $ids)
    {
        return BranchOffice::query()->where('tenant_id', $this->access->id())
            ->whereIn('id', $ids)->orderBy('name')->get();
    }

    private function accessibleBranchIds(): array
    {
        $tenantId = $this->access->id();
        $userId = (int) auth()->id();
        $member = DB::table('tenant_users')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('status', 'active')->first(['is_owner']);
        abort_unless($member, 403, 'Active institution membership is required.');

        $admin = DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', function ($join) {
                $join->on('r.id', '=', 'ur.role_id')->on('r.tenant_id', '=', 'ur.tenant_id');
            })->where('ur.tenant_id', $tenantId)->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')->exists();

        if ($member->is_owner || $admin) {
            return BranchOffice::query()->where('tenant_id', $tenantId)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return DB::table('branch_user_assignments as bua')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'bua.branch_id')->on('b.tenant_id', '=', 'bua.tenant_id');
            })->where('bua.tenant_id', $tenantId)->where('bua.user_id', $userId)
            ->where(function ($q) {
                $q->whereNull('bua.ended_at')->orWhere('bua.ended_at', '>', now());
            })->distinct()->pluck('bua.branch_id')->map(fn ($id) => (int) $id)->all();
    }

    private function assertBranchAccess(int $branchId): void
    {
        abort_unless(in_array($branchId, $this->accessibleBranchIds(), true), 403,
            'You are not authorized to access this branch.');
    }
}
