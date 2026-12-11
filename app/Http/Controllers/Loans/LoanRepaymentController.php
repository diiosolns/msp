<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Loans\LoanRepayment;
use App\Services\Loans\LoanRepaymentService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LoanRepaymentController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanRepaymentService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.repayments.view');
        $tenantId = $this->access->id();
        $branchIds = $this->service->accessibleBranchIds();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['pending', 'posted', 'reversed', 'reversal'])],
            'branch_id' => ['nullable', 'integer'],
            'loan_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $query = LoanRepayment::query()->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $branchIds)->with(['loan.client', 'branch', 'receivedBy']);
        if (filled($filters['search'] ?? null)) {
            $search = trim($filters['search']);
            $query->where(fn ($q) => $q->where('receipt_number', 'like', "%{$search}%")
                ->orWhereHas('loan', fn ($l) => $l->where('loan_number', 'like', "%{$search}%")));
        }
        if (filled($filters['status'] ?? null)) $query->where('status', $filters['status']);
        if (filled($filters['branch_id'] ?? null)) {
            abort_unless(in_array((int) $filters['branch_id'], $branchIds, true), 403);
            $query->where('branch_id', $filters['branch_id']);
        }
        if (filled($filters['loan_id'] ?? null)) $query->where('loan_id', $filters['loan_id']);
        if (filled($filters['date_from'] ?? null)) $query->whereDate('received_at', '>=', $filters['date_from']);
        if (filled($filters['date_to'] ?? null)) $query->whereDate('received_at', '<=', $filters['date_to']);
        $summary = [
            'total' => (clone $query)->count(),
            'pending' => (clone $query)->where('status', 'pending')->count(),
            'posted' => (clone $query)->where('status', 'posted')->count(),
            'amounts' => (clone $query)->where('status', 'posted')->select('currency_code')
                ->selectRaw('SUM(amount) as total_amount')->groupBy('currency_code')->get(),
        ];
        return view('loans.repayments.index', [
            'records' => $query->orderByDesc('id')->paginate(20)->withQueryString(),
            'branches' => DB::table('branch_offices')->where('tenant_id', $tenantId)
                ->whereIn('id', $branchIds)->orderBy('name')->get(['id', 'name']),
            'summary' => $summary,
        ]);
    }

    public function show(int $repayment): View
    {
        $record = $this->service->accessibleRepayment($repayment);
        return view('loans.repayments.show', compact('record'));
    }
}
