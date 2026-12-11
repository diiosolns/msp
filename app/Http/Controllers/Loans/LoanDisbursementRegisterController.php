<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Access\BranchOffice;
use App\Models\Loans\LoanAccount;
use App\Models\Loans\LoanDisbursement;
use App\Services\Loans\LoanDisbursementService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The register is read-only with the supplied resource routes. */
class LoanDisbursementRegisterController extends Controller
{
    private const STATUSES = ['pending_approval', 'approved', 'completed', 'failed', 'cancelled'];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanDisbursementService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.disbursements.view');
        $tenantId = (int) $this->access->id();
        $branches = $this->service->accessibleBranchIds();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'branch_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'string', 'max:80'],
        ]);
        $query = LoanDisbursement::query()->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $branches)->with(['loan.client', 'branch']);
        if (filled($filters['search'] ?? null)) {
            $term = trim($filters['search']);
            $query->where(function ($q) use ($term) {
                $q->where('disbursement_number', 'like', "%{$term}%")
                    ->orWhere('external_reference', 'like', "%{$term}%")
                    ->orWhereHas('loan', fn ($loan) => $loan->where('loan_number', 'like', "%{$term}%"));
            });
        }
        if (filled($filters['status'] ?? null)) $query->where('status', $filters['status']);
        if (filled($filters['payment_method'] ?? null)) $query->where('payment_method', $filters['payment_method']);
        if (filled($filters['branch_id'] ?? null)) {
            $branchId = (int) $filters['branch_id'];
            abort_unless(in_array($branchId, $branches, true), 403);
            $query->where('branch_id', $branchId);
        }
        $summaryQuery = clone $query;
        return view('loans.disbursements.index', [
            'records' => $query->orderByDesc('id')->paginate(20)->withQueryString(),
            'summary' => [
                'total' => (clone $summaryQuery)->count(),
                'pending' => (clone $summaryQuery)->where('status', 'pending_approval')->count(),
                'completed' => (clone $summaryQuery)->where('status', 'completed')->count(),
                'amounts' => (clone $summaryQuery)->where('status', 'completed')
                    ->select('currency_code')->selectRaw('SUM(amount) as amount')
                    ->groupBy('currency_code')->orderBy('currency_code')->get(),
            ],
            'branches' => BranchOffice::query()->where('tenant_id', $tenantId)
                ->whereIn('id', $branches)->orderBy('name')->get(),
            'statuses' => self::STATUSES,
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $this->access->manage('loans.disbursements.view');
        $record = LoanDisbursement::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->service->accessibleBranchIds())
            ->with(['loan.client', 'loan.loanProduct', 'branch', 'initiatedBy',
                'approvedBy', 'paymentTransaction', 'journalEntry'])
            ->findOrFail($id);
        return view('loans.disbursements.show', compact('record'));
    }

    /** Optional route: loans.disbursements.create */
    public function create(Request $request): View
    {
        $this->access->manage('loans.disbursements.create');
        $tenantId = (int) $this->access->id();
        $loans = LoanAccount::query()->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $this->service->accessibleBranchIds())
            ->where('status', 'pending_disbursement')
            ->whereDoesntHave('loanDisbursements')
            ->with('client')->orderByDesc('id')->limit(500)->get();
        return view('loans.disbursements.create', compact('loans'));
    }

    /** Optional route: loans.disbursements.store */
    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('loans.disbursements.create');
        $data = $request->validate([
            'loan_id' => ['required', 'integer'],
            'payment_method' => ['required', 'string', 'max:80'],
            'destination_reference' => ['nullable', 'string', 'max:255'],
        ]);
        $loan = LoanAccount::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->service->accessibleBranchIds())
            ->findOrFail($data['loan_id']);
        $record = $this->service->initiate($loan, $data);
        return redirect()->route('loans.disbursements.show', $record->id)
            ->with('success', 'Disbursement instruction created; no funds have been transferred.');
    }

    /** Optional POST route: loans.disbursements.approve */
    public function approve(Request $request, int $id): RedirectResponse
    {
        $this->access->manage('loans.applications.disburse');
        $record = LoanDisbursement::query()->where('tenant_id', $this->access->id())
            ->whereIn('branch_id', $this->service->accessibleBranchIds())
            ->findOrFail($id);
        $this->service->approve($record);
        return redirect()->route('loans.disbursements.show', $record->id)
            ->with('success', 'Disbursement instruction approved. Payment execution and reconciliation are still required.');
    }
}
