<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Loans\LoanRepaymentAllocation;
use App\Services\Loans\LoanRepaymentService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Read-only allocation register. Financial allocation is performed by LoanRepaymentService. */
class LoanAllocationController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanRepaymentService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.allocations.view');
        $tenantId = $this->access->id();
        $branchIds = $this->service->accessibleBranchIds();
        $filters = $request->validate([
            'repayment_id' => ['nullable', 'integer'],
            'loan_id' => ['nullable', 'integer'],
            'component' => ['nullable', Rule::in(['penalty', 'fees', 'interest', 'principal'])],
        ]);
        $query = LoanRepaymentAllocation::query()
            ->join('loan_repayments as r', function ($join) {
                $join->on('r.id', '=', 'loan_repayment_allocations.repayment_id')
                    ->on('r.tenant_id', '=', 'loan_repayment_allocations.tenant_id');
            })
            ->where('loan_repayment_allocations.tenant_id', $tenantId)
            ->whereIn('r.branch_id', $branchIds)
            ->select('loan_repayment_allocations.*')
            ->with(['repayment.loan', 'schedule']);
        if (filled($filters['repayment_id'] ?? null)) $query->where('loan_repayment_allocations.repayment_id', $filters['repayment_id']);
        if (filled($filters['loan_id'] ?? null)) $query->where('r.loan_id', $filters['loan_id']);
        if (filled($filters['component'] ?? null)) $query->where('loan_repayment_allocations.component', $filters['component']);
        return view('loans.allocations.index', [
            'records' => $query->orderByDesc('loan_repayment_allocations.id')->paginate(25)->withQueryString(),
            'loanOptions' => \App\Support\FormOptions::loanOptions($tenantId, $branchIds),
            'repaymentOptions' => \Illuminate\Support\Facades\DB::table('loan_repayments as r')->leftJoin('loan_accounts as l', 'l.id', '=', 'r.loan_id')
                ->where('r.tenant_id', $tenantId)->whereIn('r.branch_id', $branchIds)->orderByDesc('r.id')->limit(1000)
                ->get(['r.id', 'r.receipt_number', 'l.loan_number', 'r.amount', 'r.currency_code'])
                ->mapWithKeys(fn ($r) => [(string) $r->id => ($r->receipt_number ?: 'Repayment #'.$r->id).' · '.$r->loan_number.' · '.number_format((float) $r->amount, 2).' '.$r->currency_code])->all(),
        ]);
    }

    public function show(int $allocation): View
    {
        $this->access->manage('loans.allocations.view');
        $record = LoanRepaymentAllocation::query()
            ->join('loan_repayments as r', function ($join) {
                $join->on('r.id', '=', 'loan_repayment_allocations.repayment_id')
                    ->on('r.tenant_id', '=', 'loan_repayment_allocations.tenant_id');
            })
            ->where('loan_repayment_allocations.tenant_id', $this->access->id())
            ->whereIn('r.branch_id', $this->service->accessibleBranchIds())
            ->where('loan_repayment_allocations.id', $allocation)
            ->select('loan_repayment_allocations.*')
            ->with(['repayment.loan.client', 'schedule'])->firstOrFail();
        return view('loans.allocations.show', compact('record'));
    }
}
