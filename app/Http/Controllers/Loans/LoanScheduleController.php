<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Loans\LoanAccount;
use App\Services\Loans\LoanScheduleService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Read-only schedule register; installment mutations must be performed by trusted services. */
class LoanScheduleController extends Controller
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanScheduleService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.schedules.view');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'loan_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:40'],
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date', 'after_or_equal:due_from'],
            'overdue_only' => ['nullable', 'in:1'],
        ]);
        $tenantId = (int) $this->access->id();
        $branchIds = $this->service->accessibleBranchIds();
        $query = DB::table('loan_schedules as s')
            ->join('loan_accounts as l', function ($join) {
                $join->on('l.id', '=', 's.loan_id')->on('l.tenant_id', '=', 's.tenant_id');
            })
            ->leftJoin('loan_products as p', function ($join) {
                $join->on('p.id', '=', 'l.loan_product_id')->on('p.tenant_id', '=', 'l.tenant_id');
            })
            ->where('s.tenant_id', $tenantId)->whereIn('l.branch_id', $branchIds)
            ->select('s.*', 'l.loan_number', 'l.currency_code', 'l.branch_id', 'p.name as product_name');
        if (filled($filters['search'] ?? null)) {
            $term = trim($filters['search']);
            $query->where(function ($q) use ($term) {
                $q->where('l.loan_number', 'like', "%{$term}%")
                    ->orWhere('p.name', 'like', "%{$term}%");
            });
        }
        if (filled($filters['loan_id'] ?? null)) {
            $this->service->accessibleLoan((int) $filters['loan_id']);
            $query->where('s.loan_id', (int) $filters['loan_id']);
        }
        if (filled($filters['status'] ?? null)) $query->where('s.status', $filters['status']);
        if (filled($filters['due_from'] ?? null)) $query->whereDate('s.due_date', '>=', $filters['due_from']);
        if (filled($filters['due_to'] ?? null)) $query->whereDate('s.due_date', '<=', $filters['due_to']);
        if (($filters['overdue_only'] ?? null) === '1') {
            $query->whereDate('s.due_date', '<', today())->where('s.status', '!=', 'paid');
        }
        $summary = [
            'installments' => (clone $query)->count(),
            'principal_due' => (clone $query)->sum('s.principal_due'),
            'interest_due' => (clone $query)->sum('s.interest_due'),
        ];
        $statuses = DB::table('loan_schedules as s')
            ->join('loan_accounts as l', function ($join) {
                $join->on('l.id', '=', 's.loan_id')->on('l.tenant_id', '=', 's.tenant_id');
            })->where('s.tenant_id', $tenantId)->whereIn('l.branch_id', $branchIds)
            ->distinct()->orderBy('s.status')->pluck('s.status');
        return view('loans.schedules.index', [
            'records' => $query->orderBy('s.due_date')->orderBy('s.id')->paginate(20)->withQueryString(),
            'summary' => $summary, 'statuses' => $statuses,
            'loanOptions' => \App\Support\FormOptions::loanOptions((int) $tenantId, $branchIds),
        ]);
    }

    /** Show an individual installment by schedule row ID. */
    public function show(Request $request, int $id): View
    {
        $this->access->manage('loans.schedules.view');
        $record = $this->service->installment($id);
        $loan = $this->service->accessibleLoan((int) $record->loan_id);
        $neighborRows = DB::table('loan_schedules')
            ->where('tenant_id', (int) $this->access->id())
            ->where('loan_id', $loan->id)
            ->orderBy('installment_number')->paginate(12)->withQueryString();
        return view('loans.schedules.show', compact('record', 'loan', 'neighborRows'));
    }
}
