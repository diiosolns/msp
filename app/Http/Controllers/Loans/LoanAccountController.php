<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Access\BranchOffice;
use App\Models\Loans\LoanAccount;
use App\Services\Loans\LoanAccountService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Read-only loan account register; financial mutations belong to dedicated services. */
class LoanAccountController extends Controller
{
    private const STATUSES = [
        'pending_disbursement', 'active', 'in_arrears', 'overdue',
        'closed', 'written_off', 'restructured', 'cancelled',
    ];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanAccountService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.accounts.view');
        $tenantId = (int) $this->access->id();
        $branchIds = $this->service->accessibleBranchIds();

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'branch_id' => ['nullable', 'integer'],
            'loan_product_id' => ['nullable', 'integer'],
            'overdue_only' => ['nullable', Rule::in(['1'])],
        ]);

        $query = LoanAccount::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $branchIds)
            ->with(['branch', 'client', 'loanProduct']);

        if (filled($filters['search'] ?? null)) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('loan_number', 'like', "%{$search}%")
                    ->orWhereHas('application', fn ($app) => $app
                        ->where('application_number', 'like', "%{$search}%"))
                    ->orWhereHas('client', function ($client) use ($search) {
                        $client->where('client_number', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('business_name', 'like', "%{$search}%");
                    });
            });
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['branch_id'] ?? null)) {
            $branchId = (int) $filters['branch_id'];
            abort_unless(in_array($branchId, $branchIds, true), 403,
                'You are not authorized to access this branch.');
            $query->where('branch_id', $branchId);
        }
        if (filled($filters['loan_product_id'] ?? null)) {
            $productId = (int) $filters['loan_product_id'];
            abort_unless(DB::table('loan_products')->where('tenant_id', $tenantId)
                ->where('id', $productId)->exists(), 404);
            $query->where('loan_product_id', $productId);
        }
        if (($filters['overdue_only'] ?? null) === '1') {
            $query->where('days_past_due', '>', 0);
        }

        $summaryQuery = clone $query;
        $summary = [
            'count' => (clone $summaryQuery)->count(),
            'outstanding_by_currency' => (clone $summaryQuery)
                ->select('currency_code')
                ->selectRaw('SUM(principal_outstanding) as outstanding')
                ->groupBy('currency_code')->orderBy('currency_code')->get(),
            'overdue_count' => (clone $summaryQuery)->where('days_past_due', '>', 0)->count(),
        ];

        return view('loans.accounts.index', [
            'records' => $query->orderByDesc('id')->paginate(20)->withQueryString(),
            'branches' => BranchOffice::query()->where('tenant_id', $tenantId)
                ->whereIn('id', $branchIds)->orderBy('name')->get(),
            'products' => DB::table('loan_products')->where('tenant_id', $tenantId)
                ->orderBy('name')->get(['id', 'code', 'name']),
            'statuses' => self::STATUSES,
            'summary' => $summary,
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $this->access->manage('loans.accounts.view');
        $tenantId = (int) $this->access->id();

        $record = LoanAccount::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $this->service->accessibleBranchIds())
            ->with(['branch', 'client', 'loanProduct', 'application'])
            ->findOrFail($id);

        $schedules = $record->loanSchedules()->where('tenant_id', $tenantId)
            ->orderBy('installment_number')->paginate(15, ['*'], 'schedules_page')
            ->withQueryString();
        $disbursements = $record->loanDisbursements()->where('tenant_id', $tenantId)
            ->orderByDesc('id')->paginate(10, ['*'], 'disbursements_page')
            ->withQueryString();
        $repayments = $record->loanRepayments()->where('tenant_id', $tenantId)
            ->orderByDesc('id')->paginate(10, ['*'], 'repayments_page')
            ->withQueryString();

        $reconciliation = app(\App\Services\Loans\LoanLedgerReconciliation::class)->check($record);
        return view('loans.accounts.show', compact(
            'record', 'schedules', 'disbursements', 'repayments', 'reconciliation'
        ));
    }

    /**
     * POST loans/applications/{application}/open-account: authorised resumption for an application that was finally
     * approved before account opening was connected to the decision (V1-D46). Retry-safe.
     */
    public function openFromApplication(int $application): \Illuminate\Http\RedirectResponse
    {
        $this->access->manage('loans.applications.disburse');
        $app = \App\Models\Loans\LoanApplication::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->service->accessibleBranchIds())->findOrFail($application);
        $account = $this->service->openFromApprovedApplication($app);
        return redirect()->route('loans.accounts.show', $account->id)
            ->with('success', 'Loan account ' . $account->loan_number . ' opened from the approved application; it awaits disbursement.');
    }
}
