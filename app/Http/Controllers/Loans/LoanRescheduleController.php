<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Loans\LoanAccount;
use App\Services\Loans\LoanRescheduleService;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LoanRescheduleController extends Controller
{
    private const STATUSES = ['pending', 'approved', 'rejected', 'effective'];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly LoanRescheduleService $service
    ) {}

    public function index(Request $request): View
    {
        $this->access->manage('loans.reschedules.view');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'loan_id' => ['nullable', 'integer'],
        ]);
        $tenantId = (int) $this->access->id();
        $branchIds = $this->service->accessibleBranchIds();
        $query = DB::table('loan_reschedules as r')
            ->join('loan_accounts as l', function ($join) {
                $join->on('l.id', '=', 'r.loan_id')->on('l.tenant_id', '=', 'r.tenant_id');
            })
            ->where('r.tenant_id', $tenantId)->whereIn('l.branch_id', $branchIds)
            ->select('r.*', 'l.loan_number', 'l.currency_code', 'l.branch_id');
        if (filled($filters['search'] ?? null)) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('l.loan_number', 'like', "%{$search}%")
                    ->orWhere('r.reason', 'like', "%{$search}%");
            });
        }
        if (filled($filters['status'] ?? null)) $query->where('r.status', $filters['status']);
        if (filled($filters['loan_id'] ?? null)) {
            $this->service->accessibleLoan((int) $filters['loan_id']);
            $query->where('r.loan_id', (int) $filters['loan_id']);
        }
        $summary = [
            'total' => (clone $query)->count(),
            'pending' => (clone $query)->where('r.status', 'pending')->count(),
            'effective' => (clone $query)->where('r.status', 'effective')->count(),
        ];
        return view('loans.reschedules.index', [
            'records' => $query->orderByDesc('r.id')->paginate(20)->withQueryString(),
            'summary' => $summary, 'statuses' => self::STATUSES,
            'loanOptions' => \App\Support\FormOptions::loanOptions((int) $this->access->id(), $this->service->accessibleBranchIds()),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $this->access->manage('loans.reschedules.view');
        $record = $this->service->accessibleReschedule($id);
        $loan = $this->service->accessibleLoan((int) $record->loan_id);
        $oldTerms = json_decode((string) $record->old_terms, true) ?: [];
        $newTerms = json_decode((string) $record->new_terms, true) ?: [];
        $schedule = DB::table('loan_schedules')->where('tenant_id', (int) $this->access->id())
            ->where('loan_id', $loan->id)->orderBy('installment_number')
            ->paginate(12)->withQueryString();
        return view('loans.reschedules.show', compact('record', 'loan', 'oldTerms', 'newTerms', 'schedule'));
    }

    /** Optional GET loans.reschedules.create route. */
    public function create(Request $request): View
    {
        $this->access->manage('loans.reschedules.create');
        $loans = LoanAccount::query()->where('tenant_id', (int) $this->access->id())
            ->whereIn('branch_id', $this->service->accessibleBranchIds())
            ->whereIn('status', ['active', 'in_arrears', 'overdue'])
            ->whereHas('loanProduct', fn ($q) => $q->where('allow_rescheduling', true))
            ->with(['client', 'loanProduct'])->orderByDesc('id')->limit(500)->get();
        return view('loans.reschedules.create', compact('loans'));
    }

    /** Optional POST loans.reschedules.store route. */
    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('loans.reschedules.create');
        $data = $request->validate([
            'loan_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:2000'],
            'new_maturity_date' => ['required', 'date', 'after:today'],
            'new_term' => ['required', 'integer', 'min:1', 'max:600'],
            'new_term_unit' => ['required', Rule::in(['days', 'weeks', 'months', 'years'])],
            'new_repayment_frequency' => ['required', Rule::in(['daily', 'weekly', 'biweekly', 'monthly', 'quarterly', 'yearly'])],
        ]);
        $id = $this->service->request($data);
        return redirect()->route('loans.reschedules.show', $id)
            ->with('success', 'Rescheduling request submitted for approval.');
    }

    /** Optional POST loans.reschedules.decide route; status remains approved until schedule engine applies it. */
    public function decide(Request $request, int $id): RedirectResponse
    {
        $this->access->manage('loans.reschedules.decide');
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);
        $this->service->decide($id, $data['decision']);
        return redirect()->route('loans.reschedules.show', $id)
            ->with('success', 'Rescheduling decision recorded.');
    }

    /** POST loans/reschedules/{id}/apply: generate the replacement schedule from the approved terms and make it effective. */
    public function apply(Request $request, int $id): RedirectResponse
    {
        $this->access->manage('loans.reschedules.decide');
        $this->service->accessibleReschedule($id);
        $this->service->applyApproved($id);
        return redirect()->route('loans.reschedules.show', $id)
            ->with('success', 'Rescheduling is effective: unpaid installments were replaced from the approved terms; paid installments are unchanged.');
    }
}
